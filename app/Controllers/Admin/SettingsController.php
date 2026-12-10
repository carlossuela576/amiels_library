<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\PolicyService;

final class SettingsController extends Controller
{
    // ------------------------------------------------------------ system settings (admin)

    public function index(Request $req): Response
    {
        $rows = Database::get()->fetchAll('SELECT * FROM system_settings ORDER BY FIELD(`group`, "general","circulation","accounts","appointments","notifications","maintenance"), `key`');
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['group']][] = $r;
        }
        $tab = isset($groups[$req->str('tab')]) ? $req->str('tab') : 'general';
        return $this->view('admin/settings/index', ['groups' => $groups, 'tab' => $tab]);
    }

    public function save(Request $req): Response
    {
        $group = $req->str('group');
        $db = Database::get();
        $rows = $db->fetchAll('SELECT * FROM system_settings WHERE `group` = :g', ['g' => $group]);
        if (!$rows) {
            throw new HttpException(404);
        }
        $in = $req->array('s');
        $errors = [];
        $changes = [];
        foreach ($rows as $r) {
            $k = $r['key'];
            $label = $r['label'] ?: $k;
            if ($r['type'] === 'bool') {
                $val = isset($in[$k]) ? '1' : '0';
            } else {
                if (!array_key_exists($k, $in)) {
                    continue;
                }
                $val = trim((string) $in[$k]);
                switch ($r['type']) {
                    case 'int':
                        if (!preg_match('/^\d{1,6}$/', $val)) {
                            $errors["s.$k"] = "$label must be a whole number.";
                        }
                        break;
                    case 'decimal':
                        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $val)) {
                            $errors["s.$k"] = "$label must be an amount like 50.00.";
                        }
                        break;
                    case 'time':
                        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $val)) {
                            $errors["s.$k"] = "$label must be a time (HH:MM).";
                        }
                        break;
                    case 'json':
                        $days = array_values(array_unique(array_map('intval', (array) ($in[$k] ?? []))));
                        $days = array_values(array_filter($days, fn ($d) => $d >= 1 && $d <= 7));
                        sort($days);
                        if (!$days) {
                            $errors["s.$k"] = 'Select at least one open day.';
                        }
                        $val = json_encode($days);
                        break;
                    default:
                        if (mb_strlen($val) > 2000) {
                            $errors["s.$k"] = "$label is too long.";
                        }
                        if ($k === 'library_email' && $val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                            $errors["s.$k"] = 'Library e-mail is not a valid address.';
                        }
                        if ($k === 'timezone' && !in_array($val, \DateTimeZone::listIdentifiers(), true)) {
                            $errors["s.$k"] = 'Unknown timezone.';
                        }
                        if (in_array($k, ['library_name', 'currency_symbol'], true) && $val === '') {
                            $errors["s.$k"] = "$label is required.";
                        }
                }
            }
            if ((string) $r['value'] !== $val) {
                $changes[$k] = [$r['value'], $val];
            }
        }
        if ($errors) {
            throw new BusinessException(implode(' ', $errors));
        }
        foreach ($changes as $k => [, $new]) {
            Settings::set($k, $new, (int) Auth::id());
        }
        if ($changes) {
            AuditService::log('settings.update', 'settings', $group, 'Changed: ' . implode(', ', array_keys($changes)),
                array_map(fn ($c) => $c[0], $changes), array_map(fn ($c) => $c[1], $changes));
            PolicyService::clearCache();
        }
        return $this->success($changes ? count($changes) . ' setting(s) saved.' : 'No changes.', "/admin/settings?tab=$group");
    }

    // ------------------------------------------------------------ circulation rules (admin)

    public function rules(Request $req): Response
    {
        $db = Database::get();
        return $this->view('admin/settings/rules', [
            'rules' => $db->fetchAll('SELECT r.*, bc.name AS cat, ct.name AS ctype, u.username FROM circulation_rules r
                LEFT JOIN borrower_categories bc ON bc.id = r.borrower_category_id LEFT JOIN collection_types ct ON ct.id = r.collection_type_id
                LEFT JOIN users u ON u.id = r.updated_by ORDER BY r.borrower_category_id IS NULL, bc.name, r.collection_type_id IS NULL, ct.name'),
            'cats' => $db->fetchAll('SELECT id, name FROM borrower_categories ORDER BY name'),
            'ctypes' => $db->fetchAll('SELECT id, name, is_loanable FROM collection_types ORDER BY name'),
            'edit' => $req->int('edit') ? $db->fetch('SELECT * FROM circulation_rules WHERE id = :id', ['id' => $req->int('edit')]) : null,
        ]);
    }

    public function saveRule(Request $req): Response
    {
        $d = Validator::validate($req->only(['borrower_category_id', 'collection_type_id', 'loan_days', 'max_items', 'max_renewals', 'renewal_days',
            'fine_per_day', 'grace_days', 'max_fine', 'max_holds']), [
            'borrower_category_id' => 'nullable|int|exists:borrower_categories,id', 'collection_type_id' => 'nullable|int|exists:collection_types,id',
            'loan_days' => 'required|int|between:1,365', 'max_items' => 'required|int|between:0,100', 'max_renewals' => 'required|int|between:0,20',
            'renewal_days' => 'required|int|between:1,365', 'fine_per_day' => 'required|money', 'grace_days' => 'required|int|between:0,60',
            'max_fine' => 'nullable|money', 'max_holds' => 'required|int|between:0,50',
        ]);
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $d['holds_allowed'] = $req->bool('holds_allowed') ? 1 : 0;
        $d['updated_by'] = Auth::id();
        $db = Database::get();
        $id = $req->int('id');
        $dup = $db->fetchColumn('SELECT id FROM circulation_rules WHERE borrower_category_id <=> :c AND collection_type_id <=> :t AND id <> :id',
            ['c' => $d['borrower_category_id'], 't' => $d['collection_type_id'], 'id' => $id]);
        if ($dup) {
            throw new BusinessException('A rule for this borrower category and collection type already exists — edit that rule instead.');
        }
        if ($id) {
            $before = $db->fetch('SELECT * FROM circulation_rules WHERE id = :id', ['id' => $id]);
            $db->update('circulation_rules', $d, 'id = :id', ['id' => $id]);
            AuditService::log('rule.update', 'circulation_rule', $id, 'Updated circulation rule (applies to new loans only)', $before, $d);
        } else {
            $id = $db->insert('circulation_rules', $d);
            AuditService::log('rule.create', 'circulation_rule', $id, 'Created circulation rule', null, $d);
        }
        PolicyService::clearCache();
        return $this->success('Rule saved. Existing loans keep the terms they were issued under.', '/admin/rules');
    }

    public function deleteRule(Request $req): Response
    {
        $id = (int) $req->param('id');
        $db = Database::get();
        $r = $db->fetch('SELECT * FROM circulation_rules WHERE id = :id', ['id' => $id]);
        if (!$r) {
            throw new HttpException(404);
        }
        if ($r['borrower_category_id'] === null && $r['collection_type_id'] === null) {
            throw new BusinessException('The default rule (any category, any collection) cannot be deleted.');
        }
        $db->query('UPDATE loans SET rule_id = NULL WHERE rule_id = :id', ['id' => $id]);
        $db->query('DELETE FROM circulation_rules WHERE id = :id', ['id' => $id]);
        AuditService::log('rule.delete', 'circulation_rule', $id, 'Deleted circulation rule', $r);
        PolicyService::clearCache();
        return $this->success('Rule deleted.', '/admin/rules');
    }

    // ------------------------------------------------------------ holidays (staff)

    public function holidays(Request $req): Response
    {
        $db = Database::get();
        return $this->view('admin/settings/holidays', [
            'rows' => $db->fetchAll('SELECT h.*, u.username FROM holidays h LEFT JOIN users u ON u.id = h.created_by ORDER BY h.start_date DESC'),
            'openDays' => (function () {
                $v = Settings::get('open_days', [1, 2, 3, 4, 5, 6]);
                return array_map('intval', is_array($v) ? $v : (json_decode((string) $v, true) ?: []));
            })(),
        ]);
    }

    public function saveHoliday(Request $req): Response
    {
        $d = Validator::validate($req->only(['name', 'start_date', 'end_date']), ['name' => 'required|max:120', 'start_date' => 'required|date', 'end_date' => 'nullable|date']);
        $end = $d['end_date'] ?: $d['start_date'];
        if ($end < $d['start_date']) {
            throw new BusinessException('The end date must be on or after the start date.');
        }
        $id = Database::get()->insert('holidays', ['name' => $d['name'], 'start_date' => $d['start_date'], 'end_date' => $end,
            'created_by' => Auth::id(), 'created_at' => Clock::nowSql()]);
        AuditService::log('holiday.create', 'holiday', $id, "Closure \"{$d['name']}\" {$d['start_date']} – $end");
        PolicyService::clearCache();
        return $this->success('Closure added. New due dates will skip it; existing due dates are not changed.', '/admin/holidays');
    }

    public function deleteHoliday(Request $req): Response
    {
        $id = (int) $req->param('id');
        Database::get()->query('DELETE FROM holidays WHERE id = :id', ['id' => $id]);
        AuditService::log('holiday.delete', 'holiday', $id, 'Removed closure');
        PolicyService::clearCache();
        return $this->success('Closure removed.', '/admin/holidays');
    }
}
