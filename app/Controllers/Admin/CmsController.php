<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Clock;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;

/** Announcements, website pages and FAQs. Content is stored as plain text / safe Markdown and escaped on output. */
final class CmsController extends Controller
{
    public function announcements(Request $req): Response
    {
        $db = Database::get();
        return $this->view('admin/cms/announcements', [
            'rows' => $db->fetchAll('SELECT a.*, u.username FROM announcements a LEFT JOIN users u ON u.id = a.created_by ORDER BY a.is_pinned DESC, a.publish_at DESC'),
            'edit' => $req->int('edit') ? $db->fetch('SELECT * FROM announcements WHERE id = :id', ['id' => $req->int('edit')]) : null,
        ]);
    }

    public function saveAnnouncement(Request $req): Response
    {
        $d = Validator::validate($req->only(['title', 'body', 'type', 'audience', 'publish_at', 'expires_at']), [
            'title' => 'required|max:200', 'body' => 'required|max:5000', 'type' => 'required|in:announcement,news',
            'audience' => 'required|in:public,students,staff', 'publish_at' => 'nullable|datetime', 'expires_at' => 'nullable|datetime',
        ]);
        $row = [
            'title' => $d['title'], 'body' => $d['body'], 'type' => $d['type'], 'audience' => $d['audience'],
            'publish_at' => $d['publish_at'] ? date('Y-m-d H:i:s', strtotime($d['publish_at'])) : Clock::nowSql(),
            'expires_at' => $d['expires_at'] ? date('Y-m-d H:i:s', strtotime($d['expires_at'])) : null,
            'is_pinned' => $req->bool('is_pinned') ? 1 : 0, 'is_published' => $req->bool('is_published') ? 1 : 0,
        ];
        if ($row['expires_at'] && $row['expires_at'] <= $row['publish_at']) {
            return $this->error('The expiry must be after the publish date.', '/admin/announcements');
        }
        $db = Database::get();
        if ($id = $req->int('id')) {
            $db->update('announcements', $row, 'id = :id', ['id' => $id]);
            AuditService::log('cms.announcement_update', 'announcement', $id, "Updated announcement \"{$row['title']}\"");
        } else {
            $row += ['created_by' => $this->user()['id'], 'created_at' => Clock::nowSql()];
            $id = $db->insert('announcements', $row);
            AuditService::log('cms.announcement_create', 'announcement', $id, "Posted announcement \"{$row['title']}\"");
        }
        return $this->success('Announcement saved.', '/admin/announcements');
    }

    public function deleteAnnouncement(Request $req): Response
    {
        $id = (int) $req->param('id');
        $db = Database::get();
        $a = $db->fetch('SELECT * FROM announcements WHERE id = :id', ['id' => $id]);
        if (!$a) {
            throw new HttpException(404);
        }
        $db->query('DELETE FROM announcements WHERE id = :id', ['id' => $id]);
        AuditService::log('cms.announcement_delete', 'announcement', $id, "Deleted announcement \"{$a['title']}\"", $a);
        return $this->success('Announcement deleted.', '/admin/announcements');
    }

    public function pages(Request $req): Response
    {
        $db = Database::get();
        return $this->view('admin/cms/pages', [
            'pages' => $db->fetchAll('SELECT p.*, u.username FROM content_pages p LEFT JOIN users u ON u.id = p.updated_by ORDER BY p.title'),
            'faqs' => $db->fetchAll('SELECT * FROM faqs ORDER BY sort_order, id'),
        ]);
    }

    public function editPage(Request $req): Response
    {
        $p = Database::get()->fetch('SELECT * FROM content_pages WHERE id = :id', ['id' => (int) $req->param('id')]);
        return $this->view('admin/cms/page_edit', ['p' => $this->notFoundUnless($p ?: null)]);
    }

    public function savePage(Request $req): Response
    {
        $id = (int) $req->param('id');
        $db = Database::get();
        $before = $this->notFoundUnless($db->fetch('SELECT * FROM content_pages WHERE id = :id', ['id' => $id]) ?: null);
        $d = Validator::validate($req->only(['title', 'body']), ['title' => 'required|max:150', 'body' => 'required|max:50000']);
        $db->update('content_pages', ['title' => $d['title'], 'body' => $d['body'], 'show_in_footer' => $req->bool('show_in_footer') ? 1 : 0,
            'is_published' => $req->bool('is_published') ? 1 : 0, 'updated_by' => $this->user()['id']], 'id = :id', ['id' => $id]);
        AuditService::log('cms.page_update', 'content_page', $id, "Updated page \"{$d['title']}\"", ['title' => $before['title'], 'length' => strlen($before['body'])]);
        return $this->success('Page saved.', '/admin/pages');
    }

    public function saveFaq(Request $req): Response
    {
        $d = Validator::validate($req->only(['question', 'answer', 'sort_order']), [
            'question' => 'required|max:255', 'answer' => 'required|max:5000', 'sort_order' => 'nullable|int|between:0,999']);
        $row = ['question' => $d['question'], 'answer' => $d['answer'], 'sort_order' => (int) ($d['sort_order'] ?: 0), 'is_published' => $req->bool('is_published') ? 1 : 0];
        $db = Database::get();
        if ($id = $req->int('id')) {
            $db->update('faqs', $row, 'id = :id', ['id' => $id]);
        } else {
            $id = $db->insert('faqs', $row);
        }
        AuditService::log('cms.faq', 'faq', $id, 'Saved FAQ: ' . mb_strimwidth($d['question'], 0, 80, '…'));
        return $this->success('FAQ saved.', '/admin/pages#faqs');
    }

    public function deleteFaq(Request $req): Response
    {
        $id = (int) $req->param('id');
        Database::get()->query('DELETE FROM faqs WHERE id = :id', ['id' => $id]);
        AuditService::log('cms.faq_delete', 'faq', $id, 'Deleted FAQ');
        return $this->success('FAQ deleted.', '/admin/pages#faqs');
    }
}
