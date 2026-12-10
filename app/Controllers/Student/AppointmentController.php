<?php
declare(strict_types=1);

namespace App\Controllers\Student;

use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AppointmentService;
use App\Services\PolicyService;

final class AppointmentController extends Controller
{
    public function index(Request $req): Response
    {
        $u = $this->user();
        $rows = Database::get()->fetchAll(
            "SELECT a.*, s.name AS service, s.cancel_hours_before, r.name AS resource FROM appointments a JOIN appointment_services s ON s.id = a.service_id
             JOIN appointment_resources r ON r.id = a.resource_id WHERE a.user_id = :u ORDER BY (a.start_at >= :n AND a.status IN ('pending','confirmed')) DESC, a.start_at DESC",
            ['u' => $u['id'], 'n' => Clock::nowSql()]);
        return $this->view('student/appointments', ['rows' => $rows, 'enabled' => AppointmentService::enabled()]);
    }

    public function create(Request $req): Response
    {
        if (!AppointmentService::enabled()) {
            throw new BusinessException('Appointments are currently disabled.');
        }
        $u = $this->user();
        $services = Database::get()->fetchAll('SELECT s.*, (SELECT COUNT(*) FROM appointment_resources r WHERE r.service_id = s.id AND r.is_active = 1) AS resources
                                               FROM appointment_services s WHERE s.is_active = 1 ORDER BY s.name');
        return $this->view('student/appointment_book', [
            'services' => $services, 'serviceId' => $req->int('service'), 'blockers' => PolicyService::blockers((int) $u['id'], 'appointment'),
            'reschedule' => null,
        ]);
    }

    public function slots(Request $req): Response
    {
        $u = $this->user();
        $date = $req->str('date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->json(['ok' => false, 'message' => 'Invalid date.'], 422);
        }
        $serviceId = $req->int('service');
        $day = new \DateTimeImmutable($date);
        $closedReason = null;
        if (PolicyService::isHoliday($day)) {
            $closedReason = 'The library is closed on this date (holiday).';
        }
        return $this->json(['ok' => true, 'slots' => AppointmentService::slots($serviceId, $date, (int) $u['id']), 'closed' => $closedReason]);
    }

    public function store(Request $req): Response
    {
        $u = $this->user();
        $d = Validator::validate($req->only(['service_id', 'start_at', 'resource_id', 'purpose']), [
            'service_id' => 'required|int', 'start_at' => 'required|datetime', 'resource_id' => 'nullable|int', 'purpose' => 'nullable|max:255',
        ], ['start_at' => 'Time slot']);
        AppointmentService::book((int) $u['id'], (int) $d['service_id'], (string) $d['start_at'], $d['resource_id'] ? (int) $d['resource_id'] : null, (string) ($d['purpose'] ?? ''));
        return $this->success('Appointment booked.', '/student/appointments');
    }

    public function cancel(Request $req): Response
    {
        $u = $this->user();
        AppointmentService::cancelByStudent((int) $req->param('id'), (int) $u['id'], $req->str('reason'));
        return $this->success('Appointment cancelled.', '/student/appointments');
    }

    public function rescheduleForm(Request $req): Response
    {
        $u = $this->user();
        $a = Database::get()->fetch("SELECT a.*, s.name AS service FROM appointments a JOIN appointment_services s ON s.id = a.service_id
                                     WHERE a.id = :id AND a.user_id = :u AND a.status IN ('pending','confirmed')", ['id' => $req->param('id'), 'u' => $u['id']]);
        if (!$a) {
            throw new HttpException(404);
        }
        $services = Database::get()->fetchAll('SELECT s.*, 1 AS resources FROM appointment_services s WHERE s.id = :id', ['id' => $a['service_id']]);
        return $this->view('student/appointment_book', ['services' => $services, 'serviceId' => (int) $a['service_id'],
            'blockers' => PolicyService::blockers((int) $u['id'], 'appointment'), 'reschedule' => $a]);
    }

    public function reschedule(Request $req): Response
    {
        $u = $this->user();
        $d = Validator::validate($req->only(['start_at', 'resource_id']), ['start_at' => 'required|datetime', 'resource_id' => 'nullable|int'], ['start_at' => 'Time slot']);
        AppointmentService::reschedule((int) $req->param('id'), (int) $u['id'], (string) $d['start_at'], $d['resource_id'] ? (int) $d['resource_id'] : null);
        return $this->success('Appointment rescheduled.', '/student/appointments');
    }
}
