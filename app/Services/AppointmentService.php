<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Settings;
use DateTimeImmutable;

/**
 * Library appointments (consultations, research help, study rooms, workstations).
 * Slots come from weekly schedules minus holidays and blackouts. Each booking locks the resource row,
 * so two people can never get the same exclusive resource for overlapping times.
 */
final class AppointmentService
{
    public const ACTIVE = ['pending', 'confirmed'];

    public static function enabled(): bool
    {
        return (bool) Settings::get('appointments_enabled', true);
    }

    /**
     * Available slots for a service on a date.
     * @return array<int, array{start:string,end:string,resources:array<int,array{id:int,name:string,remaining:int}>}>
     */
    public static function slots(int $serviceId, string $date, ?int $forUserId = null): array
    {
        $db = Database::get();
        $svc = $db->fetch('SELECT * FROM appointment_services WHERE id = :id AND is_active = 1', ['id' => $serviceId]);
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$svc || !$day) {
            return [];
        }
        $today = Clock::today();
        if ($day < $today || $day > $today->modify('+' . (int) $svc['max_days_ahead'] . ' days')) {
            return [];
        }
        if (PolicyService::isHoliday($day)) {
            return [];
        }
        $schedules = $db->fetchAll('SELECT * FROM appointment_schedules WHERE service_id = :s AND weekday = :w ORDER BY start_time',
            ['s' => $serviceId, 'w' => (int) $day->format('N')]);
        if (!$schedules) {
            return [];
        }
        $resources = $db->fetchAll('SELECT * FROM appointment_resources WHERE service_id = :s AND is_active = 1 ORDER BY name', ['s' => $serviceId]);
        $dayStart = $day->format('Y-m-d 00:00:00');
        $dayEnd = $day->format('Y-m-d 23:59:59');
        $booked = $db->fetchAll("SELECT resource_id, user_id, start_at, end_at FROM appointments
                                 WHERE service_id = :s AND status IN ('pending','confirmed') AND start_at < :e AND end_at > :b",
            ['s' => $serviceId, 'e' => $dayEnd, 'b' => $dayStart]);
        $mine = $forUserId ? $db->fetchAll("SELECT start_at, end_at FROM appointments WHERE user_id = :u AND status IN ('pending','confirmed') AND start_at < :e AND end_at > :b",
            ['u' => $forUserId, 'e' => $dayEnd, 'b' => $dayStart]) : [];
        $blackouts = $db->fetchAll('SELECT * FROM appointment_blackouts WHERE (service_id IS NULL OR service_id = :s) AND start_at < :e AND end_at > :b',
            ['s' => $serviceId, 'e' => $dayEnd, 'b' => $dayStart]);

        $dur = (int) $svc['duration_minutes'];
        $now = Clock::now();
        $out = [];
        foreach ($schedules as $sch) {
            $t = new DateTimeImmutable($date . ' ' . $sch['start_time']);
            $end = new DateTimeImmutable($date . ' ' . $sch['end_time']);
            while ($t->modify("+$dur minutes") <= $end) {
                $s = $t;
                $e = $t->modify("+$dur minutes");
                $t = $e;
                if ($s <= $now) {
                    continue;
                }
                $overlapMine = false;
                foreach ($mine as $m) {
                    if (strtotime($m['start_at']) < $e->getTimestamp() && strtotime($m['end_at']) > $s->getTimestamp()) {
                        $overlapMine = true;
                    }
                }
                $free = [];
                foreach ($resources as $r) {
                    if (self::blackedOut($blackouts, (int) $r['id'], $s, $e)) {
                        continue;
                    }
                    $cap = (int) $r['is_exclusive'] ? 1 : max(1, (int) $r['capacity']);
                    $used = 0;
                    foreach ($booked as $b) {
                        if ((int) $b['resource_id'] === (int) $r['id'] && strtotime($b['start_at']) < $e->getTimestamp() && strtotime($b['end_at']) > $s->getTimestamp()) {
                            $used++;
                        }
                    }
                    if ($used < $cap) {
                        $free[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'remaining' => $cap - $used];
                    }
                }
                if ($free && !$overlapMine) {
                    $out[] = ['start' => $s->format('Y-m-d H:i:s'), 'end' => $e->format('Y-m-d H:i:s'), 'label' => $s->format('g:i A') . ' – ' . $e->format('g:i A'), 'resources' => $free];
                }
            }
        }
        return $out;
    }

    private static function blackedOut(array $blackouts, int $resourceId, DateTimeImmutable $s, DateTimeImmutable $e): bool
    {
        foreach ($blackouts as $b) {
            if (($b['resource_id'] === null || (int) $b['resource_id'] === $resourceId)
                && strtotime($b['start_at']) < $e->getTimestamp() && strtotime($b['end_at']) > $s->getTimestamp()) {
                return true;
            }
        }
        return false;
    }

    public static function book(int $userId, int $serviceId, string $startAt, ?int $resourceId = null, string $purpose = '', ?int $rescheduledFrom = null): int
    {
        if (!self::enabled()) {
            throw new BusinessException('Appointments are currently disabled.');
        }
        return Database::get()->transaction(function (Database $db) use ($userId, $serviceId, $startAt, $resourceId, $purpose, $rescheduledFrom): int {
            $db->fetch('SELECT id FROM users WHERE id = :u FOR UPDATE', ['u' => $userId]);
            $b = PolicyService::blockers($userId, 'appointment');
            if ($b) {
                throw new BusinessException('Not eligible: ' . implode(' ', $b));
            }
            $svc = $db->fetch('SELECT * FROM appointment_services WHERE id = :id AND is_active = 1', ['id' => $serviceId]);
            if (!$svc) {
                throw new BusinessException('This service is not available.');
            }
            $start = new DateTimeImmutable($startAt);
            if ($start <= Clock::now()) {
                throw new BusinessException('Appointments cannot be booked in the past.');
            }
            $max = (int) Settings::get('max_active_appointments', 3);
            $active = (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE user_id = :u AND status IN ('pending','confirmed') AND start_at > :n" . ($rescheduledFrom ? ' AND id <> :x' : ''),
                ['u' => $userId, 'n' => Clock::nowSql()] + ($rescheduledFrom ? ['x' => $rescheduledFrom] : []));
            if ($active >= $max) {
                throw new BusinessException("You can have at most $max upcoming appointments.");
            }
            // Validate the slot is one we offer (schedule, holiday, blackout) — recomputed server-side.
            $slots = self::slots($serviceId, $start->format('Y-m-d'), null);
            $slot = null;
            foreach ($slots as $s) {
                if ($s['start'] === $start->format('Y-m-d H:i:s')) {
                    $slot = $s;
                }
            }
            if ($slot === null) {
                throw new BusinessException('The selected time is not available. Please pick another slot.');
            }
            $end = new DateTimeImmutable($slot['end']);
            $resIds = $resourceId ? [$resourceId] : array_column($slot['resources'], 'id');
            if ($resourceId && !in_array($resourceId, array_column($slot['resources'], 'id'), true)) {
                throw new BusinessException('The selected resource is not available at that time.');
            }
            // Own overlapping appointments (any service)
            $own = (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE user_id = :u AND status IN ('pending','confirmed') AND start_at < :e AND end_at > :s"
                . ($rescheduledFrom ? ' AND id <> :x' : ''),
                ['u' => $userId, 'e' => $end->format('Y-m-d H:i:s'), 's' => $start->format('Y-m-d H:i:s')] + ($rescheduledFrom ? ['x' => $rescheduledFrom] : []));
            if ($own > 0) {
                throw new BusinessException('You already have an appointment that overlaps this time.');
            }
            foreach ($resIds as $rid) {
                // Lock the resource row: serialises concurrent bookings of the same resource.
                $res = $db->fetch('SELECT * FROM appointment_resources WHERE id = :id AND service_id = :s AND is_active = 1 FOR UPDATE', ['id' => $rid, 's' => $serviceId]);
                if (!$res) {
                    continue;
                }
                $cap = (int) $res['is_exclusive'] ? 1 : max(1, (int) $res['capacity']);
                $used = (int) $db->fetchColumn("SELECT COUNT(*) FROM appointments WHERE resource_id = :r AND status IN ('pending','confirmed') AND start_at < :e AND end_at > :s",
                    ['r' => $rid, 'e' => $end->format('Y-m-d H:i:s'), 's' => $start->format('Y-m-d H:i:s')]);
                if ($used >= $cap) {
                    continue;
                }
                $status = (int) $svc['requires_approval'] ? 'pending' : 'confirmed';
                $id = $db->insert('appointments', [
                    'user_id' => $userId, 'service_id' => $serviceId, 'resource_id' => $rid,
                    'start_at' => $start->format('Y-m-d H:i:s'), 'end_at' => $end->format('Y-m-d H:i:s'), 'status' => $status,
                    'purpose' => $purpose ? mb_substr($purpose, 0, 255) : null, 'rescheduled_from' => $rescheduledFrom, 'created_at' => Clock::nowSql(),
                ]);
                AuditService::log('appointment.book', 'appointment', $id, "{$svc['name']} at {$start->format('Y-m-d H:i')} ({$res['name']})", null, null, $userId);
                NotificationService::notify($userId, 'appointment', $status === 'confirmed' ? 'Appointment confirmed' : 'Appointment requested',
                    "{$svc['name']} — {$res['name']} on " . fmt_datetime($start->format('Y-m-d H:i:s')) . ($status === 'pending' ? '. Awaiting library confirmation.' : '.'),
                    '/student/appointments', 'appt-book:' . $id);
                if ($status === 'pending') {
                    NotificationService::notifyStaff('Appointment awaiting approval', "{$svc['name']} on " . $start->format('Y-m-d H:i'), '/admin/appointments', 'appt-pending:' . $id);
                }
                return $id;
            }
            throw new BusinessException('That time slot was just taken. Please choose another slot.');
        });
    }

    public static function cancelByStudent(int $appointmentId, int $userId, string $reason = ''): void
    {
        Database::get()->transaction(function (Database $db) use ($appointmentId, $userId, $reason): void {
            $a = $db->fetch('SELECT a.*, s.cancel_hours_before, s.name FROM appointments a JOIN appointment_services s ON s.id = a.service_id WHERE a.id = :id AND a.user_id = :u FOR UPDATE',
                ['id' => $appointmentId, 'u' => $userId]);
            if (!$a || !in_array($a['status'], self::ACTIVE, true)) {
                throw new BusinessException('Only pending or confirmed appointments can be cancelled.');
            }
            $limit = (new DateTimeImmutable($a['start_at']))->modify('-' . (int) $a['cancel_hours_before'] . ' hours');
            if (Clock::now() > $limit) {
                throw new BusinessException("Appointments must be cancelled at least {$a['cancel_hours_before']} hour(s) in advance. Please contact the library.");
            }
            $db->query("UPDATE appointments SET status = 'cancelled', cancel_reason = :r WHERE id = :id",
                ['r' => mb_substr($reason ?: 'Cancelled by borrower', 0, 255), 'id' => $appointmentId]);
            AuditService::log('appointment.cancel', 'appointment', $appointmentId, 'Cancelled by borrower', null, null, $userId);
        });
    }

    public static function reschedule(int $appointmentId, int $userId, string $newStart, ?int $resourceId = null): int
    {
        return Database::get()->transaction(function (Database $db) use ($appointmentId, $userId, $newStart, $resourceId): int {
            $a = $db->fetch('SELECT a.*, s.cancel_hours_before FROM appointments a JOIN appointment_services s ON s.id = a.service_id WHERE a.id = :id AND a.user_id = :u FOR UPDATE',
                ['id' => $appointmentId, 'u' => $userId]);
            if (!$a || !in_array($a['status'], self::ACTIVE, true)) {
                throw new BusinessException('Only pending or confirmed appointments can be rescheduled.');
            }
            if (Clock::now() > (new DateTimeImmutable($a['start_at']))->modify('-' . (int) $a['cancel_hours_before'] . ' hours')) {
                throw new BusinessException('It is too late to reschedule this appointment.');
            }
            // Free the old slot first so the user can move within an overlapping window.
            $db->query("UPDATE appointments SET status = 'cancelled', cancel_reason = 'Rescheduled' WHERE id = :id", ['id' => $appointmentId]);
            return self::book($userId, (int) $a['service_id'], $newStart, $resourceId, (string) $a['purpose'], $appointmentId);
        });
    }

    /** Staff status changes: confirm, reject, cancel, complete, no_show. */
    public static function setStatus(int $appointmentId, string $to, string $note = ''): void
    {
        $allowed = [
            'confirmed' => ['pending'],
            'rejected'  => ['pending'],
            'cancelled' => ['pending', 'confirmed'],
            'completed' => ['confirmed', 'pending'],
            'no_show'   => ['confirmed'],
        ];
        if (!isset($allowed[$to])) {
            throw new BusinessException('Invalid status.');
        }
        if (in_array($to, ['rejected', 'cancelled'], true) && trim($note) === '') {
            throw new BusinessException('Please provide a reason.');
        }
        Database::get()->transaction(function (Database $db) use ($appointmentId, $to, $note, $allowed): void {
            $a = $db->fetch('SELECT a.*, s.name FROM appointments a JOIN appointment_services s ON s.id = a.service_id WHERE a.id = :id FOR UPDATE', ['id' => $appointmentId]);
            if (!$a || !in_array($a['status'], $allowed[$to], true)) {
                throw new BusinessException('This appointment cannot be changed to ' . str_replace('_', ' ', $to) . '.');
            }
            if (in_array($to, ['completed', 'no_show'], true) && strtotime($a['start_at']) > Clock::now()->getTimestamp()) {
                throw new BusinessException('An appointment can only be marked completed or no-show after its start time.');
            }
            $db->query('UPDATE appointments SET status = :s, staff_note = :n, cancel_reason = :c, processed_by = :by WHERE id = :id', [
                's' => $to, 'n' => $note ? mb_substr($note, 0, 255) : $a['staff_note'],
                'c' => in_array($to, ['rejected', 'cancelled'], true) ? mb_substr($note, 0, 255) : $a['cancel_reason'],
                'by' => Auth::id(), 'id' => $appointmentId,
            ]);
            AuditService::log('appointment.' . $to, 'appointment', $appointmentId, $note ?: null, $a);
            $msg = match ($to) {
                'confirmed' => "Your appointment ({$a['name']}) on " . fmt_datetime($a['start_at']) . ' is confirmed.',
                'rejected'  => "Your appointment request ({$a['name']}) was declined: $note",
                'cancelled' => "Your appointment ({$a['name']}) on " . fmt_datetime($a['start_at']) . " was cancelled by the library: $note",
                'no_show'   => "You were marked as a no-show for {$a['name']} on " . fmt_datetime($a['start_at']) . '.',
                default     => "Your appointment ({$a['name']}) was marked completed. Thank you!",
            };
            NotificationService::notify((int) $a['user_id'], 'appointment', 'Appointment ' . str_replace('_', '-', $to), $msg, '/student/appointments', "appt-$to:" . $appointmentId);
        });
    }

    /** Block a period (staff unavailable, room closed). Affected bookings are cancelled and borrowers notified. */
    public static function addBlackout(?int $serviceId, ?int $resourceId, string $startAt, string $endAt, string $reason): int
    {
        if (strtotime($endAt) <= strtotime($startAt)) {
            throw new BusinessException('The end must be after the start.');
        }
        return Database::get()->transaction(function (Database $db) use ($serviceId, $resourceId, $startAt, $endAt, $reason): int {
            $id = $db->insert('appointment_blackouts', ['service_id' => $serviceId, 'resource_id' => $resourceId,
                'start_at' => date('Y-m-d H:i:s', strtotime($startAt)), 'end_at' => date('Y-m-d H:i:s', strtotime($endAt)),
                'reason' => mb_substr($reason, 0, 255), 'created_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
            $sql = "SELECT id FROM appointments WHERE status IN ('pending','confirmed') AND start_at < :e AND end_at > :s";
            $p = ['e' => date('Y-m-d H:i:s', strtotime($endAt)), 's' => date('Y-m-d H:i:s', strtotime($startAt))];
            if ($serviceId) {
                $sql .= ' AND service_id = :svc';
                $p['svc'] = $serviceId;
            }
            if ($resourceId) {
                $sql .= ' AND resource_id = :r';
                $p['r'] = $resourceId;
            }
            foreach ($db->fetchAll($sql, $p) as $a) {
                self::setStatus((int) $a['id'], 'cancelled', 'Library unavailable: ' . ($reason ?: 'blocked period') . '. Please book another time.');
            }
            AuditService::log('appointment.blackout', 'appointment_blackout', $id, "Blocked $startAt – $endAt: $reason");
            return $id;
        });
    }

    /** Cron: reminders 24h ahead; expire pending requests whose time passed. Idempotent. */
    public static function processScheduled(): array
    {
        $db = Database::get();
        $reminders = 0;
        foreach ($db->fetchAll("SELECT a.*, s.name, r.name AS resource FROM appointments a JOIN appointment_services s ON s.id = a.service_id JOIN appointment_resources r ON r.id = a.resource_id
                                WHERE a.status = 'confirmed' AND a.start_at BETWEEN :n AND :l", ['n' => Clock::nowSql(), 'l' => Clock::now()->modify('+24 hours')->format('Y-m-d H:i:s')]) as $a) {
            if (NotificationService::notify((int) $a['user_id'], 'appointment', 'Appointment reminder',
                "Reminder: {$a['name']} ({$a['resource']}) on " . fmt_datetime($a['start_at']) . '.', '/student/appointments', 'appt-remind:' . $a['id'])) {
                $db->query('UPDATE appointments SET reminder_sent_at = :n WHERE id = :id', ['n' => Clock::nowSql(), 'id' => $a['id']]);
                $reminders++;
            }
        }
        $expired = 0;
        foreach ($db->fetchAll("SELECT id, user_id FROM appointments WHERE status = 'pending' AND start_at < :n", ['n' => Clock::nowSql()]) as $a) {
            $db->query("UPDATE appointments SET status = 'cancelled', cancel_reason = 'Not confirmed before start time' WHERE id = :id AND status = 'pending'", ['id' => $a['id']]);
            NotificationService::notify((int) $a['user_id'], 'appointment', 'Appointment request lapsed',
                'Your appointment request was not confirmed before its start time and has been cancelled.', '/student/appointments', 'appt-lapse:' . $a['id']);
            $expired++;
        }
        return ['reminders' => $reminders, 'lapsed' => $expired];
    }
}
