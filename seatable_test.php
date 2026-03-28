<?php
function logImportError($message, $context = []) {
    $logFile = 'import_errors.log';
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] $message " . json_encode($context) . "\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND);
}

header('Content-Type: application/json');
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    logImportError('No data provided to test script');
    echo json_encode(['success' => false, 'message' => 'No data provided']);
    exit;
}

$apiToken = $data['apiToken'] ?? '';
$serverUrl = rtrim($data['serverUrl'] ?? '', '/');
$tableName = $data['tableName'] ?? '';
$columnName = $data['columnName'] ?? '';

logImportError('Testing connection', ['url' => $serverUrl, 'table' => $tableName, 'column' => $columnName]);

// 1. Get Access Token
$ch = curl_init("$serverUrl/api/v2.1/dtable/app-access-token/");
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Token $apiToken"]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$respRaw = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($httpCode !== 200) {
    logImportError('Auth failed', ['httpCode' => $httpCode, 'error' => $curlError, 'response' => $respRaw]);
    echo json_encode(['success' => false, 'message' => "Auth failed (HTTP $httpCode)"]);
    exit;
}

$resp = json_decode($respRaw, true);
$accessToken = $resp['access_token'] ?? '';
$dtableUuid = $resp['dtable_uuid'] ?? '';

if (!$accessToken) {
    logImportError('Access token missing in response', ['response' => $respRaw]);
    echo json_encode(['success' => false, 'message' => 'Invalid response from SeaTable auth']);
    exit;
}

// 2. Fetch columns to map IDs to Names
$columnsUrl = "$serverUrl/api/v2.1/dtables/$dtableUuid/columns/?table_name=" . urlencode($tableName);
$ch = curl_init($columnsUrl);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Token $accessToken", "Accept: application/json"]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$colsRespRaw = curl_exec($ch);
$colsResp = json_decode($colsRespRaw, true);
curl_close($ch);

logImportError("Columns raw response", ['response' => substr($colsRespRaw, 0, 500)]);

$columnMap = [];
if (isset($colsResp['columns'])) {
    foreach ($colsResp['columns'] as $col) {
        $columnMap[$col['key']] = $col['name'];
    }
} else {
    // Try metadata endpoint if columns endpoint fails or returns no columns
    $metadataUrl = "$serverUrl/api-gateway/api/v2/dtables/$dtableUuid/metadata/";
    $ch = curl_init($metadataUrl);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer $accessToken", "Accept: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $metaRespRaw = curl_exec($ch);
    $metaResp = json_decode($metaRespRaw, true);
    curl_close($ch);
    
    if (isset($metaResp['tables'])) {
        foreach ($metaResp['tables'] as $table) {
            if ($table['name'] === $tableName || $table['_id'] === $tableName) {
                foreach ($table['columns'] as $col) {
                    $columnMap[$col['key']] = $col['name'];
                }
                break;
            }
        }
    }
}
logImportError("Column Map built", ['map' => $columnMap]);

// 3. Fetch all rows using the Base API (Universal Gateway)
// This works for both old and new SeaTable versions (5.3+)

// SeaTable 5.3+ API Gateway rows endpoint: /api/v2.1/dtables/{dtable_uuid}/rows/
// Note: Some self-hosted setups require specific URL structures
$endpoints = [
    "$serverUrl/api-gateway/api/v2/dtables/$dtableUuid/rows/?table_name=" . urlencode($tableName) . "&convert_keys=true",
    "$serverUrl/api/v2.1/dtables/$dtableUuid/rows/?table_name=" . urlencode($tableName) . "&convert_keys=true",
    "$serverUrl/api-gateway/api/v2/dtables/$dtableUuid/rows/?table_name=" . urlencode($tableName),
    "$serverUrl/api/v2.1/dtables/$dtableUuid/rows/?table_name=" . urlencode($tableName),
    "$serverUrl/dtable-server/api/v1/dtables/$dtableUuid/rows/?table_name=" . urlencode($tableName)
];

$success = false;
$rowsRespRaw = '';
$httpCode = 0;

foreach ($endpoints as $url) {
    $ch = curl_init($url);
    $authHeader = (strpos($url, '/api-gateway/') !== false) ? "Authorization: Bearer $accessToken" : "Authorization: Token $accessToken";
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        $authHeader,
        "Accept: application/json"
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $rowsRespRaw = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200) {
        $success = true;
        break;
    }
    logImportError("Endpoint failed: $url", ['httpCode' => $httpCode, 'response' => substr($rowsRespRaw, 0, 200)]);
}

if ($success) {
    $rowsResp = json_decode($rowsRespRaw, true);
    $count = isset($rowsResp['rows']) ? count($rowsResp['rows']) : 0;
    
    $foundColumn = false;
    $actualColumnName = $columnName;
    
    // Check against real names from column map first
    if (!empty($columnMap)) {
        foreach ($columnMap as $key => $name) {
            if (strcasecmp($name, $columnName) === 0) {
                $foundColumn = true;
                $actualColumnName = $name;
                break;
            }
        }
    }

    // Fallback to row keys if map is empty
    if (!$foundColumn && $count > 0) {
        foreach (array_keys($rowsResp['rows'][0]) as $key) {
            $nameToCheck = $columnMap[$key] ?? $key;
            if (strcasecmp($nameToCheck, $columnName) === 0) {
                $foundColumn = true;
                $actualColumnName = $nameToCheck;
                break;
            }
        }
    } else if (!$foundColumn && $count === 0) {
        $foundColumn = true; // Table exists but empty
    }

    if ($foundColumn) {
        $sampleData = [];
        if ($count > 0) {
            foreach ($rowsResp['rows'] as $row) {
                // Find the value using the key mapped from the column name
                $targetKey = null;
                if (!empty($columnMap)) {
                    foreach ($columnMap as $key => $name) {
                        if (strcasecmp($name, $columnName) === 0) {
                            $targetKey = $key;
                            break;
                        }
                    }
                }
                
                // If we found a key or use the name itself
                $val = $row[$targetKey] ?? $row[$columnName] ?? null;
                if ($val !== null && $val !== '') {
                    // Handle linked record arrays if necessary
                    if (is_array($val)) {
                        $val = implode(', ', $val);
                    }
                    $sampleData[] = $val;
                }
            }
        }
        // Return unique values sorted
        $finalRows = array_values(array_unique($sampleData));
        sort($finalRows);
        echo json_encode(['success' => true, 'message' => "Connected! Found $count rows in '$tableName'.", 'rows' => $finalRows]);
    } else {
        $availableColumns = !empty($columnMap) ? implode(', ', $columnMap) : ( $count > 0 ? implode(', ', array_keys($rowsResp['rows'][0])) : 'No rows found to inspect columns' );
        logImportError("Column mismatch", ['expected' => $columnName, 'available' => $availableColumns]);
        echo json_encode(['success' => false, 'message' => "Column '$columnName' not found in table '$tableName'. Available columns: $availableColumns"]);
    }
} else {
    echo json_encode(['success' => false, 'message' => "Connection failed (HTTP $httpCode). Please check Table Name and verify if the API Gateway is enabled on your server."]);
}

