<?php
session_start();
$auth_config = require 'seatable_auth.php';
if (!($auth_config['is_authorized'] ?? false)) {
    header("HTTP/1.1 404 Not Found");
    exit("404 Not Found");
}

$config = json_decode(file_get_contents('config.json'), true);

$type = $_POST['form_type'] ?? 'worker';
$form = $config['forms'][$type] ?? null;

// IP Rate Limiting Logic
$ip = $_SERVER['REMOTE_ADDR'];
$ipLogs = file_exists('ip_logs.json') ? json_decode(file_get_contents('ip_logs.json'), true) : [];
if (!is_array($ipLogs)) $ipLogs = [];
$cooldownHours = $form['cooldown_hours'] ?? 0;

if ($cooldownHours > 0 && isset($ipLogs[$type][$ip])) {
    $lastSubmit = $ipLogs[$type][$ip];
    $diff = (time() - $lastSubmit) / 3600;
    if ($diff < $cooldownHours) {
        $waitTime = ceil($cooldownHours - $diff);
        die("Please wait $waitTime hour(s) before submitting again.");
    }
}

$submissionData = [];

// Map question labels to IDs for easier lookup
$questionMap = [];
if ($form) {
    foreach ($form['questions'] as $q) {
        $questionMap[$q['id']] = $q;
    }
}

// Process POST data to find submitted fields
foreach ($_POST as $key => $value) {
    if (strpos($key, 'field_') === 0) {
        $id = substr($key, 6);
        if (strpos($id, '[]') !== false) {
            $id = str_replace('[]', '', $id);
        }
        
        if (isset($questionMap[$id])) {
            $q = $questionMap[$id];
            $columnName = $q['seatable_column'] ?? $q['label'];
            
            if (is_array($value)) {
                $joined = implode(', ', array_filter($value, fn($v) => trim($v) !== ''));
                if ($joined !== '' || !isset($submissionData[$columnName])) {
                    $submissionData[$columnName] = $joined;
                }
            } else {
                $trimmed = trim($value);
                if ($trimmed !== '' || !isset($submissionData[$columnName])) {
                    $submissionData[$columnName] = $value;
                }
            }
        }
    }
}

// Process FILES data
foreach ($_FILES as $key => $file) {
    if (strpos($key, 'field_') === 0 && !empty($file['name'])) {
        $id = substr($key, 6);
        if (isset($questionMap[$id])) {
            $label = $questionMap[$id]['label'];
            $submissionData[$label] = $file['name'] . " (Uploaded)";
        }
    }
}

if (isset($_FILES['popup_image']) && !empty($_FILES['popup_image']['name'])) {
    $submissionData['Popup Image'] = $_FILES['popup_image']['name'] . " (Uploaded)";
}

// --- CAPTURE MANAGER CHARACTER CODE FOR LINKING ---
$managerCharCode = '';
if ($type === 'worker_details') {
    if (!empty($_SESSION['worker_details_manager_code'])) {
        $rawManagerCode = $_SESSION['worker_details_manager_code'];
        if (strpos($rawManagerCode, ' - ') !== false) {
            $managerCharCode = trim(explode(' - ', $rawManagerCode, 2)[0]);
        } else {
            $managerCharCode = trim($rawManagerCode);
        }
    }
    unset($_SESSION['worker_details_manager_code']);
}

// --- PULSE SURVEY VISITOR TRACKING ---
if ($type === 'sentiment') {
    $trackingFile = 'pulse_survey_tracking.json';
    $trackingData = file_exists($trackingFile) ? json_decode(file_get_contents($trackingFile), true) : [];
    if (!is_array($trackingData)) $trackingData = [];

    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $forwardedFor = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    $realIp = $forwardedFor ? explode(',', $forwardedFor)[0] : $ip;
    $realIp = trim($realIp);

    $country = 'Fetching...';
    $city = '';
    $region = '';
    $isp = '';
    $geoData = [];
    $geoUrl = "http://ip-api.com/json/" . urlencode($realIp) . "?fields=status,message,country,regionName,city,zip,lat,lon,timezone,isp,org,as,query";
    $ch_geo = curl_init($geoUrl);
    curl_setopt($ch_geo, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch_geo, CURLOPT_TIMEOUT, 5);
    $geoResp = curl_exec($ch_geo);
    curl_close($ch_geo);
    if ($geoResp) {
        $geoData = json_decode($geoResp, true);
        if (($geoData['status'] ?? '') === 'success') {
            $country = $geoData['country'] ?? 'Unknown';
            $city = $geoData['city'] ?? '';
            $region = $geoData['regionName'] ?? '';
            $isp = $geoData['isp'] ?? '';
        } else {
            $country = 'Unknown (private/local IP)';
        }
    }

    date_default_timezone_set('Asia/Karachi');
    $pakTimestamp = date('Y-m-d h:i:s A');

    $visitorRecord = [
        'id' => uniqid('ps_'),
        'timestamp_pkt' => $pakTimestamp,
        'ip_address' => $realIp,
        'forwarded_ip' => $forwardedFor ?: 'N/A',
        'country' => $country,
        'city' => $city,
        'region' => $region,
        'isp' => $isp,
        'latitude' => $geoData['lat'] ?? '',
        'longitude' => $geoData['lon'] ?? '',
        'zip_code' => $geoData['zip'] ?? '',
        'timezone_geo' => $geoData['timezone'] ?? '',
        'browser' => $_POST['_track_browser'] ?? 'Unknown',
        'os' => $_POST['_track_os'] ?? 'Unknown',
        'device_type' => $_POST['_track_device'] ?? 'Unknown',
        'screen_resolution' => $_POST['_track_screen'] ?? 'Unknown',
        'language' => $_POST['_track_language'] ?? 'Unknown',
        'timezone_browser' => $_POST['_track_timezone'] ?? 'Unknown',
        'referrer' => $_POST['_track_referrer'] ?? 'Direct',
        'connection_type' => $_POST['_track_connection'] ?? 'Unknown',
        'platform' => $_POST['_track_platform'] ?? 'Unknown',
        'user_agent' => $userAgent,
        'request_method' => $_SERVER['REQUEST_METHOD'] ?? 'Unknown',
        'accept_language' => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'Unknown',
        'host' => $_SERVER['HTTP_HOST'] ?? 'Unknown',
        'submission_data' => $submissionData
    ];

    $trackingData[] = $visitorRecord;
    file_put_contents($trackingFile, json_encode($trackingData, JSON_PRETTY_PRINT));
    date_default_timezone_set('UTC');
}

// --- FIXED SEATABLE LOGIC ---
$seatableConfigPath = 'workers.json'; // Default
if ($type === 'sentiment') {
    $seatableConfigPath = 'sentiment.json';
} elseif ($type === 'worker_details') {
    $seatableConfigPath = 'worker_details.json';
}

if (file_exists($seatableConfigPath)) {
    $seatable = json_decode(file_get_contents($seatableConfigPath), true);
    
    if (!empty($seatable['api_token'])) {
        // 1. Get Access Token & Workspace ID
        $auth_url = rtrim($seatable['server_url'], '/') . '/api/v2.1/dtable/app-access-token/';
        $ch = curl_init($auth_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Token ' . $seatable['api_token'], 'Accept: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $res_json = curl_exec($ch);
        $res = json_decode($res_json, true);
        curl_close($ch);
        
        if (isset($res['access_token'])) {
            $accessToken = $res['access_token'];
            $dtable_uuid = $res['dtable_uuid'];
            $serverBase = rtrim($seatable['server_url'], '/');
            
            $rowUrl = "$serverBase/api-gateway/api/v2/dtables/$dtable_uuid/rows/";
            
            $submit_res = '';
            $http_code = 0;
            
            $cleanData = array_filter($submissionData, function($v, $k) {
                return trim($k) !== '' && is_scalar($v) && trim((string)$v) !== '';
            }, ARRAY_FILTER_USE_BOTH);
            
            $payload = json_encode([
                'table_name' => $seatable['table_name'],
                'rows' => [$cleanData]
            ]);
            
            $ch_row = curl_init($rowUrl);
            curl_setopt($ch_row, CURLOPT_HTTPHEADER, [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
                'Accept: application/json'
            ]);
            curl_setopt($ch_row, CURLOPT_POST, true);
            curl_setopt($ch_row, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch_row, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch_row, CURLOPT_TIMEOUT, 15);
            
            $submit_res = curl_exec($ch_row);
            $http_code = curl_getinfo($ch_row, CURLINFO_HTTP_CODE);
            curl_close($ch_row);
            
            // --- LINK MANAGER CHARACTER CODE (for worker_details) ---
            if (($http_code == 200 || $http_code == 201) && $type === 'worker_details' && $managerCharCode !== '') {
                $insertResponse = json_decode($submit_res, true);
                $newRowId = '';
                if (!empty($insertResponse['first_row']['_id'])) {
                    $newRowId = $insertResponse['first_row']['_id'];
                } elseif (!empty($insertResponse['row_ids'][0])) {
                    $newRowId = $insertResponse['row_ids'][0];
                } elseif (!empty($insertResponse['_id'])) {
                    $newRowId = $insertResponse['_id'];
                }
                
                
                
                if ($newRowId) {
                    $linkColumnName = 'Manager Chracter Code';
                    $managerTableName = 'Manager Detail Table-Grid view';
                    
                    $metaUrl = "$serverBase/api-gateway/api/v2/dtables/$dtable_uuid/metadata/";
                    $ch_meta = curl_init($metaUrl);
                    curl_setopt($ch_meta, CURLOPT_HTTPHEADER, [
                        'Authorization: Bearer ' . $accessToken,
                        'Accept: application/json'
                    ]);
                    curl_setopt($ch_meta, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch_meta, CURLOPT_TIMEOUT, 10);
                    $metaResp = json_decode(curl_exec($ch_meta), true);
                    curl_close($ch_meta);
                    
                    $linkId = '';
                    $workerTableId = '';
                    $managerTableId = '';
                    
                    if (!empty($metaResp['metadata']['tables'])) {
                        foreach ($metaResp['metadata']['tables'] as $tbl) {
                            if ($tbl['name'] === $seatable['table_name']) {
                                $workerTableId = $tbl['_id'];
                                foreach ($tbl['columns'] as $col) {
                                    if ($col['name'] === $linkColumnName && $col['type'] === 'link') {
                                        $linkId = $col['data']['link_id'] ?? '';
                                        $managerTableId = $col['data']['other_table_id'] ?? '';
                                        break;
                                    }
                                }
                            }
                            if (empty($managerTableId) && $tbl['name'] === $managerTableName) {
                                $managerTableId = $tbl['_id'];
                            }
                        }
                    }
                    
                    if ($linkId && $workerTableId && $managerTableId) {
                        $mgrTableName = '';
                        foreach ($metaResp['metadata']['tables'] as $tbl) {
                            if ($tbl['_id'] === $managerTableId) {
                                $mgrTableName = $tbl['name'];
                                break;
                            }
                        }
                        if (!$mgrTableName) $mgrTableName = $managerTableName;
                        
                        $mgrRowsUrl = "$serverBase/api-gateway/api/v2/dtables/$dtable_uuid/rows/?table_name=" . urlencode($mgrTableName) . "&convert_keys=true";
                        $ch_mgr = curl_init($mgrRowsUrl);
                        curl_setopt($ch_mgr, CURLOPT_HTTPHEADER, [
                            'Authorization: Bearer ' . $accessToken,
                            'Accept: application/json'
                        ]);
                        curl_setopt($ch_mgr, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch_mgr, CURLOPT_TIMEOUT, 10);
                        $mgrResp = json_decode(curl_exec($ch_mgr), true);
                        curl_close($ch_mgr);
                        
                        $managerRowId = '';
                        if (!empty($mgrResp['rows'])) {
                            foreach ($mgrResp['rows'] as $mgrRow) {
                                $rowCode = '';
                                foreach ($mgrRow as $k => $v) {
                                    if (strcasecmp($k, $linkColumnName) === 0 || strcasecmp($k, 'Manager Chracter Code') === 0) {
                                        $rawVal = trim((string)$v);
                                        if (strpos($rawVal, ' - ') !== false) {
                                            $rowCode = trim(explode(' - ', $rawVal, 2)[0]);
                                        } else {
                                            $rowCode = $rawVal;
                                        }
                                        break;
                                    }
                                }
                                if ($rowCode === $managerCharCode) {
                                    $managerRowId = $mgrRow['_id'];
                                    break;
                                }
                            }
                        }
                        
                        if ($managerRowId) {
                            $linkUrl = "$serverBase/api-gateway/api/v2/dtables/$dtable_uuid/links/";
                            $linkPayload = json_encode([
                                'link_id' => $linkId,
                                'table_id' => $workerTableId,
                                'other_table_id' => $managerTableId,
                                'other_rows_ids_map' => [
                                    $newRowId => [$managerRowId]
                                ]
                            ]);
                            
                            $ch_link = curl_init($linkUrl);
                            curl_setopt($ch_link, CURLOPT_HTTPHEADER, [
                                'Authorization: Bearer ' . $accessToken,
                                'Content-Type: application/json',
                                'Accept: application/json'
                            ]);
                            curl_setopt($ch_link, CURLOPT_CUSTOMREQUEST, 'PUT');
                            curl_setopt($ch_link, CURLOPT_POSTFIELDS, $linkPayload);
                            curl_setopt($ch_link, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch_link, CURLOPT_TIMEOUT, 10);
                            curl_exec($ch_link);
                            curl_close($ch_link);
                        }
                    }
                }
            }
        }
    }
}

$submitSuccess = isset($http_code) && ($http_code == 200 || $http_code == 201);

if ($submitSuccess && $cooldownHours > 0) {
    if (!isset($ipLogs[$type])) $ipLogs[$type] = [];
    $ipLogs[$type][$ip] = time();
    file_put_contents('ip_logs.json', json_encode($ipLogs, JSON_PRETTY_PRINT));
}

if ($type === 'worker_details') {
    unset($_SESSION['worker_details_authorized']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submission Success</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        .success-card {
            animation: slideUp 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .check-icon {
            animation: scaleIn 0.5s 0.3s both cubic-bezier(0.175, 0.885, 0.32, 1.275);
            width: 80px;
            height: 80px;
            background: #dcfce7;
            color: #22c55e;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes scaleIn {
            from { opacity: 0; transform: scale(0.5); }
            to { opacity: 1; transform: scale(1); }
        }
        .data-row {
            border-left: 3px solid var(--brand-soft);
            padding-left: 1rem;
            margin-bottom: 0.75rem;
            animation: fadeIn 0.5s both;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateX(-10px); }
            to { opacity: 1; transform: translateX(0); }
        }
    </style>
</head>
<body class="bg-light">
    <div class="container d-flex align-items-center justify-content-center min-vh-100 py-5">
        <div class="card success-card shadow-xl border-0 rounded-2xl overflow-hidden bg-white w-100" style="max-width: 600px;">
            <div class="card-body p-4 p-md-5 text-center">
                <div class="check-icon mb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17L4 12"/></svg>
                </div>
                
                <h1 class="portal-title mb-2">Submission Received</h1>
                <p class="text-muted lead mb-5">Thank you for your valuable feedback. Your data has been securely processed.</p>
                
                <div class="text-start bg-slate-50 p-4 rounded-xl border mb-5">
                    <h5 class="text-primary mb-4 d-flex align-items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>
                        Review Your Entry
                    </h5>
                    <?php if (empty($submissionData)): ?>
                        <p class="text-muted small italic">No data submitted.</p>
                    <?php else: ?>
                        <?php $delay = 0.4; ?>
                        <?php foreach ($submissionData as $label => $value): ?>
                            <?php if (trim($label) === '' || trim($value) === '') continue; ?>
                            <div class="data-row" style="animation-delay: <?php echo $delay; ?>s">
                                <small class="text-muted d-block text-uppercase fw-bold" style="font-size: 0.65rem; letter-spacing: 0.05em;"><?php echo htmlspecialchars($label); ?></small>
                                <div class="text-dark fw-medium"><?php echo htmlspecialchars($value); ?></div>
                            </div>
                            <?php $delay += 0.1; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>