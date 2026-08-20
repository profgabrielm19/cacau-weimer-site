<?php

declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));
define('PUBLIC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'public_html');

$modules = require ROOT_PATH . '/app/config/modules.php';

function load_env_file(): void
{
    $file = ROOT_PATH . '/.env';
    if (!is_file($file)) {
        return;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
}

function env_value(string $key, string $default = ''): string
{
    $value = $_ENV[$key] ?? getenv($key);
    return $value === false || $value === null || $value === '' ? $default : (string) $value;
}

load_env_file();

ini_set('display_errors', env_value('APP_DEBUG', 'false') === 'true' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT_PATH . '/storage/logs/php.log');
error_reporting(E_ALL);

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);

$sessionPath = ROOT_PATH . '/storage/sessions';
if (!is_dir($sessionPath)) {
    mkdir($sessionPath, 0755, true);
}
session_save_path($sessionPath);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['last_activity'])) {
    $_SESSION['last_activity'] = time();
} elseif (time() - (int) $_SESSION['last_activity'] > 3600) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['last_activity'] = time();

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $base = rtrim(env_value('APP_URL', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

function current_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptDir !== '/' && $scriptDir !== '.' && str_starts_with($path, $scriptDir)) {
        $path = substr($path, strlen($scriptDir)) ?: '/';
    }
    return '/' . trim($path, '/');
}

function redirect_to(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function db(): ?PDO
{
    static $pdo = null;
    static $failed = false;

    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if ($failed) {
        return null;
    }

    $name = env_value('DB_NAME');
    $user = env_value('DB_USER');
    if ($name === '' || $user === '') {
        $failed = true;
        return null;
    }

    try {
        $dsn = 'mysql:host=' . env_value('DB_HOST', 'localhost') . ';dbname=' . $name . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $user, env_value('DB_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $failed = true;
        return null;
    }
}

function fetch_all(string $sql, array $params = []): array
{
    $pdo = db();
    if (!$pdo) {
        return [];
    }
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log($e->getMessage());
        return [];
    }
}

function fetch_one(string $sql, array $params = []): ?array
{
    $rows = fetch_all($sql, $params);
    return $rows[0] ?? null;
}

function execute_query(string $sql, array $params = []): bool
{
    $pdo = db();
    if (!$pdo) {
        return false;
    }
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        return false;
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $posted = $_POST['csrf_token'] ?? '';
    if (!is_string($posted) || !hash_equals(csrf_token(), $posted)) {
        http_response_code(403);
        exit('CSRF invalido.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function setting(string $key, string $default = ''): string
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        foreach (fetch_all('SELECT setting_key, setting_value FROM settings') as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
    }
    $envFallback = [
        'artist_name' => 'CACAU WEIMER',
        'whatsapp_number' => env_value('WHATSAPP_NUMBER'),
        'instagram_url' => env_value('INSTAGRAM_URL'),
        'contact_text' => 'Para conversas, projetos e informacoes sobre obras, entre em contato.',
    ];
    return (string) ($settings[$key] ?? $envFallback[$key] ?? $default);
}

function save_setting(string $key, string $value): void
{
    execute_query(
        'INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
        ['k' => $key, 'v' => $value]
    );
}

function page_content(string $slug, string $fallbackTitle, string $fallbackBody): array
{
    $page = fetch_one('SELECT * FROM pages WHERE slug = :slug', ['slug' => $slug]);
    if ($page) {
        return $page;
    }
    return ['slug' => $slug, 'title' => $fallbackTitle, 'body' => $fallbackBody, 'image' => null];
}

function public_items(string $table, int $limit = 200): array
{
    $limit = max(1, min($limit, 200));
    return fetch_all("SELECT * FROM {$table} WHERE published = 1 ORDER BY sort_order ASC, created_at DESC LIMIT {$limit}");
}

function gallery_items(string $table, string $fk, int $id): array
{
    return fetch_all("SELECT * FROM {$table} WHERE {$fk} = :id ORDER BY sort_order ASC, id ASC", ['id' => $id]);
}

function image_url(?string $path): string
{
    if (!$path) {
        return '';
    }
    return '/' . ltrim($path, '/');
}

function fallback_alt(array $item): string
{
    $title = $item['title'] ?? $item['name'] ?? 'Imagem';
    $year = $item['year'] ?? $item['date'] ?? '';
    return trim($title . ' ' . $year);
}

function nl2p(?string $text): string
{
    $paragraphs = preg_split("/\R{2,}/", trim((string) $text));
    $html = '';
    foreach ($paragraphs as $paragraph) {
        if ($paragraph !== '') {
            $html .= '<p>' . nl2br(h($paragraph)) . '</p>';
        }
    }
    return $html;
}

function is_admin(): bool
{
    return !empty($_SESSION['admin_id']);
}

function require_admin(): void
{
    if (!is_admin()) {
        redirect_to('/admin/login');
    }
}

function admin_exists(): bool
{
    return (bool) fetch_one('SELECT id FROM admins LIMIT 1');
}

function login_blocked(): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $row = fetch_one(
        'SELECT COUNT(*) AS attempts FROM login_attempts WHERE ip_address = :ip AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
        ['ip' => $ip]
    );
    return (int) ($row['attempts'] ?? 0) >= 5;
}

function record_login_failure(): void
{
    execute_query('INSERT INTO login_attempts (ip_address, attempted_at) VALUES (:ip, NOW())', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    ]);
}

function clear_login_failures(): void
{
    execute_query('DELETE FROM login_attempts WHERE ip_address = :ip', [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    ]);
}

function valid_external_url(string $url): bool
{
    if ($url === '') {
        return true;
    }
    return (bool) filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url);
}

function valid_instagram_url(string $url): bool
{
    if (!valid_external_url($url)) {
        return false;
    }
    $host = parse_url($url, PHP_URL_HOST) ?: '';
    return in_array(strtolower(preg_replace('/^www\./', '', $host)), ['instagram.com'], true);
}

function upload_image(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        flash('error', 'Nao foi possivel enviar esta imagem.');
        return null;
    }

    $maxBytes = max(1, (int) env_value('UPLOAD_MAX_MB', '20')) * 1024 * 1024;
    if (($file['size'] ?? 0) > $maxBytes) {
        flash('error', 'A imagem ultrapassa o limite configurado.');
        return null;
    }

    $tmp = $file['tmp_name'] ?? '';
    $info = @getimagesize($tmp);
    if (!$info) {
        flash('error', 'Envie uma imagem valida.');
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        flash('error', 'Formato nao permitido. Use JPEG, PNG ou WebP.');
        return null;
    }

    $subdir = '/uploads/' . date('Y') . '/' . date('m');
    $targetDir = PUBLIC_PATH . $subdir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $base = bin2hex(random_bytes(16));
    $extension = $extensions[$mime];
    $relative = $subdir . '/' . $base . '.' . $extension;
    $target = PUBLIC_PATH . $relative;

    if (!move_uploaded_file($tmp, $target)) {
        flash('error', 'Nao foi possivel salvar a imagem.');
        return null;
    }

    if (extension_loaded('gd')) {
        optimize_image($target, $mime, 2200);
    } else {
        error_log('GD indisponivel: imagem preservada sem otimizacao automatica.');
    }

    return $relative;
}

function optimize_image(string $file, string $mime, int $maxSide): void
{
    [$width, $height] = getimagesize($file);
    if ($width <= $maxSide && $height <= $maxSide) {
        return;
    }

    $ratio = min($maxSide / $width, $maxSide / $height);
    $newWidth = max(1, (int) round($width * $ratio));
    $newHeight = max(1, (int) round($height * $ratio));

    $source = match ($mime) {
        'image/jpeg' => imagecreatefromjpeg($file),
        'image/png' => imagecreatefrompng($file),
        'image/webp' => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($file) : null,
        default => null,
    };
    if (!$source) {
        return;
    }

    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    imagealphablending($canvas, false);
    imagesavealpha($canvas, true);
    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    match ($mime) {
        'image/jpeg' => imagejpeg($canvas, $file, 88),
        'image/png' => imagepng($canvas, $file, 6),
        'image/webp' => function_exists('imagewebp') ? imagewebp($canvas, $file, 86) : null,
        default => null,
    };

    imagedestroy($source);
    imagedestroy($canvas);
}

function delete_public_file(?string $path): void
{
    if (!$path) {
        return;
    }
    $full = realpath(PUBLIC_PATH . '/' . ltrim($path, '/'));
    $uploads = realpath(PUBLIC_PATH . '/uploads');
    if ($full && $uploads && str_starts_with($full, $uploads) && is_file($full)) {
        unlink($full);
    }
}

function render_field(string $name, array $meta, array $item = []): string
{
    $value = (string) ($item[$name] ?? ($meta['type'] === 'checkbox' ? '1' : ''));
    $required = !empty($meta['required']) ? ' required' : '';
    $label = '<label for="' . h($name) . '">' . h($meta['label']) . '</label>';

    if ($meta['type'] === 'textarea') {
        return $label . '<textarea id="' . h($name) . '" name="' . h($name) . '"' . $required . '>' . h($value) . '</textarea>';
    }
    if ($meta['type'] === 'checkbox') {
        $checked = ((int) ($item[$name] ?? 1)) === 1 ? ' checked' : '';
        return '<label class="check"><input type="checkbox" name="' . h($name) . '" value="1"' . $checked . '> ' . h($meta['label']) . '</label>';
    }
    $type = in_array($meta['type'], ['number', 'url'], true) ? $meta['type'] : 'text';
    return $label . '<input id="' . h($name) . '" type="' . $type . '" name="' . h($name) . '" value="' . h($value) . '"' . $required . '>';
}
