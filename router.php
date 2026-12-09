<?php
declare(strict_types=1);

// Router for the PHP development server. Apache uses .htaccess.
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (str_starts_with($path, '/data/')) {
    http_response_code(403);
    exit('Forbidden');
}
if ($path === '/index.php' || str_starts_with($path, '/assets/') || str_starts_with($path, '/uploads/')) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__.'/index.php';
