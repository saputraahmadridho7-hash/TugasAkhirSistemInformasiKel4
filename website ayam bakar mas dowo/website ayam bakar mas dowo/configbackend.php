<?php

if (!defined('DB_HOST')) define('DB_HOST', getenv('DB_HOST') ?: 'sql302.infinityfree.com');
if (!defined('DB_NAME')) define('DB_NAME', getenv('DB_NAME') ?: 'if0_43736509_masdowo');
if (!defined('DB_USER')) define('DB_USER', getenv('DB_USER') ?: 'if0_43736509');
if (!defined('DB_PASS')) define('DB_PASS', getenv('DB_PASS') ?: 'nLjrci2T276o3kO');

define('TABLE_SECRET', '7227228bcd00f2a10e12a31303a26e0fc7932725a3a0b726c4a4d183734a5238');

define('DEMO_KASIR', false);
define('DEMO_PELANGGAN', true);

define('DEBUG', true);

date_default_timezone_set('Asia/Jakarta');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}
