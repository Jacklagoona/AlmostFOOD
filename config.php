<?php
declare(strict_types=1);
// Sesuaikan dengan MySQL di komputer/server Anda (XAMPP default: root tanpa password).
define('DB_HOST', getenv('AF_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('AF_DB_NAME') ?: 'almostfood');
define('DB_USER', getenv('AF_DB_USER') ?: 'root');
define('DB_PASS', getenv('AF_DB_PASS') !== false ? getenv('AF_DB_PASS') : '');
const APP_TIMEZONE = 'Asia/Jakarta';
const UPLOAD_DIR = __DIR__ . '/uploads';

date_default_timezone_set(APP_TIMEZONE);
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params(['httponly' => true, 'secure' => $secure, 'samesite' => 'Lax']);
    session_start();
}
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}
function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function request_data(): array {
    $data = json_decode(file_get_contents('php://input') ?: '[]', true);
    return is_array($data) ? $data : [];
}
function require_admin(): void {
    if (empty($_SESSION['admin_id'])) json_response(['ok' => false, 'message' => 'Silakan login sebagai admin.'], 401);
}
function require_buyer(): int {
    if (empty($_SESSION['user_id'])) json_response(['ok' => false, 'message' => 'Silakan masuk terlebih dahulu.'], 401);
    return (int)$_SESSION['user_id'];
}
function menu_row(array $m): array {
    $list = json_decode((string)($m['menu_list'] ?? '[]'), true);
    return [
        'id' => (string)$m['id'], 'name' => $m['name'], 'merchant' => $m['merchant'], 'category' => $m['category'],
        'image' => $m['image'] ?: 'images/menu-default.jpg', 'description' => $m['description'], 'promo' => $m['promo'],
        'menuItems' => is_array($list) ? array_values($list) : [],
        'price' => (int)$m['price'], 'original' => (int)$m['original_price'],
        'stock' => (int)$m['stock'], 'active' => (bool)$m['active'],
    ];
}
function banner_row(array $b): array {
    return ['id' => 'banner-' . $b['id'], 'eyebrow' => $b['eyebrow'], 'title' => $b['title'], 'description' => $b['description'],
        'image' => $b['image'], 'imagePosition' => $b['image_position'], 'imageZoom' => (int)$b['image_zoom']];
}
/** Simpan data-URL gambar (jpeg/png/webp) ke uploads/, kembalikan path relatif. Path lama yang sah dikembalikan apa adanya. */
function store_image(string $value, string $fallback): string {
    if ($value === '') return $fallback === 'images/menu-default.jpg' ? $fallback : '';
    if (preg_match('#^(images|uploads)/[A-Za-z0-9._-]+\.(jpe?g|png|webp)$#i', $value)) return $value;
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#', $value, $mm)) return $fallback;
    $bin = base64_decode($mm[2], true);
    if ($bin === false || strlen($bin) > 6 * 1024 * 1024) return $fallback;
    $info = @getimagesizefromstring($bin);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) return $fallback;
    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);
    $name = 'img_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (file_put_contents(UPLOAD_DIR . '/' . $name, $bin) === false) return $fallback;
    return 'uploads/' . $name;
}
