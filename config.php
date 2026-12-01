<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// CẤU HÌNH CHỦ CÂY (ĐỔI MẬT KHẨU TẠI ĐÂY)
// ==========================================
$ADMIN_PASSWORD     = 'Noel2026@';
$DEFAULT_TREE_TITLE = 'Cây Thông Giáng Sinh 🎄';
$DATA_FILE          = __DIR__ . '/wishes_secret_store.php';

function load_store(string $file, string $defaultTitle): array {
    if (!file_exists($file)) {
        $initial = [
            'tree_title' => $defaultTitle,
            'wishes'     => []
        ];
        save_store($file, $initial);
        return $initial;
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return ['tree_title' => $defaultTitle, 'wishes' => []];
    }
    $lines = explode("\n", $raw, 2);
    $data  = json_decode($lines[1] ?? '{}', true);
    if (!is_array($data)) {
        return ['tree_title' => $defaultTitle, 'wishes' => []];
    }
    $data['tree_title'] = $data['tree_title'] ?? $defaultTitle;
    $data['wishes']     = is_array($data['wishes'] ?? null) ? $data['wishes'] : [];
    return $data;
}

function save_store(string $file, array $data): bool {
    $guard   = "<?php http_response_code(403); exit('Forbidden'); ?>\n";
    $payload = $guard . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return file_put_contents($file, $payload, LOCK_EX) !== false;
}

function is_admin(): bool {
    return !empty($_SESSION['is_tree_admin']) && $_SESSION['is_tree_admin'] === true;
}

function json_response(array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}
