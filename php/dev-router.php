<?php
// Bara för att testa lokalt:  php -S localhost:8000 dev-router.php
// (På webbhotellet sköter .htaccess samma sak.)
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(app|data|innehall|scripts)(/|$)#', $p)) { http_response_code(403); exit('Forbidden'); }
if ($p !== '/' && is_file(__DIR__ . $p) && !str_ends_with($p, '.php')) return false;
require __DIR__ . '/index.php';
