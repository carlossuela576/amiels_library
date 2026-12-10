<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;

/** Simple lookup lists: categories, publishers, authors, locations, collection types, departments, borrower categories. */
final class TaxonomyController extends Controller
{
    /** type => [table, label, fields(rule map), usage checks [table, column]] */
    private const TYPES = [
        'categories' => ['categories', 'Categories', ['name' => 'required|max:100', 'code' => 'nullable|max:20', 'description' => 'nullable|max:255', 'is_active' => 'nullable|in:0,1'], [['books', 'category_id']]],
        'publishers' => ['publishers', 'Publishers', ['name' => 'required|max:150', 'place' => 'nullable|max:100'], [['books', 'publisher_id']]],
        'authors' => ['authors', 'Authors', ['name' => 'required|max:150'], [['book_authors', 'author_id']]],
        'locations' => ['locations', 'Locations / shelves', ['branch' => 'required|max:100', 'name' => 'required|max:100', 'is_pickup' => 'nullable|in:0,1', 'is_active' => 'nullable|in:0,1'], [['book_copies', 'location_id']]],
        'collection_types' => ['collection_types', 'Collection types', ['code' => 'required|max:10|alpha_dash', 'name' => 'required|max:100', 'is_loanable' => 'nullable|in:0,1'], [['books', 'collection_type_id'], ['circulation_rules', 'collection_type_id']]],
        'departments' => ['departments', 'Departments', ['name' => 'required|max:120', 'code' => 'nullable|max:20', 'is_active' => 'nullable|in:0,1'], [['student_profiles', 'department_id']]],
        'borrower_categories' => ['borrower_categories', 'Borrower categories', ['code' => 'required|max:20|alpha_dash', 'name' => 'required|max:100', 'description' => 'nullable|max:255'], [['student_profiles', 'borrower_category_id'], ['circulation_rules', 'borrower_category_id']]],
    ];
    private const BOOLS = ['is_active', 'is_pickup', 'is_loanable'];

    private function type(string $t): array
    {
        if (!isset(self::TYPES[$t])) {
            throw new HttpException(404);
        }
        return self::TYPES[$t];
    }

    public function index(Request $req): Response
    {
        $tab = isset(self::TYPES[$req->str('tab')]) ? $req->str('tab') : 'categories';
        [$table, , , $uses] = self::TYPES[$tab];
        $usage = implode(' + ', array_map(fn ($u) => "(SELECT COUNT(*) FROM {$u[0]} x WHERE x.{$u[1]} = t.id)", $uses));
        $order = $tab === 'locations' ? 'branch, name' : 'name';
        $rows = Database::get()->fetchAll("SELECT t.*, ($usage) AS used FROM $table t ORDER BY $order");
        return $this->view('admin/taxonomy', ['tab' => $tab, 'types' => self::TYPES, 'rows' => $rows]);
    }

    public function save(Request $req): Response
    {
        $t = (string) $req->param('type');
        [$table, $label, $rules] = $this->type($t);
        $id = $req->int('id');
        $d = Validator::validate($req->only(array_keys($rules)), $rules);
        foreach (self::BOOLS as $b) {
            if (array_key_exists($b, $rules)) {
                $d[$b] = $req->bool($b) ? 1 : 0;
            }
        }
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $db = Database::get();
        // Uniqueness on name (and code where present)
        foreach (['name', 'code'] as $col) {
            if (!empty($d[$col]) && !in_array($t, ['locations'], true)) {
                if ($db->fetchColumn("SELECT COUNT(*) FROM $table WHERE $col = :v AND id <> :id", ['v' => $d[$col], 'id' => $id])) {
                    throw new BusinessException(ucfirst($col) . " \"{$d[$col]}\" already exists.");
                }
            }
        }
        if ($id) {
            $before = $db->fetch("SELECT * FROM $table WHERE id = :id", ['id' => $id]);
            if (!$before) {
                throw new HttpException(404);
            }
            $db->update($table, $d, 'id = :id', ['id' => $id]);
            AuditService::log("taxonomy.update", $table, $id, "Updated $label entry", $before, $d);
        } else {
            if ($t === 'departments') {
                $d['created_at'] = \App\Core\Clock::nowSql();
            }
            $id = $db->insert($table, $d);
            AuditService::log("taxonomy.create", $table, $id, "Added $label entry " . ($d['name'] ?? ''));
        }
        return $this->success('Saved.', "/admin/taxonomy?tab=$t");
    }

    public function delete(Request $req): Response
    {
        $t = (string) $req->param('type');
        [$table, $label, , $uses] = $this->type($t);
        $id = (int) $req->param('id');
        $db = Database::get();
        foreach ($uses as [$ut, $uc]) {
            if ((int) $db->fetchColumn("SELECT COUNT(*) FROM $ut WHERE $uc = :id", ['id' => $id]) > 0) {
                throw new BusinessException('This entry is in use and cannot be deleted' . (in_array($t, ['categories', 'departments', 'locations'], true) ? ' — deactivate it instead.' : '.'));
            }
        }
        $row = $db->fetch("SELECT * FROM $table WHERE id = :id", ['id' => $id]);
        if (!$row) {
            throw new HttpException(404);
        }
        $db->query("DELETE FROM $table WHERE id = :id", ['id' => $id]);
        AuditService::log('taxonomy.delete', $table, $id, "Deleted $label entry", $row);
        return $this->success('Deleted.', "/admin/taxonomy?tab=$t");
    }
}
