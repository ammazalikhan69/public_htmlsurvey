<?php
$uri = $_SERVER['REQUEST_URI'];
$path = parse_url($uri, PHP_URL_PATH);
$path = '/' . ltrim(rawurldecode($path), '/');
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$pathLower = strtolower($path);

$blockedFiles = [
    '/auth.json', '/config.json', '/workers.json', '/sentiment.json',
    '/worker_details.json', '/importconfig.json', '/ip_logs.json',
    '/manager_credentials.txt', '/pulse_survey_tracking.json',
    '/seatable.txt', '/debug_seatable.php', '/seatable_test.php',
    '/seatable_auth.php', '/router.php', '/.htaccess'
];

foreach ($blockedFiles as $blocked) {
    if ($pathLower === $blocked) {
        http_response_code(404);
        exit("404 Not Found");
    }
}

if (strpos($pathLower, '/cache_') !== false) {
    http_response_code(404);
    exit("404 Not Found");
}

if ($ext === 'json' || $ext === 'txt') {
    http_response_code(404);
    exit("404 Not Found");
}

return false;
