<?php
function tableToken(int $n): string {
    $secret = defined('TABLE_SECRET') ? TABLE_SECRET : hash('sha256', (string)@file_get_contents(__DIR__ . '/configbackend.php'));
    return substr(hash_hmac('sha256', 'meja:' . $n, $secret), 0, 10);
}
