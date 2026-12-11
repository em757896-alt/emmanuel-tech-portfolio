<?php
declare(strict_types=1);
$spa = __DIR__ . '/index.html';
if (is_file($spa)) {
    header('Content-Type: text/html; charset=UTF-8');
    readfile($spa);
    exit;
}
require __DIR__ . '/legacy-app.php';
