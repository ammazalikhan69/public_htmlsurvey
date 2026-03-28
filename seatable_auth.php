<?php
// SeaTable Security Authentication Configuration
$seatable_config = [
    'seatable_api' => '2d5faa30bc6946a14f0d2ca14c2f35e4da21ea87',
    'server_link' => 'https://cloud.seatable.io'
];

function checkSeaTableAccess($config) {
    $api_token = $config['seatable_api'];
    $server = rtrim($config['server_link'], '/');
    
    $cache_file = __DIR__ . '/cache_auth_' . md5($api_token) . '.json';
    $cache_duration = 30;
    
    if (file_exists($cache_file)) {
        $cache = json_decode(file_get_contents($cache_file), true);
        if ($cache && isset($cache['timestamp']) && (time() - $cache['timestamp']) < $cache_duration) {
            return $cache['base_name'] === 'Payed';
        }
    }
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $server . '/api/v2.1/dtable/app-access-token/');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Token ' . $api_token,
        'Accept: application/json'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200 || !$response) {
        return false;
    }
    
    $data = json_decode($response, true);
    $base_name = $data['dtable_name'] ?? '';
    
    file_put_contents($cache_file, json_encode([
        'base_name' => $base_name,
        'timestamp' => time()
    ]));
    
    return $base_name === 'Payed';
}

$is_authorized = checkSeaTableAccess($seatable_config);

return [
    'seatable_api' => $seatable_config['seatable_api'],
    'server_link' => $seatable_config['server_link'],
    'is_authorized' => $is_authorized
];
?>
