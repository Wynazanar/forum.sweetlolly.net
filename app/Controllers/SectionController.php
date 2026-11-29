<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\Section;
use App\Models\Thread;
use App\Services\AuthService;

class SectionController extends Controller
{
    /**
     * GET /section/:slug  — список тем раздела
     */
    public function show(array $params = [])
    {
        $slug = trim(urldecode($params['slug'] ?? $params['section'] ?? ''));
        if ($slug === '') {
            return $this->error(404);
        }

        $sectionModel = new Section();
        $section = $sectionModel->findBySlug($slug);
        if (!$section) {
            return $this->error(404);
        }

        // Раздел = запись с parent_id; категория тоже может иметь темы
        $parent = null;
        $parentId = $section['parent_id'] ?? null;
        if ($parentId !== null && $parentId !== '') {
            $parent = $sectionModel->findById((int)$parentId);
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 20;
        $threadModel = new Thread();
        $total = $threadModel->countPublicByCategory((int)$section['id']);
        $pages = max(1, (int)ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }
        $threads = $threadModel->findPublicByCategory((int)$section['id'], $page, $perPage);

        $this->title = ($section['title'] ?? 'Раздел') . ' | SweetLolly Форум';

        return $this->render('section/show', [
            'section'  => $section,
            'parent'   => $parent,
            'threads'  => $threads,
            'page'     => $page,
            'pages'    => $pages,
            'total'    => $total,
            'canCreate'=> AuthService::check() && empty($section['is_locked']),
        ]);
    }
}
