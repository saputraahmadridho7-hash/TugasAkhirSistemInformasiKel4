<?php
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();
require __DIR__ . '/hash.helper.php';
$u = $_SESSION['user'] ?? null;
if (!$u || ($u['role'] ?? '') !== 'kasir') {
    http_response_code(403);
    echo '<p style="font-family:sans-serif;padding:24px">Halaman ini khusus kasir. Masuk sebagai kasir di halaman utama, lalu buka lagi dari menu Laporan.</p>';
    exit;
}
$n = max(1, min(60, (int)($_GET['n'] ?? 12)));
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
?><!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><title>QR Code Meja - Ayam Bakar Mas Dowo</title>
<style>
  body{font-family:sans-serif;margin:24px;color:#111}
  .bar{margin-bottom:16px}.bar a,.bar button{font:inherit;padding:6px 12px;margin-right:6px}
  .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
  .card{border:2px dashed #999;border-radius:12px;padding:12px;text-align:center;break-inside:avoid}
  .card img{width:180px;height:180px}.card h2{margin:6px 0 2px}.card p{margin:0;font-size:12px;color:#555}
  @media print{.bar{display:none}body{margin:8px}}
</style></head><body>
<div class="bar">
  <button onclick="window.print()">Cetak</button>
  Jumlah meja: <?php foreach ([8, 12, 20, 30] as $k): ?><a href="?n=<?= $k ?>"><?= $k ?></a><?php endforeach; ?>
  <small>(butuh internet untuk memuat gambar QR)</small>
</div>
<div class="grid">
<?php for ($i = 1; $i <= $n; $i++):
    $url = $base . '?meja=' . $i . '&t=' . tableToken($i);
    $img = 'https://api.qrserver.com/v1/create-qr-code/?size=360x360&data=' . urlencode($url); ?>
  <div class="card"><h2>Meja <?= str_pad((string)$i, 2, '0', STR_PAD_LEFT) ?></h2>
    <img src="<?= htmlspecialchars($img, ENT_QUOTES) ?>" alt="QR Meja <?= $i ?>">
    <p>Scan untuk memesan<br>Ayam Bakar Mas Dowo</p></div>
<?php endfor; ?>
</div></body></html>
