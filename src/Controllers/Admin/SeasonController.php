<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Medoo\Medoo;
use Twig\Environment;
use App\Middleware\AuthMiddleware;

class SeasonController
{
    public function __construct(
        private Medoo $db,
        private Environment $twig,
        private array $config
    ) {}

    private function requireEditor(): void
    {
        AuthMiddleware::requireRole(['admin', 'editor'], $this->config['base_path'] . '/admin/login');
    }

    public function index(): void
    {
        AuthMiddleware::requireLogin($this->config['base_path'] . '/admin/login');

        $seasons = $this->db->select('seasons', '*', [
            'ORDER' => ['start_date' => 'DESC'],
        ]);

        echo $this->twig->render('admin/seasons/index.twig', [
            'seasons' => $seasons,
            'flash'   => $this->getFlash(),
        ]);
    }

    public function create(): void
    {
        $this->requireEditor();
        echo $this->twig->render('admin/seasons/form.twig', [
            'season' => null,
            'errors' => [],
        ]);
    }

    public function store(): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            echo $this->twig->render('admin/seasons/form.twig', [
                'season' => $data,
                'errors' => $errors,
            ]);
            return;
        }

        $this->db->insert('seasons', [
            'name'       => $data['name'],
            'start_date' => $data['start_date'],
            'end_date'   => $data['end_date'],
            'is_active'  => isset($data['is_active']) ? 1 : 0,
        ]);

        if (isset($data['is_active'])) {
            $id = $this->db->id();
            $this->db->update('seasons', ['is_active' => 0], ['id[!]' => $id]);
        }

        $_SESSION['flash']['success'] = 'シーズンを登録しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/seasons');
        exit;
    }

    public function edit(int $id): void
    {
        $this->requireEditor();
        $season = $this->findOrFail($id);

        echo $this->twig->render('admin/seasons/form.twig', [
            'season' => $season,
            'errors' => [],
        ]);
    }

    public function update(int $id): void
    {
        $this->requireEditor();
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $data   = $this->sanitize($_POST);
        $errors = $this->validate($data);

        if ($errors) {
            $data['id'] = $id;
            echo $this->twig->render('admin/seasons/form.twig', [
                'season' => $data,
                'errors' => $errors,
            ]);
            return;
        }

        $isActive = isset($data['is_active']) ? 1 : 0;

        $this->db->update('seasons', [
            'name'       => $data['name'],
            'start_date' => $data['start_date'],
            'end_date'   => $data['end_date'],
            'is_active'  => $isActive,
        ], ['id' => $id]);

        if ($isActive) {
            $this->db->update('seasons', ['is_active' => 0], ['id[!]' => $id]);
        }

        $_SESSION['flash']['success'] = 'シーズンを更新しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/seasons');
        exit;
    }

    public function destroy(int $id): void
    {
        AuthMiddleware::requireRole(['admin'], $this->config['base_path'] . '/admin/login');
        AuthMiddleware::verifyCsrf();
        $this->findOrFail($id);

        $this->db->delete('seasons', ['id' => $id]);

        $_SESSION['flash']['success'] = 'シーズンを削除しました。';
        header('Location: ' . $this->config['base_path'] . '/admin/seasons');
        exit;
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (empty($data['name']))       $errors['name']       = 'シーズン名は必須です。';
        if (empty($data['start_date'])) $errors['start_date'] = '開始日は必須です。';
        if (empty($data['end_date']))   $errors['end_date']   = '終了日は必須です。';
        if (!empty($data['start_date']) && !empty($data['end_date'])
            && $data['start_date'] > $data['end_date']) {
            $errors['end_date'] = '終了日は開始日以降の日付を指定してください。';
        }
        return $errors;
    }

    private function sanitize(array $post): array
    {
        return [
            'name'       => trim($post['name'] ?? ''),
            'start_date' => trim($post['start_date'] ?? ''),
            'end_date'   => trim($post['end_date'] ?? ''),
            'is_active'  => $post['is_active'] ?? null,
        ];
    }

    private function findOrFail(int $id): array
    {
        $season = $this->db->get('seasons', '*', ['id' => $id]);
        if (!$season) {
            http_response_code(404);
            echo 'シーズンが見つかりません。';
            exit;
        }
        return $season;
    }

    private function getFlash(): array
    {
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $flash;
    }
}
