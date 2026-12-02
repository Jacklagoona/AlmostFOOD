<?php
declare(strict_types=1);
// Membuat/mengganti akun admin. Jalankan lewat CLI: php create_admin.php EMAIL PASSWORD
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not found'); }
require __DIR__ . '/config.php';
$email = strtolower(trim($argv[1] ?? '')); $password = $argv[2] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    fwrite(STDERR, "Penggunaan: php create_admin.php EMAIL PASSWORD\nPassword minimal 8 karakter.\n"); exit(1);
}
try {
    db()->prepare('INSERT INTO admins(email,password_hash) VALUES(?,?) ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash)')
        ->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
    echo "Admin siap: {$email}\n";
} catch (PDOException $e) {
    fwrite(STDERR, "Gagal. Pastikan database sudah diimpor dan config.php benar.\n"); exit(1);
}
