<?php
header('Content-Type: text/plain; charset=utf-8');
if (($_GET['k'] ?? '') !== '84a14f2c7cda') { http_response_code(403); exit("Tambahkan ?k=84a14f2c7cda di akhir alamat.\n"); }
error_reporting(E_ALL); ini_set('display_errors', '1');
echo "PHP " . PHP_VERSION . "\n\n== File di server ==\n";
foreach (['configbackend.php', 'hash.helper.php', 'api.php', 'fileindex.php'] as $f) echo (is_file(__DIR__ . "/$f") ? 'ADA    ' : 'HILANG ') . $f . "\n";
$api = @file_get_contents(__DIR__ . '/api.php');
echo "api.php versi terbaru (ada Detail error): " . (($api !== false && strpos($api, 'Detail:') !== false) ? 'YA' : 'BELUM - unggah ulang api.php') . "\n";
echo "api.php sudah ada cek DEMO_PELANGGAN: " . (($api !== false && strpos($api, 'DEMO_PELANGGAN') !== false) ? 'YA' : 'BELUM') . "\n";

echo "\n== configbackend.php ==\n";
require __DIR__ . '/configbackend.php';
echo 'DB_HOST=' . DB_HOST . ' DB_NAME=' . DB_NAME . ' DB_USER=' . DB_USER . "\n";
echo 'DB_PASS: ' . (DB_PASS === 'ISI_PASSWORD_DATABASE' ? 'MASIH PLACEHOLDER - isi password database di configbackend.php' : (DB_PASS === '' ? 'KOSONG' : 'terisi (' . strlen(DB_PASS) . ' karakter)')) . "\n";
echo 'DEBUG=' . (DEBUG ? 'true' : 'false') . ' DEMO_PELANGGAN=' . (DEMO_PELANGGAN ? 'true' : 'false') . "\n";

echo "\n== Koneksi database ==\n";
try {
    $pdo = db();
    echo "Koneksi BERHASIL\n";
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    echo 'Tabel: ' . ($tables ? implode(', ', $tables) : '(kosong - impor database.sql)') . "\n";
    foreach (['users', 'menu', 'orders', 'voucher_usage', 'login_attempts'] as $t)
        if (!in_array($t, $tables, true)) echo "KURANG tabel: $t\n";
    if (in_array('users', $tables, true)) {
        echo 'Jumlah akun: ' . $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() . "\n";
        $r = $pdo->query("SELECT password_hash FROM users WHERE id='u-budi'")->fetchColumn();
        echo 'Akun u-budi: ' . ($r ? 'ada, cek password budi123: ' . (password_verify('budi123', $r) ? 'COCOK' : 'TIDAK COCOK') : 'TIDAK ADA') . "\n";
    }
    if (in_array('menu', $tables, true)) echo 'Jumlah menu: ' . $pdo->query('SELECT COUNT(*) FROM menu')->fetchColumn() . "\n";
    if (in_array('orders', $tables, true)) {
        $cols = $pdo->query('SHOW COLUMNS FROM orders')->fetchAll(PDO::FETCH_COLUMN);
        foreach (['points_given', 'voucher_code', 'ip'] as $c) if (!in_array($c, $cols, true)) echo "KURANG kolom orders.$c (jalankan migrasi_v2.sql atau impor ulang database.sql)\n";
    }
} catch (Throwable $e) {
    echo 'GAGAL: ' . $e->getMessage() . "\n";
}
echo "\nSelesai. Hapus cek.php dari hosting sekarang.\n";
