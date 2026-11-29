<?php
namespace App\Controllers;

use Core\Controller;
use App\Models\Section;
use App\Models\Thread;
use App\Models\User;
use App\Services\AuthService;

class MainController extends Controller
{
    public function index()
    {
        $this->title = 'Форум | SweetLolly';

        $sectionModel = new Section();
        $threadModel = new Thread();
        $userModel = new User();

        // Дерево категорий: только метаданные + COUNT (без списка тем)
        $categories = [];
        try {
            $categories = $sectionModel->getTree();
        } catch (\Throwable $e) {
            $categories = [];
        }

        // Несколько свежих тем по всему форуму (1 лёгкий запрос)
        $recent = [];
        try {
            $recent = $threadModel->findRecentPublic(10);
        } catch (\Throwable $e) {
        }

        $online = [];
        $members = 0;
        $topics = 0;
        try {
            $online = $userModel->findOnline(15, 12);
            $members = $userModel->countAll();
            $topics = $threadModel->countPublished();
        } catch (\Throwable $e) {
        }

        return $this->render('main/index', [
            'categories' => $categories,
            'recent'     => $recent,
            'online'     => $online,
            'stats'      => [
                'members' => $members,
                'topics'  => $topics,
                'online'  => count($online),
            ],
            'canCreate'  => AuthService::check(),
        ]);
    }
}
