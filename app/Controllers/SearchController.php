<?php
namespace App\Controllers;

use Core\Controller;
use App\Services\SearchService;
use App\Models\Section;

class SearchController extends Controller
{
    /** GET /search */
    public function index(array $params = [])
    {
        $q = trim((string)($_GET['q'] ?? ''));
        $type = strtolower(trim((string)($_GET['type'] ?? 'all')));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $categoryId = isset($_GET['section']) ? (int)$_GET['section'] : null;
        if ($categoryId !== null && $categoryId <= 0) {
            $categoryId = null;
        }

        $svc = new SearchService();
        $result = $svc->search($q, $type, $page, 12, $categoryId);

        // история поиска (сессия)
        if ($q !== '' && mb_strlen($q) >= 2) {
            if (!isset($_SESSION['search_history']) || !is_array($_SESSION['search_history'])) {
                $_SESSION['search_history'] = [];
            }
            $_SESSION['search_history'] = array_values(array_unique(array_merge(
                [$q],
                array_filter($_SESSION['search_history'], static fn($x) => mb_strtolower((string)$x) !== mb_strtolower($q))
            )));
            $_SESSION['search_history'] = array_slice($_SESSION['search_history'], 0, 10);
            try {
                $svc->logQuery($q, (int)$result['total']);
            } catch (\Throwable $e) {
            }
        }

        $sections = [];
        try {
            $sections = (new Section())->getSectionOptionsFlat();
        } catch (\Throwable $e) {
            $sections = [];
        }

        $this->title = ($q !== '' ? ('«' . $q . '» — поиск') : 'Поиск') . ' | SweetLolly';

        return $this->render('search/index', [
            'q'          => $result['q'],
            'type'       => $result['type'],
            'result'     => $result,
            'page'       => $page,
            'categoryId' => $categoryId,
            'sections'   => $sections,
            'perPage'    => 12,
            'history'    => array_values($_SESSION['search_history'] ?? []),
            'popular'    => (new SearchService())->popularQueries(8),
        ]);
    }

    /** GET /api/search?q=... — live-подсказки */
    public function api(array $params = []): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        $q = trim((string)($_GET['q'] ?? ''));
        $limit = max(3, min(12, (int)($_GET['limit'] ?? 8)));

        try {
            $data = (new SearchService())->suggest($q, $limit);
            // Абсолютные url через helper
            foreach ($data['items'] as &$it) {
                $path = (string)($it['url'] ?? '/');
                $it['href'] = function_exists('url') ? url($path) : $path;
            }
            unset($it);
            echo json_encode([
                'ok'    => true,
                'q'     => $data['q'],
                'items' => $data['items'],
            ], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'items' => [], 'error' => 'search_failed']);
        }
        exit;
    }
}
