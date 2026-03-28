<?php
// debug_seatable.php - Updated to use workers.json and sentiment.json
header('Content-Type: text/html; charset=utf-8');

function debug_seatable($config_file, $test_data, $label) {
    if (!file_exists($config_file)) {
        echo "<h2 style='color:red'>Config file not found: $config_file</h2>";
        return;
    }

    $config = json_decode(file_get_contents($config_file), true);
    $server_url = $config['server_url'] ?? "";
    $api_token  = $config['api_token'] ?? "";
    $table_name = $config['table_name'] ?? "";

    echo "<h2>Debugging SeaTable: $label</h2>";
    echo "<b>Config:</b> Server: $server_url | Table: $table_name<br>";

    // 1. AUTHENTICATION
    $ch = curl_init();
    // Using v2.1 auth endpoint which is standard for cloud.seatable.io
    curl_setopt($ch, CURLOPT_URL, "$server_url/api/v2.1/dtable/app-access-token/");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    // Explicitly using "Token" header for API-Token as per SeaTable best practices for token generation
    // We also include detailed error reporting
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Token $api_token", 
        "Accept: application/json"
    ]);

    $response = curl_exec($ch);
    $http_code_auth = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $authData = json_decode($response, true);
    curl_close($ch);

    if ($http_code_auth !== 200 || !isset($authData['access_token'])) {
        echo "<p style='color:orange'>Auth Attempt (HTTP $http_code_auth): " . htmlspecialchars($response) . "</p>";
        echo "<p style='color:red'>Authentication failed. This usually means the API Token is invalid or doesn't have permissions for this base.</p>";
        return;
    }

    echo "<p style='color:blue'>Auth Success! Token generated.</p>";
    $accessToken = $authData['access_token'];
    $dtable_uuid = $authData['dtable_uuid'];

    if (!isset($authData['access_token'])) {
        echo "<p style='color:red'>Auth Failed (HTTP $http_code_auth): " . htmlspecialchars($response) . "</p>";
        return;
    }

    $accessToken = $authData['access_token'];
    $dtable_uuid = $authData['dtable_uuid'];

    echo "<p style='color:green'>Auth Success!</p>";

    // 2. DATA SUBMISSION
    $rowUrl = "$server_url/api-gateway/api/v2/dtables/$dtable_uuid/rows/";

    $postData = [
        "table_name" => $table_name,
        "rows" => [$test_data]
    ];

    $ch2 = curl_init();
    curl_setopt($ch2, CURLOPT_URL, $rowUrl);
    curl_setopt($ch2, CURLOPT_POST, true);
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_POSTFIELDS, json_encode($postData));
    curl_setopt($ch2, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken",
        "Content-Type: application/json",
        "Accept: application/json"
    ]);

    $finalResponse = curl_exec($ch2);
    $http_code = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);

    if ($http_code == 200 || $http_code == 201) {
        echo "<h3 style='color:green'>SUCCESS! Row added to $table_name.</h3>";
    } else {
        echo "<h3 style='color:red'>FAILED (Error $http_code)</h3>";
        echo "<pre>Response: " . htmlspecialchars($finalResponse) . "</pre>";
    }
    echo "<hr>";
}

echo "<h1>SeaTable Multi-Config Debugger</h1>";

// Test Workers
debug_seatable('workers.json', [
    "Worker Chracter Code" => "DEBUG-01",
    "Worker Type" => "Debug Test"
], "Workers (Submission Task-Overview)");

// Test Sentiment
debug_seatable('sentiment.json', [
    "Name" => "Debug User",
    "Gender" => "Male"
], "Sentiment (Worker Sentiment table)");
?>