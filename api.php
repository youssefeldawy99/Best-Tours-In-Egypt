<?php
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$DATA_FILE    = __DIR__ . '/site-data.json';
$BACKUP_DIR   = __DIR__ . '/backups';
$SESSION_FILE = $BACKUP_DIR . '/.sessions.json';
$USERS_FILE   = $BACKUP_DIR . '/.users.json';
$SITEMAP_FILE = __DIR__ . '/sitemap.xml';

if (!is_dir($BACKUP_DIR)) {
    @mkdir($BACKUP_DIR, 0755, true);
}

function respond($ok, $payload = [], $code = 200) {
    http_response_code($code);
    echo json_encode(array_merge(['ok' => $ok], $payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function load_json($file, $default = null) {
    if (!file_exists($file)) return $default;
    $arr = json_decode(@file_get_contents($file), true);
    return is_array($arr) ? $arr : $default;
}

function save_json($file, $data) {
    return file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

function get_users($usersFile, $dataFile) {
    $users = load_json($usersFile, null);
    if (is_array($users) && count($users) > 0) return $users;

    // تهيئة أول مدير من البيانات القديمة أو الافتراضية ثم حفظه في الملف المحمي
    $siteData = load_json($dataFile, []);
    $initUser = $siteData['meta']['adminUser'] ?? 'admin';
    $initHash = $siteData['meta']['adminPassHash'] ?? hash('sha256', 'Damas@2026');
    $defaultUsers = [[
        'id' => 'u_1',
        'username' => $initUser,
        'displayName' => 'المدير العام (Admin)',
        'role' => 'super_admin',
        'passwordHash' => $initHash,
        'active' => true,
        'createdAt' => date('Y-m-d')
    ]];
    save_json($usersFile, $defaultUsers);
    return $defaultUsers;
}

function verify_token($sessionFile) {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+([a-f0-9]{64})/i', $auth, $m)) {
        $tok = $m[1];
        $sessions = load_json($sessionFile, []);
        if (isset($sessions[$tok]) && ($sessions[$tok]['exp'] ?? 0) > time()) {
            return $sessions[$tok];
        }
    }
    return null;
}

function rebuild_seo_pages_and_sitemap($data, $sitemapFile) {
    $base = 'https://www.besttoursinegypt.com';
    $today = date('Y-m-d');
    $urls = [
        [$base . '/', '1.0', 'daily'],
        [$base . '/packages/', '0.9', 'weekly'],
        [$base . '/day-tours/', '0.9', 'weekly'],
        [$base . '/cruises/', '0.9', 'weekly'],
        [$base . '/about/', '0.7', 'monthly'],
        [$base . '/contact/', '0.7', 'monthly'],
        [$base . '/payment/', '0.6', 'monthly'],
    ];

    $indexHtml = file_exists(__DIR__ . '/index.html') ? file_get_contents(__DIR__ . '/index.html') : '';

    $groups = [
        ['items' => $data['packages'] ?? [], 'prefix' => 'package', 'prio' => '0.85'],
        ['items' => $data['dayTours'] ?? [], 'prefix' => 'tour',    'prio' => '0.80'],
        ['items' => $data['cruises']  ?? [], 'prefix' => 'cruise',  'prio' => '0.85'],
    ];

    foreach ($groups as $g) {
        foreach ($g['items'] as $item) {
            if (($item['status'] ?? '') !== 'publish' || empty($item['slug'])) continue;
            $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $item['slug']);
            $urls[] = [$base . '/' . $g['prefix'] . '/' . $slug . '/', $g['prio'], 'weekly'];

            // توليد صفحة HTML حقيقية لكل رحلة بميتا تاجز مخصصة لمحركات البحث
            if ($indexHtml) {
                $dir = __DIR__ . '/' . $g['prefix'] . '/' . $slug;
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $mTitle = htmlspecialchars($item['seo']['metaTitle'] ?? ($item['title'] . ' | Best Tours in Egypt'), ENT_QUOTES, 'UTF-8');
                $mDesc  = htmlspecialchars($item['seo']['metaDescription'] ?? ($item['brief'] ?? ''), ENT_QUOTES, 'UTF-8');
                $pageHtml = preg_replace('/<title id="docTitle">.*?<\/title>/s', '<title id="docTitle">' . $mTitle . '</title>', $indexHtml);
                $pageHtml = preg_replace('/<meta id="docDesc" name="description" content=".*?"\s*\/?>/s', '<meta id="docDesc" name="description" content="' . $mDesc . '" />', $pageHtml);
                @file_put_contents($dir . '/index.html', $pageHtml, LOCK_EX);
            }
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
    respond(true, ['mode' => 'hostinger-php', 'version' => '2.0']);
}

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    $user = trim($body['username'] ?? '');
    $passHash = trim($body['passwordHash'] ?? '');
    $users = get_users($USERS_FILE, $DATA_FILE);

    $found = null;
    foreach ($users as $u) {
        if (($u['active'] ?? true) && hash_equals($u['username'], $user) && hash_equals($u['passwordHash'], $passHash)) {
            $found = $u;
            break;
        }
    }

    if ($found) {
        $token = bin2hex(random_bytes(32));
        $sessions = load_json($SESSION_FILE, []);
        $now = time();
        foreach ($sessions as $k => $v) { if (($v['exp'] ?? 0) <= $now) unset($sessions[$k]); }
        $sessions[$token] = [
            'userId' => $found['id'],
            'username' => $found['username'],
            'displayName' => $found['displayName'],
            'role' => $found['role'],
            'exp' => $now + (12 * 3600)
        ];
        save_json($SESSION_FILE, $sessions);
        respond(true, [
            'token' => $token,
            'user' => [
                'id' => $found['id'],
                'username' => $found['username'],
                'displayName' => $found['displayName'],
                'role' => $found['role']
            ]
        ]);
    } else {
        respond(false, ['error' => 'بيانات الدخول غير صحيحة أو الحساب معطل'], 401);
    }
}

if ($action === 'users' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $sess = verify_token($SESSION_FILE);
    if (!$sess) respond(false, ['error' => 'Unauthorized'], 401);
    $users = get_users($USERS_FILE, $DATA_FILE);
    $safe = array_map(function($u) {
        unset($u['passwordHash']);
        return $u;
    }, $users);
    respond(true, ['users' => $safe, 'currentUser' => $sess]);
}

if ($action === 'save_users' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = verify_token($SESSION_FILE);
    if (!$sess) respond(false, ['error' => 'Unauthorized'], 401);
    $body = json_decode(file_get_contents('php://input'), true);
    $op = $body['op'] ?? '';
    $users = get_users($USERS_FILE, $DATA_FILE);

    if ($op === 'change_own_password') {
        $newHash = trim($body['newPasswordHash'] ?? '');
        if (strlen($newHash) !== 64) respond(false, ['error' => 'كلمة مرور غير صالحة'], 400);
        foreach ($users as &$u) {
            if ($u['id'] === $sess['userId']) {
                $u['passwordHash'] = $newHash;
                if (!empty($body['displayName'])) $u['displayName'] = trim($body['displayName']);
            }
        }
        save_json($USERS_FILE, $users);
        respond(true);
    }

    if ($sess['role'] !== 'super_admin') {
        respond(false, ['error' => 'هذه الصلاحية للمدير العام فقط'], 403);
    }

    if ($op === 'add_user') {
        $uname = trim($body['username'] ?? '');
        $dname = trim($body['displayName'] ?? $uname);
        $role  = in_array($body['role'] ?? '', ['super_admin', 'editor']) ? $body['role'] : 'editor';
        $phash = trim($body['passwordHash'] ?? '');
        if (!$uname || strlen($phash) !== 64) respond(false, ['error' => 'أكمل اسم المستخدم وكلمة المرور'], 400);
        foreach ($users as $u) {
            if (strtolower($u['username']) === strtolower($uname)) respond(false, ['error' => 'اسم المستخدم موجود بالفعل'], 400);
        }
        $users[] = [
            'id' => 'u_' . bin2hex(random_bytes(4)),
            'username' => $uname,
            'displayName' => $dname,
            'role' => $role,
            'passwordHash' => $phash,
            'active' => true,
            'createdAt' => date('Y-m-d')
        ];
        save_json($USERS_FILE, $users);
        respond(true);
    }

    if ($op === 'update_user') {
        $targetId = $body['userId'] ?? '';
        foreach ($users as &$u) {
            if ($u['id'] === $targetId) {
                if (!empty($body['displayName'])) $u['displayName'] = trim($body['displayName']);
                if (!empty($body['role'])) $u['role'] = $body['role'];
                if (isset($body['active'])) $u['active'] = (bool)$body['active'];
                if (!empty($body['newPasswordHash']) && strlen($body['newPasswordHash']) === 64) {
                    $u['passwordHash'] = $body['newPasswordHash'];
                }
            }
        }
        save_json($USERS_FILE, $users);
        respond(true);
    }

    if ($op === 'delete_user') {
        $targetId = $body['userId'] ?? '';
        if ($targetId === $sess['userId']) respond(false, ['error' => 'لا يمكنك حذف حسابك الحالي'], 400);
        $users = array_values(array_filter($users, fn($u) => $u['id'] !== $targetId));
        save_json($USERS_FILE, $users);
        respond(true);
    }

    respond(false, ['error' => 'Invalid user operation'], 400);
}

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = verify_token($SESSION_FILE);
    if (!$sess) respond(false, ['error' => 'Unauthorized'], 401);
    $decoded = json_decode(file_get_contents('php://input'), true);
    if (!is_array($decoded) || !isset($decoded['meta'])) {
        respond(false, ['error' => 'Invalid JSON payload'], 400);
    }

    // إزالة أي بيانات حساسة من ملف site-data.json العام لضمان الأمان
    unset($decoded['meta']['adminUser'], $decoded['meta']['adminPassHash']);

    if (file_exists($DATA_FILE)) {
        @copy($DATA_FILE, $BACKUP_DIR . '/site-data-' . date('Ymd-His') . '.json');
        $files = glob($BACKUP_DIR . '/site-data-*.json');
        if (is_array($files) && count($files) > 20) {
            sort($files);
            foreach (array_slice($files, 0, count($files) - 20) as $old) @unlink($old);
        }
    }
    if (save_json($DATA_FILE, $decoded) === false) {
        respond(false, ['error' => 'Failed to write site-data.json'], 500);
    }
    rebuild_seo_pages_and_sitemap($decoded, $SITEMAP_FILE);
    respond(true, ['savedAt' => date('c')]);
}

if ($action === 'upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sess = verify_token($SESSION_FILE);
    if (!$sess) respond(false, ['error' => 'Unauthorized'], 401);
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        respond(false, ['error' => 'No valid file uploaded'], 400);
    }
    $file = $_FILES['file'];
    if ($file['size'] > 8 * 1024 * 1024) respond(false, ['error' => 'Max file size is 8MB'], 400);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) respond(false, ['error' => 'Only JPG, PNG, and WEBP images allowed'], 400);

    $ext = $allowed[$mime];
    $subDir = 'wp-content/uploads/' . date('Y/m');
    $targetDir = __DIR__ . '/' . $subDir;
    if (!is_dir($targetDir)) @mkdir($targetDir, 0755, true);

    $safeBase = trim(preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($file['name'], PATHINFO_FILENAME)), '-') ?: 'tour-photo';
    $finalName = $safeBase . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $targetDir . '/' . $finalName)) {
        respond(false, ['error' => 'Failed to save uploaded image'], 500);
    }
    respond(true, ['path' => $subDir . '/' . $finalName]);
}

respond(false, ['error' => 'Unknown action'], 404);