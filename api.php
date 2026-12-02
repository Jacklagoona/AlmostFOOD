<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

$action = (string)($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Perlindungan CSRF sederhana: POST wajib JSON (form lintas-situs tidak bisa mengirim Content-Type ini tanpa preflight).
if ($method === 'POST' && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    json_response(['ok' => false, 'message' => 'Content-Type harus application/json.'], 415);
}

const ORDER_STATUSES = ['Menunggu konfirmasi', 'Diproses', 'Siap diambil', 'Selesai', 'Dibatalkan'];
const PAYMENT_STATUSES = ['Belum diverifikasi', 'Menunggu verifikasi admin', 'Belum diperlukan', 'Konfirmasi otomatis (simulasi)', 'Terverifikasi', 'Pembayaran ditolak'];
const PAYMENT_METHODS = [
    'QRIS (simulasi)' => 'Konfirmasi otomatis (simulasi)',
    'Transfer bank (simulasi)' => 'Menunggu verifikasi admin',
    'Bayar di tempat' => 'Belum diperlukan',
];

function order_json(array $o, array $items): array {
    return [
        'id' => $o['order_code'], 'createdAt' => date(DATE_ATOM, strtotime((string)$o['created_at'])),
        'customer' => $o['customer_name'], 'customerEmail' => $o['customer_email'], 'phone' => $o['phone'],
        'address' => $o['address'], 'payment' => $o['payment_method'], 'note' => $o['note'],
        'subtotal' => (int)$o['subtotal'], 'total' => (int)$o['total'],
        'status' => $o['status'], 'paymentStatus' => $o['payment_status'],
        'items' => array_map(fn($i) => ['id' => (string)$i['menu_id'], 'name' => $i['name'], 'price' => (int)$i['price'], 'qty' => (int)$i['qty']], $items),
    ];
}
function load_orders(PDO $pdo, string $where = '', array $params = []): array {
    $s = $pdo->prepare("SELECT * FROM orders $where ORDER BY created_at DESC, id DESC");
    $s->execute($params);
    $orders = $s->fetchAll();
    $q = $pdo->prepare('SELECT menu_id, menu_name AS name, unit_price AS price, quantity AS qty FROM order_items WHERE order_id=? ORDER BY id');
    $out = [];
    foreach ($orders as $o) { $q->execute([$o['id']]); $out[] = order_json($o, $q->fetchAll()); }
    return $out;
}
function str_field(array $d, string $k, int $max): string {
    return mb_substr(trim((string)($d[$k] ?? '')), 0, $max);
}

try {
    $pdo = db();

    // ---------- PUBLIK ----------
    if ($method === 'GET' && $action === 'menu') {
        $isAdmin = !empty($_SESSION['admin_id']);
        $rows = $pdo->query('SELECT * FROM menu_items ' . ($isAdmin ? '' : 'WHERE active=1 ') . 'ORDER BY id')->fetchAll();
        json_response(['ok' => true, 'items' => array_map('menu_row', $rows)]);
    }
    if ($method === 'GET' && $action === 'banners') {
        $rows = $pdo->query('SELECT * FROM banners ORDER BY sort_order, id')->fetchAll();
        json_response(['ok' => true, 'banners' => array_map('banner_row', $rows)]);
    }

    // ---------- PEMBELI: akun ----------
    if ($method === 'GET' && $action === 'session') {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $s = $pdo->prepare('SELECT name,email FROM users WHERE id=?'); $s->execute([$_SESSION['user_id']]);
            $user = $s->fetch() ?: null;
            if (!$user) unset($_SESSION['user_id']);
        }
        json_response(['ok' => true, 'user' => $user, 'admin' => !empty($_SESSION['admin_id']) ? ($_SESSION['admin_email'] ?? true) : null]);
    }
    if ($method === 'POST' && $action === 'register') {
        $d = request_data(); $name = str_field($d, 'name', 80); $email = strtolower(str_field($d, 'email', 120)); $pass = (string)($d['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6 || strlen($pass) > 200)
            json_response(['ok' => false, 'message' => 'Isi nama, email valid, dan kata sandi minimal 6 karakter.'], 422);
        $s = $pdo->prepare('SELECT 1 FROM users WHERE email=?'); $s->execute([$email]);
        if ($s->fetch()) json_response(['ok' => false, 'message' => 'Email ini sudah terdaftar. Silakan masuk.'], 409);
        $pdo->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)')->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        session_regenerate_id(true); $_SESSION['user_id'] = (int)$pdo->lastInsertId();
        json_response(['ok' => true, 'user' => ['name' => $name, 'email' => $email]], 201);
    }
    if ($method === 'POST' && $action === 'login') {
        $d = request_data(); $email = strtolower(str_field($d, 'email', 120)); $pass = (string)($d['password'] ?? '');
        $s = $pdo->prepare('SELECT id,name,email,password_hash FROM users WHERE email=?'); $s->execute([$email]); $u = $s->fetch();
        if (!$u || !password_verify($pass, $u['password_hash'])) json_response(['ok' => false, 'message' => 'Email atau kata sandi tidak sesuai.'], 401);
        session_regenerate_id(true); $_SESSION['user_id'] = (int)$u['id'];
        json_response(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email']]]);
    }
    if ($method === 'POST' && $action === 'logout') {
        unset($_SESSION['user_id']); json_response(['ok' => true]);
    }

    // ---------- PEMBELI: pesanan ----------
    if ($method === 'POST' && $action === 'order') {
        $uid = require_buyer();
        $d = request_data();
        $name = str_field($d, 'customer', 80); $phone = str_field($d, 'phone', 30); $address = str_field($d, 'address', 1500);
        $payment = (string)($d['payment'] ?? ''); $note = str_field($d, 'note', 500); $items = $d['items'] ?? [];
        if ($name === '' || $phone === '' || $address === '' || !isset(PAYMENT_METHODS[$payment]) || !is_array($items) || count($items) < 1 || count($items) > 30)
            json_response(['ok' => false, 'message' => 'Data pesanan belum lengkap atau tidak valid.'], 422);
        $quantities = [];
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0); $qty = (int)($item['qty'] ?? 0);
            if ($id < 1 || $qty < 1 || $qty > 99) json_response(['ok' => false, 'message' => 'Item atau jumlah pesanan tidak valid.'], 422);
            $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
        }
        $s = $pdo->prepare('SELECT email FROM users WHERE id=?'); $s->execute([$uid]); $email = (string)($s->fetchColumn() ?: '');

        $pdo->beginTransaction();
        $ids = array_keys($quantities); sort($ids);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $s = $pdo->prepare("SELECT * FROM menu_items WHERE id IN ($ph) ORDER BY id FOR UPDATE"); $s->execute($ids);
        $map = []; foreach ($s->fetchAll() as $m) $map[(int)$m['id']] = $m;
        if (count($map) !== count($ids)) { $pdo->rollBack(); json_response(['ok' => false, 'message' => 'Ada menu yang sudah tidak tersedia. Muat ulang halaman.'], 409); }
        $subtotal = 0; $lines = [];
        foreach ($quantities as $id => $qty) {
            $m = $map[$id];
            if (!(int)$m['active'] || (int)$m['stock'] < $qty) { $pdo->rollBack(); json_response(['ok' => false, 'message' => 'Stok ' . $m['name'] . ' tidak mencukupi. Muat ulang menu.'], 409); }
            $line = (int)$m['price'] * $qty; $subtotal += $line;
            $lines[] = ['id' => $id, 'name' => $m['name'], 'price' => (int)$m['price'], 'qty' => $qty, 'line' => $line];
        }
        $code = 'AF-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare('INSERT INTO orders(order_code,user_id,customer_name,customer_email,phone,address,payment_method,note,subtotal,total,payment_status) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$code, $uid, $name, $email, $phone, $address, $payment, $note, $subtotal, $subtotal, PAYMENT_METHODS[$payment]]);
        $orderId = (int)$pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO order_items(order_id,menu_id,menu_name,unit_price,quantity,line_total) VALUES(?,?,?,?,?,?)');
        $dec = $pdo->prepare('UPDATE menu_items SET stock=stock-? WHERE id=? AND stock>=?');
        foreach ($lines as $l) {
            $ins->execute([$orderId, $l['id'], $l['name'], $l['price'], $l['qty'], $l['line']]);
            $dec->execute([$l['qty'], $l['id'], $l['qty']]);
            if ($dec->rowCount() !== 1) { $pdo->rollBack(); json_response(['ok' => false, 'message' => 'Stok berubah saat checkout. Silakan coba lagi.'], 409); }
        }
        $pdo->commit();
        json_response(['ok' => true, 'order' => load_orders($pdo, 'WHERE id=?', [$orderId])[0]], 201);
    }
    if ($method === 'GET' && $action === 'my-orders') {
        $uid = require_buyer();
        json_response(['ok' => true, 'orders' => load_orders($pdo, 'WHERE user_id=?', [$uid])]);
    }

    // ---------- ADMIN ----------
    if ($method === 'POST' && $action === 'admin-login') {
        $d = request_data(); $email = strtolower(str_field($d, 'email', 120)); $pass = (string)($d['password'] ?? '');
        $s = $pdo->prepare('SELECT id,email,password_hash FROM admins WHERE email=?'); $s->execute([$email]); $a = $s->fetch();
        if (!$a || !password_verify($pass, $a['password_hash'])) { usleep(400000); json_response(['ok' => false, 'message' => 'Email atau kata sandi tidak sesuai.'], 401); }
        session_regenerate_id(true); $_SESSION['admin_id'] = (int)$a['id']; $_SESSION['admin_email'] = $a['email'];
        json_response(['ok' => true, 'email' => $a['email']]);
    }
    if ($method === 'POST' && $action === 'admin-logout') {
        unset($_SESSION['admin_id'], $_SESSION['admin_email']); json_response(['ok' => true]);
    }
    if ($method === 'GET' && $action === 'admin-orders') {
        require_admin();
        json_response(['ok' => true, 'orders' => load_orders($pdo)]);
    }
    if ($method === 'POST' && $action === 'save-menu') {
        require_admin(); $d = request_data();
        $id = (int)($d['id'] ?? 0); $name = str_field($d, 'name', 100); $category = str_field($d, 'category', 50);
        $merchant = str_field($d, 'merchant', 100); $desc = str_field($d, 'description', 255); $promo = str_field($d, 'promo', 120);
        $price = (int)($d['price'] ?? -1); $original = (int)($d['original'] ?? -1); $stock = (int)($d['stock'] ?? -1); $active = !empty($d['active']) ? 1 : 0;
        $list = array_values(array_filter(array_map(fn($v) => mb_substr(trim((string)$v), 0, 80), is_array($d['menuItems'] ?? null) ? $d['menuItems'] : []), fn($v) => $v !== ''));
        if ($name === '' || $category === '' || $price < 0 || $original < $price || $stock < 0 || $price > 100000000 || $original > 100000000 || $stock > 1000000)
            json_response(['ok' => false, 'message' => 'Periksa nama, kategori, harga promo (≤ harga normal), dan stok.'], 422);
        $image = store_image((string)($d['image'] ?? ''), 'images/menu-default.jpg');
        $json = json_encode($list, JSON_UNESCAPED_UNICODE);
        if ($id > 0) {
            $pdo->prepare('UPDATE menu_items SET name=?,merchant=?,category=?,image=?,description=?,promo=?,menu_list=?,price=?,original_price=?,stock=?,active=? WHERE id=?')
                ->execute([$name, $merchant, $category, $image, $desc, $promo, $json, $price, $original, $stock, $active, $id]);
        } else {
            $pdo->prepare('INSERT INTO menu_items(name,merchant,category,image,description,promo,menu_list,price,original_price,stock,active) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$name, $merchant, $category, $image, $desc, $promo, $json, $price, $original, $stock, $active]);
            $id = (int)$pdo->lastInsertId();
        }
        $s = $pdo->prepare('SELECT * FROM menu_items WHERE id=?'); $s->execute([$id]); $m = $s->fetch();
        if (!$m) json_response(['ok' => false, 'message' => 'Menu tidak ditemukan.'], 404);
        json_response(['ok' => true, 'item' => menu_row($m)]);
    }
    if ($method === 'POST' && $action === 'save-banners') {
        require_admin(); $d = request_data(); $banners = $d['banners'] ?? [];
        if (!is_array($banners) || count($banners) < 1 || count($banners) > 12) json_response(['ok' => false, 'message' => 'Minimal 1 dan maksimal 12 banner.'], 422);
        $rows = [];
        foreach (array_values($banners) as $i => $b) {
            $title = str_field((array)$b, 'title', 100);
            if ($title === '') json_response(['ok' => false, 'message' => 'Judul banner wajib diisi.'], 422);
            $pos = (string)($b['imagePosition'] ?? 'center');
            if (!preg_match('/^(left|center|right)( (top|center|bottom))?$|^(top|center|bottom)$/', $pos)) $pos = 'center';
            $rows[] = [str_field((array)$b, 'eyebrow', 60), $title, str_field((array)$b, 'description', 180),
                store_image((string)($b['image'] ?? ''), ''), $pos, max(100, min(150, (int)($b['imageZoom'] ?? 100))), $i + 1];
        }
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM banners');
        $ins = $pdo->prepare('INSERT INTO banners(eyebrow,title,description,image,image_position,image_zoom,sort_order) VALUES(?,?,?,?,?,?,?)');
        foreach ($rows as $r) $ins->execute($r);
        $pdo->commit();
        $out = $pdo->query('SELECT * FROM banners ORDER BY sort_order, id')->fetchAll();
        json_response(['ok' => true, 'banners' => array_map('banner_row', $out)]);
    }
    if ($method === 'POST' && $action === 'update-order') {
        require_admin(); $d = request_data();
        $code = trim((string)($d['id'] ?? '')); $status = (string)($d['status'] ?? ''); $ps = (string)($d['paymentStatus'] ?? '');
        if (!in_array($status, ORDER_STATUSES, true) || !in_array($ps, PAYMENT_STATUSES, true)) json_response(['ok' => false, 'message' => 'Status tidak valid.'], 422);
        $pdo->beginTransaction();
        $s = $pdo->prepare('SELECT id,status FROM orders WHERE order_code=? FOR UPDATE'); $s->execute([$code]); $o = $s->fetch();
        if (!$o) { $pdo->rollBack(); json_response(['ok' => false, 'message' => 'Pesanan tidak ditemukan.'], 404); }
        if ($o['status'] === 'Dibatalkan' && $status !== 'Dibatalkan') { $pdo->rollBack(); json_response(['ok' => false, 'message' => 'Pesanan yang dibatalkan tidak bisa diaktifkan lagi. Minta pelanggan membuat pesanan baru.'], 409); }
        if ($status === 'Dibatalkan' && $o['status'] !== 'Dibatalkan') {   // kembalikan stok
            $its = $pdo->prepare('SELECT menu_id,quantity FROM order_items WHERE order_id=?'); $its->execute([$o['id']]);
            $back = $pdo->prepare('UPDATE menu_items SET stock=stock+? WHERE id=?');
            foreach ($its->fetchAll() as $it) if ($it['menu_id'] !== null) $back->execute([(int)$it['quantity'], (int)$it['menu_id']]);
        }
        $pdo->prepare('UPDATE orders SET status=?,payment_status=? WHERE id=?')->execute([$status, $ps, $o['id']]);
        $pdo->commit();
        json_response(['ok' => true]);
    }

    json_response(['ok' => false, 'message' => 'Endpoint tidak dikenal.'], 404);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log((string)$e);
    json_response(['ok' => false, 'message' => 'Terjadi kesalahan server. Periksa konfigurasi database (config.php) dan log PHP.'], 500);
}
