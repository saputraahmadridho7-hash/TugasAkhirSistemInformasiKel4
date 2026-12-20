<?php
require __DIR__ . '/configbackend.php';
require __DIR__ . '/hash.helper.php';
if (!defined('DEMO_KASIR')) define('DEMO_KASIR', false);
if (!defined('DEMO_PELANGGAN')) define('DEMO_PELANGGAN', false);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
header('Content-Type: application/json; charset=utf-8');

const ADDONS = ['nasi-tambah' => ['Tambah Nasi', 6000], 'kol-goreng' => ['Tambah Kol Goreng', 8000],
                'tahu-tempe' => ['Tambah Tahu/Tempe (isi 4)', 6000], 'sambal-ekstra' => ['Ekstra Sambal Dadak', 3000]];
const VOUCHERS = ['DOWOHEMAT' => [10000, 50000], 'PEDASGILA' => [7000, 25000], 'POIN10RB' => [10000, 0]];
const OPTIONS = ['Dada', 'Paha Atas', 'Paha Bawah', 'Goreng', 'Rebus'];
const SPICES = ['Tanpa Sambal', 'Sedang', 'Pedas', 'Ekstra Pedas'];
const CATEGORIES = ['Ayam & Ikan', 'Pepes', 'Mie & Pelengkap'];

function out(array $d, int $code = 200): void { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $msg, int $code = 400): void { out(['ok' => false, 'error' => $msg], $code); }
function clean($s): string { return htmlspecialchars(strip_tags(trim((string)$s)), ENT_QUOTES, 'UTF-8'); }
function input(): array { $j = json_decode(file_get_contents('php://input'), true); return is_array($j) ? $j : []; }
function pubUser(array $u): array {
    return ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'], 'role' => $u['role'],
            'points' => (int)$u['points'], 'voucherPoin' => (int)($u['voucher_poin'] ?? 0)];
}
function me(): ?array { return $_SESSION['user'] ?? null; }
function needLogin(): array { $u = me(); if (!$u) fail('Silakan masuk terlebih dahulu', 401); return $u; }
function needKasir(): array {
    $u = needLogin();
    $q = db()->prepare('SELECT role FROM users WHERE id = ?'); $q->execute([$u['id']]);
    if ($q->fetchColumn() !== 'kasir') fail('Hanya admin yang boleh melakukan ini', 403);
    return $u;
}
function loginAs(array $u): array { session_regenerate_id(true); $_SESSION['user'] = pubUser($u); return $_SESSION['user']; }
function orderRow(array $r): array {
    return [
        'id' => $r['id'], 'customer' => $r['customer'], 'table' => $r['table_label'], 'payment' => $r['payment'],
        'items' => json_decode($r['items_json'], true) ?: [], 'total' => (int)$r['total'],
        'earnedPoints' => (int)$r['earned_points'], 'status' => $r['status'],
        'review' => $r['review_stars'] ? ['stars' => (int)$r['review_stars'], 'comment' => (string)$r['review_comment']] : null,
        'createdAt' => date('H:i', strtotime($r['created_at'])),
    ];
}
function setPoints(string $uid, int $delta): int {
    $st = db()->prepare('UPDATE users SET points = GREATEST(0, points + ?) WHERE id = ?');
    $st->execute([$delta, $uid]);
    $q = db()->prepare('SELECT points FROM users WHERE id = ?'); $q->execute([$uid]);
    $p = (int)$q->fetchColumn();
    $_SESSION['user']['points'] = $p;
    return $p;
}
function clientIp(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 45); }
function tooManyAttempts(): bool {
    try {
        $q = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > ?');
        $q->execute([clientIp(), date('Y-m-d H:i:s', time() - 600)]);
        return (int)$q->fetchColumn() >= 8;
    } catch (Throwable $e) { return false; }
}
function logFailedLogin(): void {
    try {
        db()->prepare('INSERT INTO login_attempts (ip, created_at) VALUES (?, ?)')->execute([clientIp(), date('Y-m-d H:i:s')]);
        db()->prepare('DELETE FROM login_attempts WHERE created_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
    } catch (Throwable $e) {}
}

try {
    $action = $_GET['action'] ?? '';
    $in = input();

    switch ($action) {
        case 'me':
            $u = me();
            if ($u && $u['role'] !== 'guest') {
                $q = db()->prepare('SELECT * FROM users WHERE id = ?'); $q->execute([$u['id']]);
                $row = $q->fetch();
                if (!$row) { unset($_SESSION['user']); $u = null; } else { $u = $_SESSION['user'] = pubUser($row); }
            }
            out(['ok' => true, 'user' => $u]);

        case 'login':
            if (tooManyAttempts()) fail('Terlalu banyak percobaan masuk. Coba lagi 10 menit lagi.', 429);
            $id = strtolower(trim($in['identifier'] ?? ''));
            $q = db()->prepare('SELECT * FROM users WHERE LOWER(email) = ? OR phone = ?'); $q->execute([$id, $id]);
            $row = $q->fetch();
            if (!$row || !password_verify((string)($in['password'] ?? ''), $row['password_hash'])) {
                logFailedLogin();
                fail('Email/No. HP atau kata sandi salah.', 401);
            }
            out(['ok' => true, 'user' => loginAs($row)]);

        case 'register':
            $name = clean($in['name'] ?? ''); $phone = clean($in['phone'] ?? '');
            $email = strtolower(trim($in['email'] ?? '')); $pass = (string)($in['password'] ?? '');
            if ($name === '' || $phone === '') fail('Nama dan nomor WhatsApp wajib diisi.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Format email tidak valid.');
            if (strlen($pass) < 6) fail('Kata sandi minimal 6 karakter.');
            $q = db()->prepare('SELECT 1 FROM users WHERE LOWER(email) = ?'); $q->execute([$email]);
            if ($q->fetchColumn()) fail('Email sudah terdaftar. Silakan masuk menggunakan tab Login.', 409);
            $row = ['id' => 'u-' . bin2hex(random_bytes(6)), 'name' => $name, 'email' => $email, 'phone' => $phone,
                    'role' => 'customer', 'points' => 150, 'voucher_poin' => 0];
            db()->prepare('INSERT INTO users (id,name,email,phone,password_hash,role,points) VALUES (?,?,?,?,?,?,?)')
                ->execute([$row['id'], $name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), 'customer', 150]);
            out(['ok' => true, 'user' => loginAs($row)]);

        case 'demo_login':
            $type = $in['type'] ?? '';
            if ($type === 'guest') {
                session_regenerate_id(true);
                $_SESSION['user'] = ['id' => 'guest', 'name' => 'Tamu Meja 04', 'email' => 'tamu@masdowo.id', 'phone' => '-', 'role' => 'guest', 'points' => 0, 'voucherPoin' => 0];
                out(['ok' => true, 'user' => $_SESSION['user']]);
            }
            if (!in_array($type, ['kasir', 'customer'], true)) fail('Tipe demo tidak dikenal.', 400);
            if ($type === 'kasir' && !DEMO_KASIR) fail('Demo kasir dinonaktifkan. Masuk dengan email dan kata sandi kasir.', 403);
            if ($type === 'customer' && !DEMO_PELANGGAN) fail('Demo pelanggan dinonaktifkan. Daftar atau masuk dengan akunmu.', 403);
            $q = db()->prepare('SELECT * FROM users WHERE id = ?');
            $q->execute([$type === 'kasir' ? 'u-kasir' : 'u-budi']);
            $row = $q->fetch();
            if (!$row) fail('Akun demo belum ada di database. Import database.sql terlebih dahulu.', 500);
            out(['ok' => true, 'user' => loginAs($row)]);

        case 'logout':
            $_SESSION = []; session_destroy();
            out(['ok' => true]);

        case 'menu':
            $rows = db()->query('SELECT id, name, category, price, in_stock, active, description, image_url FROM menu')->fetchAll();
            $stock = []; $items = [];
            foreach ($rows as $r) {
                $stock[$r['id']] = (bool)$r['in_stock'];
                $items[] = ['id' => $r['id'], 'name' => $r['name'], 'category' => $r['category'], 'price' => (int)$r['price'],
                            'in_stock' => (bool)$r['in_stock'], 'active' => (bool)$r['active'],
                            'description' => (string)$r['description'], 'image_url' => (string)$r['image_url']];
            }
            out(['ok' => true, 'stock' => $stock, 'items' => $items]);

        case 'toggle_stock':
            needKasir();
            $id = (string)($in['id'] ?? '');
            $st = db()->prepare('UPDATE menu SET in_stock = 1 - in_stock WHERE id = ?'); $st->execute([$id]);
            $q = db()->prepare('SELECT in_stock FROM menu WHERE id = ?'); $q->execute([$id]);
            $v = $q->fetchColumn();
            if ($v === false) fail('Menu tidak ditemukan.', 404);
            out(['ok' => true, 'inStock' => (bool)$v]);

        case 'menu_save':
            needKasir();
            $name = mb_substr(clean($in['name'] ?? ''), 0, 100);
            $cat = in_array($in['category'] ?? '', CATEGORIES, true) ? $in['category'] : null;
            $price = (int)($in['price'] ?? -1);
            if ($name === '' || !$cat || $price < 0 || $price > 1000000) fail('Nama, kategori, dan harga (0 - 1.000.000) wajib diisi dengan benar.');
            $desc = mb_substr(clean($in['description'] ?? ''), 0, 300);
            $img = trim((string)($in['image_url'] ?? ''));
            if ($img !== '' && !(preg_match('#^https?://#i', $img) && filter_var($img, FILTER_VALIDATE_URL) && strlen($img) <= 200))
                fail('Link foto harus diawali http:// atau https:// (maksimal 200 karakter).');
            $img = htmlspecialchars($img, ENT_QUOTES, 'UTF-8');
            $stock = !empty($in['in_stock']) ? 1 : 0;
            $id = (string)($in['id'] ?? '');
            if ($id !== '') {
                $st = db()->prepare('UPDATE menu SET name=?, category=?, price=?, in_stock=?, active=1, description=?, image_url=? WHERE id=?');
                $st->execute([$name, $cat, $price, $stock, $desc, $img, $id]);
                $q = db()->prepare('SELECT 1 FROM menu WHERE id = ?'); $q->execute([$id]);
                if (!$q->fetchColumn()) fail('Menu tidak ditemukan.', 404);
            } else {
                $id = 'm-' . bin2hex(random_bytes(4));
                db()->prepare('INSERT INTO menu (id,name,category,price,in_stock,active,description,image_url) VALUES (?,?,?,?,?,1,?,?)')
                    ->execute([$id, $name, $cat, $price, $stock, $desc, $img]);
            }
            out(['ok' => true, 'id' => $id]);

        case 'menu_delete':
            needKasir();
            $st = db()->prepare('UPDATE menu SET active = 0 WHERE id = ?'); $st->execute([(string)($in['id'] ?? '')]);
            out(['ok' => true]);

        case 'orders':
            $u = needLogin();
            if ($u['role'] === 'kasir') {
                $rows = db()->query('SELECT * FROM orders ORDER BY created_at DESC, id DESC LIMIT 200')->fetchAll();
            } elseif ($u['role'] === 'guest') {
                $ids = $_SESSION['guest_orders'] ?? [];
                if (!$ids) out(['ok' => true, 'orders' => []]);
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $q = db()->prepare("SELECT * FROM orders WHERE id IN ($ph) ORDER BY created_at DESC"); $q->execute($ids);
                $rows = $q->fetchAll();
            } else {
                $q = db()->prepare('SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC'); $q->execute([$u['id']]);
                $rows = $q->fetchAll();
            }
            out(['ok' => true, 'orders' => array_map('orderRow', $rows)]);

        case 'create_order':
            $u = needLogin();
            if ($u['role'] === 'kasir') fail('Akun admin tidak bisa memesan. Gunakan akun pelanggan.', 403);
            $since = date('Y-m-d H:i:s', time() - 600);
            $q = db()->prepare('SELECT COUNT(*) FROM orders WHERE ip = ? AND created_at > ?'); $q->execute([clientIp(), $since]);
            if ((int)$q->fetchColumn() >= 30) fail('Terlalu banyak pesanan dari jaringan ini. Coba lagi beberapa menit.', 429);
            if ($u['role'] !== 'guest') {
                $q = db()->prepare('SELECT COUNT(*) FROM orders WHERE user_id = ? AND created_at > ?'); $q->execute([$u['id'], $since]);
                if ((int)$q->fetchColumn() >= 6) fail('Terlalu banyak pesanan dalam waktu singkat. Coba lagi beberapa menit.', 429);
            }
            $tableLabel = mb_substr(clean($in['table'] ?? '-'), 0, 80);
            if ($u['role'] === 'guest') {
                $tn = (string)($in['tableNo'] ?? '');
                if (!preg_match('/^\d{1,3}$/', $tn) || !hash_equals(tableToken((int)$tn), (string)($in['tableToken'] ?? '')))
                    fail('Scan QR di meja kamu untuk memesan, atau masuk dengan akunmu.', 403);
                $tableLabel = 'Makan di Tempat (Meja ' . str_pad($tn, 2, '0', STR_PAD_LEFT) . ')';
            }
            $raw = $in['items'] ?? [];
            if (!is_array($raw) || !$raw) fail('Keranjang kosong.');
            if (count($raw) > 40) fail('Terlalu banyak item dalam satu pesanan.');
            $ids = array_values(array_unique(array_map(fn($i) => is_array($i) ? (string)($i['menuId'] ?? '') : '', $raw)));
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $q = db()->prepare("SELECT id, name, price, in_stock, active FROM menu WHERE id IN ($ph)"); $q->execute($ids);
            $menu = []; foreach ($q->fetchAll() as $r) $menu[$r['id']] = $r;
            $items = []; $subtotal = 0;
            foreach ($raw as $it) {
                if (!is_array($it)) fail('Data item tidak valid.');
                $m = $menu[(string)($it['menuId'] ?? '')] ?? null;
                if (!$m || !$m['active']) fail('Ada menu di keranjang yang sudah tidak tersedia.');
                if (!$m['in_stock']) fail($m['name'] . ' sedang habis.');
                $qty = (int)($it['qty'] ?? 0);
                if ($qty < 1 || $qty > 50) fail('Jumlah item tidak valid.');
                $adds = []; $addCost = 0;
                foreach ((array)($it['addons'] ?? []) as $a) {
                    $aid = (string)(is_array($a) ? ($a['id'] ?? '') : $a);
                    if (!isset(ADDONS[$aid])) continue;
                    $adds[] = ['id' => $aid, 'name' => ADDONS[$aid][0], 'price' => ADDONS[$aid][1]];
                    $addCost += ADDONS[$aid][1];
                }
                $cut = in_array($it['cut'] ?? null, OPTIONS, true) ? $it['cut'] : null;
                $spice = in_array($it['spice'] ?? null, SPICES, true) ? $it['spice'] : null;
                $unit = (int)$m['price'] + $addCost;
                $subtotal += $unit * $qty;
                $items[] = ['menuId' => $m['id'], 'name' => $m['name'], 'cut' => $cut, 'spice' => $spice, 'addons' => $adds,
                            'note' => mb_substr(clean($it['note'] ?? ''), 0, 120), 'unitPrice' => $unit, 'qty' => $qty];
            }
            $code = strtoupper(trim((string)($in['voucher'] ?? '')));
            $discount = 0; $usePoin = false;
            if ($code !== '') {
                if (!isset(VOUCHERS[$code])) fail('Kode voucher tidak valid.');
                [$disc, $min] = VOUCHERS[$code];
                if ($subtotal < $min) fail('Voucher ini butuh minimal belanja Rp' . number_format($min, 0, ',', '.') . '.');
                if ($code === 'POIN10RB') {
                    if ($u['role'] === 'guest') fail('Voucher tukar poin hanya untuk akun terdaftar.');
                    $usePoin = true;
                }
                if ($code !== 'POIN10RB') {
                    if ($u['role'] === 'guest') fail('Voucher ini khusus akun terdaftar. Daftar dulu, gratis!');
                    $c = db()->prepare('SELECT 1 FROM voucher_usage WHERE user_id = ? AND code = ? AND used_on = ?');
                    $c->execute([$u['id'], $code, date('Y-m-d')]);
                    if ($c->fetchColumn()) fail('Voucher ini sudah kamu pakai hari ini.');
                }
                $discount = min($subtotal, $disc);
            }
            $total = $subtotal - $discount;
            $earned = $u['role'] === 'guest' ? 0 : intdiv($total, 1000) * 5;
            $pay = in_array($in['payment'] ?? '', ['QRIS', 'Tunai', 'Transfer'], true) ? $in['payment'] : 'QRIS';
            do {
                $oid = 'MD-' . random_int(1000, 9999);
                $q = db()->prepare('SELECT 1 FROM orders WHERE id = ?'); $q->execute([$oid]);
            } while ($q->fetchColumn());
            $pdo = db(); $pdo->beginTransaction();
            if ($usePoin) {
                $st = $pdo->prepare('UPDATE users SET voucher_poin = voucher_poin - 1 WHERE id = ? AND voucher_poin > 0');
                $st->execute([$u['id']]);
                if ($st->rowCount() !== 1) { $pdo->rollBack(); fail('Kamu belum punya voucher tukar poin. Tukar 200 poin dulu.'); }
            }
            $pdo->prepare('INSERT INTO orders (id,user_id,customer,table_label,payment,items_json,total,earned_points,created_at,voucher_code,ip) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$oid, $u['role'] === 'guest' ? null : $u['id'], mb_substr(clean($in['customer'] ?? $u['name']) ?: $u['name'], 0, 100),
                           $tableLabel, $pay, json_encode($items, JSON_UNESCAPED_UNICODE), $total, $earned, date('Y-m-d H:i:s'), $code !== '' ? $code : null, clientIp()]);
            if ($code !== '' && $code !== 'POIN10RB')
                $pdo->prepare('INSERT INTO voucher_usage (user_id,code,used_on) VALUES (?,?,?)')->execute([$u['id'], $code, date('Y-m-d')]);
            if ($u['role'] === 'guest') $_SESSION['guest_orders'][] = $oid;
            $points = (int)($u['points'] ?? 0);
            $pdo->commit();
            out(['ok' => true, 'orderId' => $oid, 'points' => $points, 'total' => $total, 'discount' => $discount, 'earned' => $earned]);

        case 'update_status':
            needKasir();
            $flow = ['Menunggu Konfirmasi', 'Sedang Dibakar', 'Siap Disajikan', 'Selesai'];
            $new = (string)($in['status'] ?? ''); $oid = (string)($in['id'] ?? '');
            $q = db()->prepare('SELECT status, user_id, earned_points, voucher_code FROM orders WHERE id = ?'); $q->execute([$oid]);
            $o = $q->fetch();
            if (!$o) fail('Pesanan tidak ditemukan.', 404);
            $cur = array_search($o['status'], $flow, true); $to = array_search($new, $flow, true);
            $pdo = db(); $pdo->beginTransaction();
            if ($new === 'Dibatalkan') {
                if ($cur === false || $cur > 1) { $pdo->rollBack(); fail('Pesanan ini sudah tidak bisa dibatalkan.'); }
                $pdo->prepare("UPDATE orders SET status = 'Dibatalkan' WHERE id = ?")->execute([$oid]);
                if ($o['voucher_code'] === 'POIN10RB' && $o['user_id'])
                    $pdo->prepare('UPDATE users SET voucher_poin = voucher_poin + 1 WHERE id = ?')->execute([$o['user_id']]);
            } else {
                if ($to === false) { $pdo->rollBack(); fail('Status tidak valid.'); }
                if ($cur === false || $to <= $cur) { $pdo->rollBack(); fail('Status hanya boleh maju ke tahap berikutnya.'); }
                $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$new, $oid]);
                if ($new === 'Selesai' && $o['user_id']) {
                    $g = $pdo->prepare('UPDATE orders SET points_given = 1 WHERE id = ? AND points_given = 0'); $g->execute([$oid]);
                    if ($g->rowCount() === 1)
                        $pdo->prepare('UPDATE users SET points = points + ? WHERE id = ?')->execute([(int)$o['earned_points'], $o['user_id']]);
                }
            }
            $pdo->commit();
            out(['ok' => true]);

        case 'review':
            $u = needLogin();
            $stars = max(1, min(5, (int)($in['stars'] ?? 5)));
            $oid = (string)($in['id'] ?? '');
            $q = db()->prepare('SELECT user_id, review_stars, status FROM orders WHERE id = ?'); $q->execute([$oid]);
            $o = $q->fetch();
            if (!$o) fail('Pesanan tidak ditemukan.', 404);
            if ($o['status'] !== 'Selesai') fail('Ulasan baru bisa diberikan setelah pesanan selesai.');
            if ($u['role'] === 'guest') { if (!in_array($oid, $_SESSION['guest_orders'] ?? [], true)) fail('Bukan pesanan kamu.', 403); }
            elseif ($o['user_id'] !== $u['id']) fail('Bukan pesanan kamu.', 403);
            $first = !$o['review_stars'];
            db()->prepare('UPDATE orders SET review_stars = ?, review_comment = ? WHERE id = ?')
                ->execute([$stars, mb_substr(clean($in['comment'] ?? ''), 0, 300), $oid]);
            $points = ($first && $u['role'] !== 'guest') ? setPoints($u['id'], 25) : ($u['points'] ?? 0);
            out(['ok' => true, 'points' => $points, 'bonus' => $first && $u['role'] !== 'guest']);

        case 'redeem':
            $u = needLogin();
            if ($u['role'] === 'kasir') fail('Akun admin tidak memiliki poin.', 403);
            if ($u['role'] === 'guest') fail('Daftar akun untuk menukar poin.');
            $st = db()->prepare('UPDATE users SET points = points - 200, voucher_poin = voucher_poin + 1 WHERE id = ? AND points >= 200');
            $st->execute([$u['id']]);
            if ($st->rowCount() !== 1) fail('Minimal 200 Dowo Poin untuk ditukar.');
            $q = db()->prepare('SELECT points FROM users WHERE id = ?'); $q->execute([$u['id']]);
            $p = (int)$q->fetchColumn(); $_SESSION['user']['points'] = $p;
            out(['ok' => true, 'points' => $p]);

        case 'users':
            needKasir();
            $rows = db()->query('SELECT u.id,u.name,u.email,u.phone,u.role,u.points,u.created_at,(SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders FROM users u ORDER BY u.role DESC, u.created_at DESC LIMIT 300')->fetchAll();
            out(['ok' => true, 'me' => me()['id'], 'users' => array_map(fn($r) => ['id' => $r['id'], 'name' => $r['name'], 'email' => $r['email'],
                 'phone' => $r['phone'], 'role' => $r['role'], 'points' => (int)$r['points'], 'orders' => (int)$r['orders'],
                 'since' => date('d/m/Y', strtotime($r['created_at']))], $rows)]);

        case 'user_create':
            needKasir();
            $name = mb_substr(clean($in['name'] ?? ''), 0, 100); $phone = mb_substr(clean($in['phone'] ?? ''), 0, 25);
            $email = strtolower(trim($in['email'] ?? '')); $pass = (string)($in['password'] ?? '');
            $role = in_array($in['role'] ?? '', ['customer', 'kasir'], true) ? $in['role'] : 'customer';
            if ($name === '' || $phone === '') fail('Nama dan nomor HP wajib diisi.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Format email tidak valid.');
            if (strlen($pass) < 6) fail('Kata sandi minimal 6 karakter.');
            $q = db()->prepare('SELECT 1 FROM users WHERE LOWER(email) = ?'); $q->execute([$email]);
            if ($q->fetchColumn()) fail('Email sudah terdaftar.', 409);
            db()->prepare('INSERT INTO users (id,name,email,phone,password_hash,role,points) VALUES (?,?,?,?,?,?,?)')
                ->execute(['u-' . bin2hex(random_bytes(6)), $name, $email, $phone, password_hash($pass, PASSWORD_DEFAULT), $role, $role === 'kasir' ? 0 : 150]);
            out(['ok' => true]);

        case 'user_update':
            $admin = needKasir(); $id = (string)($in['id'] ?? '');
            $q = db()->prepare('SELECT role FROM users WHERE id = ?'); $q->execute([$id]);
            $cur = $q->fetchColumn();
            if ($cur === false) fail('Akun tidak ditemukan.', 404);
            if (isset($in['role'])) {
                if (!in_array($in['role'], ['customer', 'kasir'], true)) fail('Peran tidak valid.');
                if ($id === $admin['id'] && $in['role'] !== $cur) fail('Kamu tidak bisa mengubah peran akunmu sendiri.');
                db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$in['role'], $id]);
            }
            if (!empty($in['password'])) {
                if (strlen((string)$in['password']) < 6) fail('Kata sandi minimal 6 karakter.');
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash((string)$in['password'], PASSWORD_DEFAULT), $id]);
            }
            out(['ok' => true]);

        case 'user_delete':
            $admin = needKasir(); $id = (string)($in['id'] ?? '');
            if ($id === $admin['id']) fail('Kamu tidak bisa menghapus akunmu sendiri.');
            $st = db()->prepare('DELETE FROM users WHERE id = ?'); $st->execute([$id]);
            if ($st->rowCount() !== 1) fail('Akun tidak ditemukan.', 404);
            out(['ok' => true]);

        case 'report':
            needKasir();
            $q = db()->prepare('SELECT total, payment, items_json, created_at FROM orders WHERE created_at >= ?');
            $q->execute([date('Y-m-d 00:00:00', strtotime('-29 days'))]);
            $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
            $days = [];
            for ($i = 6; $i >= 0; $i--) { $t = strtotime("-$i days"); $days[date('Y-m-d', $t)] = ['label' => $hari[(int)date('w', $t)] . ' ' . date('d/m', $t), 'total' => 0, 'orders' => 0]; }
            $top = []; $pay = []; $todayKey = date('Y-m-d');
            foreach ($q->fetchAll() as $r) {
                $d = date('Y-m-d', strtotime($r['created_at']));
                if (isset($days[$d])) { $days[$d]['total'] += (int)$r['total']; $days[$d]['orders']++; }
                $pay[$r['payment']] = ($pay[$r['payment']] ?? 0) + (int)$r['total'];
                foreach (json_decode($r['items_json'], true) ?: [] as $it) {
                    $n = (string)($it['name'] ?? '?');
                    $top[$n] = ($top[$n] ?? 0) + (int)($it['qty'] ?? 0);
                }
            }
            arsort($top);
            $topList = []; foreach (array_slice($top, 0, 5, true) as $n => $c) $topList[] = ['name' => $n, 'qty' => $c];
            $today = $days[$todayKey];
            out(['ok' => true, 'today' => ['omzet' => $today['total'], 'orders' => $today['orders'],
                 'avg' => $today['orders'] ? intdiv($today['total'], $today['orders']) : 0],
                 'days' => array_values($days), 'top' => $topList, 'payments' => $pay]);

        default:
            fail('Aksi tidak dikenal.', 404);
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    fail('Kesalahan server / koneksi database. Periksa configbackend.php, import database.sql, dan jalankan migrasi.sql jika database lama.' . (defined('DEBUG') && DEBUG ? ' [Detail: ' . $e->getMessage() . ']' : ''), 500);
}
