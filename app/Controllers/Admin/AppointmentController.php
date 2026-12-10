<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AppointmentService;
use App\Services\AuditService;

final class AppointmentController extends Controller
{
    private const BASE = "FROM appointments a JOIN appointment_services s ON s.id = a.service_id JOIN appointment_resources r ON r.id = a.resource_id
        JOIN users u ON u.id = a.user_id LEFT JOIN student_profiles sp ON sp.user_id = u.id";

    public function index(Request $req): Response
    {
        $view = $req->str('view') === 'list' ? 'list' : 'calendar';
        $status = $req->str('status', 'upcoming');
        $w = [];
        $p = [];
        if ($status === 'upcoming') {
            $w[] = "a.status IN ('pending','confirmed') AND a.start_at >= :n";
            $p['n'] = Clock::today()->format('Y-m-d');
        } elseif (in_array($status, ['pending', 'confirmed', 'completed', 'cancelled', 'rejected', 'no_show'], true)) {
            $w[] = 'a.status = :st';
            $p['st'] = $status;
        }
        if ($req->int('service')) {
            $w[] = 'a.service_id = :svc';
            $p['svc'] = $req->int('service');
        }
        $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
        $list = new Paginator("SELECT a.*, s.name service, r.name resource, u.first_name, u.last_name, sp.student_no " . self::BASE . " $where
            ORDER BY " . ($status === 'upcoming' || $status === 'pending' ? 'a.start_at' : 'a.start_at DESC'), 'SELECT COUNT(*) ' . self::BASE . " $where", $p, $req->int('page', 1), 25);
        $db = Database::get();
        return $this->view('admin/appointments/index', [
            'view' => $view, 'status' => $status, 'list' => $list,
            'services' => $db->fetchAll('SELECT id, name FROM appointment_services ORDER BY name'),
            'pending' => (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE status = 'pending'"),
        ]);
    }

    /** FullCalendar JSON feed. */
    public function feed(Request $req): Response
    {
        $start = date('Y-m-d H:i:s', strtotime($req->str('start')) ?: Clock::today()->modify('-7 days')->getTimestamp());
        $end = date('Y-m-d H:i:s', strtotime($req->str('end')) ?: Clock::today()->modify('+40 days')->getTimestamp());
        $p = ['s' => $start, 'e' => $end];
        $extra = '';
        if ($req->int('service')) {
            $extra = ' AND a.service_id = :svc';
            $p['svc'] = $req->int('service');
        }
        $rows = Database::get()->fetchAll("SELECT a.id, a.start_at, a.end_at, a.status, a.purpose, s.name service, r.name resource, u.first_name, u.last_name, sp.student_no "
            . self::BASE . " WHERE a.start_at < :e AND a.end_at > :s AND a.status IN ('pending','confirmed','completed','no_show')$extra", $p);
        $colors = ['pending' => '#e9a23b', 'confirmed' => '#2a9d8f', 'completed' => '#1f3a5f', 'no_show' => '#9aa5b1'];
        $events = array_map(fn ($a) => [
            'id' => $a['id'], 'title' => $a['first_name'] . ' ' . $a['last_name'] . ' · ' . $a['service'],
            'start' => str_replace(' ', 'T', $a['start_at']), 'end' => str_replace(' ', 'T', $a['end_at']),
            'color' => $colors[$a['status']] ?? '#666',
            'extendedProps' => ['status' => $a['status'], 'resource' => $a['resource'], 'student' => $a['student_no'], 'purpose' => $a['purpose']],
        ], $rows);
        $bl = Database::get()->fetchAll('SELECT b.*, s.name sname FROM appointment_blackouts b LEFT JOIN appointment_services s ON s.id = b.service_id WHERE b.start_at < :e AND b.end_at > :s', ['s' => $start, 'e' => $end]);
        foreach ($bl as $b) {
            $events[] = ['title' => 'Blocked: ' . $b['reason'], 'start' => str_replace(' ', 'T', $b['start_at']), 'end' => str_replace(' ', 'T', $b['end_at']),
                'display' => 'background', 'color' => '#e76f51'];
        }
        return $this->json($events);
    }

    public function status(Request $req): Response
    {
        AppointmentService::setStatus((int) $req->param('id'), $req->str('status'), trim($req->str('reason')));
        return $this->success('Appointment updated. The student has been notified.', '/admin/appointments?view=list');
    }

    // ------------------------------------------------------------ configuration (services, hours, resources, blackouts)

    private function requireAdmin(): void
    {
        if (!\App\Core\Auth::isAdmin()) {
            throw new HttpException(403);
        }
    }

    public function services(Request $req): Response
    {
        $db = Database::get();
        $services = $db->fetchAll('SELECT * FROM appointment_services ORDER BY name');
        foreach ($services as &$s) {
            $s['schedules'] = $db->fetchAll('SELECT * FROM appointment_schedules WHERE service_id = :s ORDER BY weekday, start_time', ['s' => $s['id']]);
            $s['resources'] = $db->fetchAll('SELECT * FROM appointment_resources WHERE service_id = :s ORDER BY name', ['s' => $s['id']]);
        }
        unset($s);
        return $this->view('admin/appointments/services', [
            'services' => $services, 'canEdit' => \App\Core\Auth::isAdmin(),
            'blackouts' => $db->fetchAll('SELECT b.*, s.name sname, r.name rname FROM appointment_blackouts b LEFT JOIN appointment_services s ON s.id = b.service_id
                LEFT JOIN appointment_resources r ON r.id = b.resource_id WHERE b.end_at >= :n ORDER BY b.start_at', ['n' => Clock::nowSql()]),
        ]);
    }

    public function saveService(Request $req): Response
    {
        $this->requireAdmin();
        $d = Validator::validate($req->only(['name', 'description', 'duration_minutes', 'max_days_ahead', 'cancel_hours_before']), [
            'name' => 'required|max:120', 'description' => 'nullable|max:500', 'duration_minutes' => 'required|int|between:10,480',
            'max_days_ahead' => 'required|int|between:1,365', 'cancel_hours_before' => 'required|int|between:0,168',
        ]);
        $d['requires_approval'] = $req->bool('requires_approval') ? 1 : 0;
        $d['is_active'] = $req->bool('is_active') ? 1 : 0;
        $d['description'] = $d['description'] ?: null;
        $db = Database::get();
        if ($id = $req->int('id')) {
            $db->update('appointment_services', $d, 'id = :id', ['id' => $id]);
            AuditService::log('appointment.service_update', 'appointment_service', $id, "Updated service {$d['name']}");
        } else {
            $d['created_at'] = Clock::nowSql();
            $id = $db->insert('appointment_services', $d);
            AuditService::log('appointment.service_create', 'appointment_service', $id, "Created service {$d['name']}");
        }
        return $this->success('Service saved.', '/admin/appointment-services');
    }

    public function saveSchedules(Request $req): Response
    {
        $this->requireAdmin();
        $sid = (int) $req->param('id');
        $db = Database::get();
        if (!$db->fetchColumn('SELECT COUNT(*) FROM appointment_services WHERE id = :id', ['id' => $sid])) {
            throw new HttpException(404);
        }
        $rows = [];
        foreach ($req->array('day') as $i => $day) {
            $start = (string) ($req->array('start')[$i] ?? '');
            $end = (string) ($req->array('end')[$i] ?? '');
            if ($day === '' || $start === '' || $end === '') {
                continue;
            }
            if (!ctype_digit((string) $day) || (int) $day < 1 || (int) $day > 7 || !preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end) || $end <= $start) {
                throw new BusinessException('Each opening period needs a weekday and a start time before the end time.');
            }
            $rows[] = ['service_id' => $sid, 'weekday' => (int) $day, 'start_time' => "$start:00", 'end_time' => "$end:00"];
        }
        $db->transaction(function (Database $db) use ($sid, $rows): void {
            $db->query('DELETE FROM appointment_schedules WHERE service_id = :s', ['s' => $sid]);
            foreach ($rows as $r) {
                $db->insert('appointment_schedules', $r);
            }
        });
        AuditService::log('appointment.schedule', 'appointment_service', $sid, 'Updated weekly hours (' . count($rows) . ' period(s))');
        return $this->success('Hours saved.', '/admin/appointment-services');
    }

    public function saveResource(Request $req): Response
    {
        $this->requireAdmin();
        $sid = (int) $req->param('id');
        $d = Validator::validate($req->only(['name', 'capacity']), ['name' => 'required|max:120', 'capacity' => 'required|int|between:1,200']);
        $d['is_exclusive'] = $req->bool('is_exclusive') ? 1 : 0;
        $d['is_active'] = $req->bool('is_active') ? 1 : 0;
        if ($d['is_exclusive']) {
            $d['capacity'] = 1;
        }
        $db = Database::get();
        if ($rid = $req->int('resource_id')) {
            $db->update('appointment_resources', $d, 'id = :id AND service_id = :s', ['id' => $rid, 's' => $sid]);
        } else {
            $d['service_id'] = $sid;
            $rid = $db->insert('appointment_resources', $d);
        }
        AuditService::log('appointment.resource', 'appointment_resource', $rid, "Saved resource {$d['name']}");
        return $this->success('Resource saved.', '/admin/appointment-services');
    }

    public function blackout(Request $req): Response
    {
        $d = Validator::validate($req->only(['service_id', 'start_at', 'end_at', 'reason']), [
            'service_id' => 'nullable|int|exists:appointment_services,id', 'start_at' => 'required|datetime', 'end_at' => 'required|datetime', 'reason' => 'required|max:255']);
        AppointmentService::addBlackout($d['service_id'] ? (int) $d['service_id'] : null, null, $d['start_at'], $d['end_at'], $d['reason']);
        return $this->success('Period blocked. Any affected appointments were cancelled and the students notified.', '/admin/appointment-services');
    }

    public function deleteBlackout(Request $req): Response
    {
        $id = (int) $req->param('id');
        Database::get()->query('DELETE FROM appointment_blackouts WHERE id = :id', ['id' => $id]);
        AuditService::log('appointment.blackout_delete', 'appointment_blackout', $id, 'Removed blocked period');
        return $this->success('Blocked period removed (cancelled appointments are not restored).', '/admin/appointment-services');
    }
}
