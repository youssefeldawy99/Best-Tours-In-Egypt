<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$DATA_FILE = __DIR__ . '/site-data.json';
$BACKUP_DIR = __DIR__ . '/backups';
$SESSION_FILE = $BACKUP_DIR . '/.sessions.json';
$SITEMAP_FILE = __DIR__ . '/sitemap.xml';

if (!is_dir($BACKUP_DIR)) {
    @mkdir($BACKUP_DIR, 0755, true);
}

function respond($ok, $payload = [], $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(['ok' => $ok], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function load_data($file) {
    if (!file_exists($file)) return null;
    $raw = file_get_contents($file);
    return json_decode($raw, true);
}

function get_sessions($file) {
    if (!file_exists($file)) return [];
    $raw = @file_get_contents($file);
    $arr = json_decode($raw, true);
    return is_array($arr) ? $arr : [];
}

function save_sessions($file, $sessions) {
    $now = time();
    $clean = [];
    foreach ($sessions as $tok => $exp) {
        if ($exp > $now) $clean[$tok] = $exp;
    }
    file_put_contents($file, json_encode($clean), LOCK_EX);
}

function verify_token($sessionFile) {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+([a-f0-9]{64})/i', $auth, $m)) {
        $tok = $m[1];
        $sessions = get_sessions($sessionFile);
        if (isset($sessions[$tok]) && $sessions[$tok] > time()) {
            return true;
        }
    }
    return false;
}

function rebuild_sitemap($data, $sitemapFile) {
    $base = 'https://www.besttoursinegypt.com';
    $today = date('Y-m-d');
    $urls = [
        [$base . '/', '1.0', 'daily'],
        [$base . '/#packages', '0.9', 'weekly'],
        [$base . '/#daytours', '0.9', 'weekly'],
        [$base . '/#cruises', '0.9', 'weekly'],
        [$base . '/#about', '0.7', 'monthly'],
        [$base . '/#contact', '0.7', 'monthly'],
        [$base . '/#payment', '0.6', 'monthly'],
    ];
    foreach (($data['packages'] ?? []) as $item) {
        if (($item['status'] ?? '') === 'publish') {
            $urls[] = [$base . '/#tour/' . htmlspecialchars($item['slug']), '0.85', 'weekly'];
        }
    }
    foreach (($data['dayTours'] ?? []) as $item) {
        if (($item['status'] ?? '') === 'publish') {
            $urls[] = [$base . '/#daytour/' . htmlspecialchars($item['slug']), '0.8', 'weekly'];
        }
    }
    foreach (($data['cruises'] ?? []) as $item) {
        if (($item['status'] ?? '') === 'publish') {
            $urls[] = [$base . '/#cruise/' . htmlspecialchars($item['slug']), '0.85', 'weekly'];
        }
    }
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    foreach ($urls as $u) {
        $xml .= "  <url><loc>{$u[0]}</loc><lastmod>{$today}</lastmod><changefreq>{$u[2]}</changefreq><priority>{$u[1]}</priority></url>\n";
    }
    $xml .= "</urlset>\n";
    @file_put_contents($sitemapFile, $xml, LOCK_EX);
}

$action = $_GET['action'] ?? '';

if ($action === 'ping') {
    respond(true, ['mode' => 'hostinger-php', 'version' => '1.0']);
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    $user = trim($body['username'] ?? '');
    $passHash = trim($body['passwordHash'] ?? '');
    $data = load_data($DATA_FILE);
    if (!$data) respond(false, ['error' => 'site-data.json missing'], 500);

    $expectedUser = $data['meta']['adminUser'] ?? 'admin';
    $expectedHash = $data['meta']['adminPassHash'] ?? hash('sha256', 'Damas@2026');

    if (hash_equals($expectedUser, $user) && hash_equals($expectedHash, $passHash)) {
        $token = bin2hex(random_bytes(32));
        $sessions = get_sessions($SESSION_FILE);
        $sessions[$token] = time() + (12 * 3600);
        save_sessions($SESSION_FILE, $sessions);
        respond(true, ['token' => $token]);
    } else {
        respond(false, ['error' => 'Invalid username or password'], 401);
    }
}

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_token($SESSION_FILE)) respond(false, ['error' => 'Unauthorized'], 401);
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !isset($decoded['meta'])) {
        respond(false, ['error' => 'Invalid JSON payload'], 400);
    }
    if (file_exists($DATA_FILE)) {
        $bakName = $BACKUP_DIR . '/site-data-' . date('Ymd-His') . '.json';
        @copy($DATA_FILE, $bakName);
        // Keep last 20 backups
        $files = glob($BACKUP_DIR . '/site-data-*.json');
        if (is_array($files) && count($files) > 20) {
            sort($files);
            foreach (array_slice($files, 0, count($files) - 20) as $old) @unlink($old);
        }
    }
    $pretty = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if (file_put_contents($DATA_FILE, $pretty, LOCK_EX) === false) {
        respond(false, ['error' => 'Failed to write site-data.json. Check permissions.'], 500);
    }
    rebuild_sitemap($decoded, $SITEMAP_FILE);
    respond(true, ['savedAt' => date('c')]);
}

if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_token($SESSION_FILE)) respond(false, ['error' => 'Unauthorized'], 401);
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        respond(false, ['error' => 'No valid file uploaded'], 400);
    }
    $file = $_FILES['file'];
    if ($file['size'] > 8 * 1024 * 1024) {
        respond(false, ['error' => 'Max file size is 8MB'], 400);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];
    if (!isset($allowed[$mime])) {
        respond(false, ['error' => 'Only JPG, PNG, and WEBP images are allowed'], 400);
    }
    $ext = $allowed[$mime];
    $subDir = 'wp-content/uploads/' . date('Y/m');
    $targetDir = __DIR__ . '/' . $subDir;
    if (!is_dir($targetDir)) @mkdir($targetDir, 0755, true);

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($file['name'], PATHINFO_FILENAME));
    $safeBase = trim($safeBase, '-') ?: 'tour-photo';
    $finalName = $safeBase . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;
    $dest = $targetDir . '/' . $finalName;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        respond(false, ['error' => 'Failed to save uploaded image'], 500);
    }
    respond(true, ['path' => $subDir . '/' . $finalName]);
}

respond(false, ['error' => 'Unknown action'], 404);
