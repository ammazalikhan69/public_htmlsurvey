<?php
$auth_config = require 'seatable_auth.php';
if (!($auth_config['is_authorized'] ?? false)) {
    header("HTTP/1.1 404 Not Found");
    exit("404 Not Found");
}
session_start();
$config = json_decode(file_get_contents('config.json'), true);
$auth = json_decode(file_get_contents('auth.json'), true);
$message = '';

if (isset($_POST['login'])) {
    if ($_POST['password'] === $auth['admin_password']) {
        $_SESSION['admin_logged_in'] = true;
    } else { $message = 'Invalid password'; }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

$isLoggedIn = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'];

if (isset($_POST['regenerate_token']) && $isLoggedIn) {
    $formType = $_POST['form_type'];
    $config['forms'][$formType]['access_token'] = bin2hex(random_bytes(8));
    file_put_contents('config.json', json_encode($config, JSON_PRETTY_PRINT));
    $message = 'Link regenerated!';
}

if (isset($_POST['reset_ips']) && $isLoggedIn) {
    if (file_exists('ip_logs.json')) {
        file_put_contents('ip_logs.json', json_encode([]));
    }
    $message = 'IP restrictions reset!';
}

$activeTab = $_GET['tab'] ?? 'worker';

$importConfig = json_decode(file_get_contents('importconfig.json'), true);

if (isset($_POST['save_form']) && $isLoggedIn) {
    $formType = $_POST['form_type'];
    $config['forms'][$formType]['title'] = $_POST['title'];
    $config['forms'][$formType]['description'] = $_POST['description'];
    $config['forms'][$formType]['questions_per_page'] = $_POST['questions_per_page'] ?? '1';
    $config['forms'][$formType]['cooldown_hours'] = (int)($_POST['cooldown_hours'] ?? 0);
    
    if (isset($_POST['popup_label']) && trim($_POST['popup_label']) !== '') {
        $config['forms'][$formType]['popup_question'] = [
            'id' => $_POST['popup_id'] ?: ('q_' . bin2hex(random_bytes(4))),
            'label' => $_POST['popup_label'],
            'seatable_column' => $_POST['popup_seatable_column'] ?? '',
            'detail' => $_POST['popup_detail'] ?? '',
            'type' => $_POST['popup_type'],
            'options' => array_map('trim', explode(',', $_POST['popup_options'] ?? '')),
            'required' => false,
            'enabled' => isset($_POST['popup_enabled']),
            'allow_image' => isset($_POST['popup_allow_image'])
        ];
    } else {
        unset($config['forms'][$formType]['popup_question']);
    }
    
    $questions = [];
    if (isset($_POST['q_label'])) {
        foreach ($_POST['q_label'] as $index => $label) {
            $q = [
                'id' => $_POST['q_id'][$index] ?? ('q_' . bin2hex(random_bytes(4))),
                'label' => $label,
                'seatable_column' => $_POST['q_seatable_column'][$index] ?? '',
                'detail' => $_POST['q_detail'][$index] ?? '',
                'type' => $_POST['q_type'][$index],
                'required' => isset($_POST['q_required'][$index]),
                'multiple' => isset($_POST['q_multiple'][$index]),
                'seatable_import' => isset($_POST['q_seatable_import'][$index]),
            ];
            if ($q['type'] === 'dropdown' || $q['type'] === 'search_selection') {
                $q['options'] = array_map('trim', explode(',', $_POST['q_options'][$index]));
            }
            if (!empty($_POST['q_cond_field'][$index])) {
                $q['condition'] = [
                    'field' => $_POST['q_cond_field'][$index],
                    'value' => array_map('trim', explode(',', $_POST['q_cond_value'][$index]))
                ];
            }
            $questions[] = $q;
        }
    }
    $config['forms'][$formType]['questions'] = $questions;
    file_put_contents('config.json', json_encode($config, JSON_PRETTY_PRINT));
    $message = 'Settings saved!';
}

if (isset($_POST['save_import_config']) && $isLoggedIn) {
    $importConfig = [
        'seatable_api' => $_POST['seatable_api'],
        'seatable_table' => $_POST['seatable_table'],
        'seatable_field' => $_POST['seatable_field'],
        'seatable_url' => $_POST['seatable_url'],
    ];
    file_put_contents('importconfig.json', json_encode($importConfig, JSON_PRETTY_PRINT));
    $message = 'SeaTable configuration saved!';
}

$managerCredentialsFile = 'manager_credentials.txt';
$managerCredentials = [];
if (file_exists($managerCredentialsFile)) {
    $managerCredentials = json_decode(file_get_contents($managerCredentialsFile), true) ?: [];
}

if (isset($_POST['save_manager_credential']) && $isLoggedIn) {
    $managerCode = trim($_POST['new_manager_code'] ?? '');
    $managerPassword = $_POST['new_manager_password'] ?? '';
    if ($managerCode && $managerPassword) {
        $managerCredentials[$managerCode] = $managerPassword;
        file_put_contents($managerCredentialsFile, json_encode($managerCredentials, JSON_PRETTY_PRINT));
        $message = 'Manager credential added successfully!';
    }
}

if (isset($_POST['delete_manager_credential']) && $isLoggedIn) {
    $codeToDelete = $_POST['delete_code'] ?? '';
    if (isset($managerCredentials[$codeToDelete])) {
        unset($managerCredentials[$codeToDelete]);
        file_put_contents($managerCredentialsFile, json_encode($managerCredentials, JSON_PRETTY_PRINT));
        $message = 'Manager credential deleted!';
    }
}

$pulseTrackingFile = 'pulse_survey_tracking.json';
$pulseTrackingData = file_exists($pulseTrackingFile) ? json_decode(file_get_contents($pulseTrackingFile), true) : [];
if (!is_array($pulseTrackingData)) $pulseTrackingData = [];

if (isset($_POST['clear_pulse_tracking']) && $isLoggedIn) {
    file_put_contents($pulseTrackingFile, json_encode([], JSON_PRETTY_PRINT));
    $pulseTrackingData = [];
    $message = 'All pulse survey tracking data cleared!';
}

if (isset($_POST['delete_tracking_entry']) && $isLoggedIn) {
    $deleteId = $_POST['delete_tracking_id'] ?? '';
    if ($deleteId) {
        $pulseTrackingData = array_values(array_filter($pulseTrackingData, function($entry) use ($deleteId) {
            return ($entry['id'] ?? '') !== $deleteId;
        }));
        file_put_contents($pulseTrackingFile, json_encode($pulseTrackingData, JSON_PRETTY_PRINT));
        $message = 'Tracking entry deleted!';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    <style>
        .q-card { cursor: move; transition: all 0.2s ease; border: 1px solid rgba(0,0,0,0.05) !important; }
        .q-card:hover { border-color: var(--bs-primary) !important; }
        .q-card .card-body { padding: 1rem !important; }
        .q-header { display: flex; align-items: center; justify-content: space-between; cursor: pointer; }
        .q-details { display: none; margin-top: 1rem; padding-top: 1rem; border-top: 1px solid #eee; }
        .q-details.show { display: block; }
        .sortable-ghost { opacity: 0.4; background: #e9ecef; }
        .drag-handle { color: #ccc; margin-right: 10px; cursor: grab; }
    </style>
</head>
<body class="bg-light">
<div class="app-container py-5">
    <?php if (!$isLoggedIn): ?>
        <div class="card shadow mx-auto border-0 w-100" style="max-width: 400px; margin-top: 100px;">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <h3 class="portal-title">Admin Access</h3>
                    <p class="text-muted small">Enter credentials to manage system</p>
                </div>
                <form method="POST">
                    <div class="mb-3">
                        <input type="password" name="password" class="form-control h-12" placeholder="Password" required>
                    </div>
                    <button type="submit" name="login" class="btn btn-primary w-100 mb-3 h-12">Authorize Access</button>
                    <a href="index.php" class="btn btn-outline-secondary w-100 d-flex align-items-center justify-content-center gap-2 h-12">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                        Return to Home
                    </a>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-5 bg-white p-4 rounded-3 shadow-sm">
            <div>
                <h2 class="h3 mb-0 text-primary">System Administration</h2>
                <p class="text-muted mb-0">Configure surveys and business logic</p>
            </div>
            <div class="d-flex gap-2 w-100 w-md-auto">
                <a href="index.php" class="btn btn-outline-secondary d-flex align-items-center gap-2 flex-fill h-12">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                    Home
                </a>
                <a href="?logout=true" class="btn btn-outline-danger d-flex align-items-center gap-2 flex-fill h-12">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>
                    Sign Out
                </a>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-0">
                <ul class="nav nav-pills flex-column flex-sm-row nav-fill">
                    <li class="nav-item">
                        <a class="nav-link rounded-0 py-3 <?php echo $activeTab == 'worker' ? 'active bg-primary' : ''; ?>" href="?tab=worker">Worker Information Form</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link rounded-0 py-3 <?php echo $activeTab == 'worker_details' ? 'active bg-primary' : ''; ?>" href="?tab=worker_details">Worker Details Form</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link rounded-0 py-3 <?php echo $activeTab == 'sentiment' ? 'active bg-primary' : ''; ?>" href="?tab=sentiment">Employee Sentiment Analysis</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link rounded-0 py-3 <?php echo $activeTab == 'manager_credentials' ? 'active bg-primary' : ''; ?>" href="?tab=manager_credentials">Manager Credentials</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link rounded-0 py-3 <?php echo $activeTab == 'pulse_analytics' ? 'active bg-primary' : ''; ?>" href="?tab=pulse_analytics">Pulse Survey Analytics</a>
                    </li>
                </ul>
            </div>
        </div>

        <?php if ($activeTab === 'pulse_analytics'): ?>
        <div class="card mb-4 border-0 shadow-sm"><div class="card-body p-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
                <div>
                    <h5 class="mb-1 text-primary d-flex align-items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                        Pulse Survey Visitor Analytics
                    </h5>
                    <p class="text-muted mb-0 small">All timestamps are in Pakistan Standard Time (PKT). Total records: <strong><?php echo count($pulseTrackingData); ?></strong></p>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-primary h-12 px-3" onclick="document.getElementById('pulse-search').focus()">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        Search
                    </button>
                    <?php if (!empty($pulseTrackingData)): ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete ALL tracking data? This cannot be undone.');">
                        <button type="submit" name="clear_pulse_tracking" class="btn btn-outline-danger h-12 px-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                            Clear All
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (empty($pulseTrackingData)): ?>
                <div class="alert alert-info mb-0 text-center py-5">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" class="mb-3 text-muted"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
                    <h5 class="text-muted">No Tracking Data Yet</h5>
                    <p class="text-muted mb-0">Visitor data will appear here once users submit the Pulse Survey.</p>
                </div>
            <?php else: ?>
                <div class="mb-3">
                    <input type="text" id="pulse-search" class="form-control h-12" placeholder="Search by IP, country, browser, device..." onkeyup="filterPulseTable()">
                </div>
                <div class="table-responsive" style="max-height: 70vh; overflow-y: auto;">
                    <table class="table table-hover table-sm mb-0" id="pulse-table">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="small fw-bold">#</th>
                                <th class="small fw-bold">Timestamp (PKT)</th>
                                <th class="small fw-bold">IP Address</th>
                                <th class="small fw-bold">Country</th>
                                <th class="small fw-bold">City</th>
                                <th class="small fw-bold">Region</th>
                                <th class="small fw-bold">ISP</th>
                                <th class="small fw-bold">Browser</th>
                                <th class="small fw-bold">OS</th>
                                <th class="small fw-bold">Device</th>
                                <th class="small fw-bold">Screen</th>
                                <th class="small fw-bold">Language</th>
                                <th class="small fw-bold">Timezone</th>
                                <th class="small fw-bold">Referrer</th>
                                <th class="small fw-bold">Connection</th>
                                <th class="small fw-bold">Platform</th>
                                <th class="small fw-bold">Submitted Data</th>
                                <th class="small fw-bold text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $reversedData = array_reverse($pulseTrackingData); ?>
                            <?php foreach ($reversedData as $idx => $record): ?>
                            <tr class="pulse-row">
                                <td class="small text-muted"><?php echo count($pulseTrackingData) - $idx; ?></td>
                                <td class="small fw-bold text-nowrap"><?php echo htmlspecialchars($record['timestamp_pkt'] ?? ''); ?></td>
                                <td class="small"><code><?php echo htmlspecialchars($record['ip_address'] ?? ''); ?></code></td>
                                <td class="small"><?php echo htmlspecialchars($record['country'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['city'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['region'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['isp'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['browser'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['os'] ?? ''); ?></td>
                                <td class="small">
                                    <?php 
                                    $deviceType = $record['device_type'] ?? '';
                                    $deviceBadge = 'bg-secondary';
                                    if ($deviceType === 'Mobile') $deviceBadge = 'bg-success';
                                    if ($deviceType === 'Tablet') $deviceBadge = 'bg-warning text-dark';
                                    if ($deviceType === 'Desktop') $deviceBadge = 'bg-primary';
                                    ?>
                                    <span class="badge <?php echo $deviceBadge; ?>"><?php echo htmlspecialchars($deviceType); ?></span>
                                </td>
                                <td class="small"><?php echo htmlspecialchars($record['screen_resolution'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['language'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['timezone_browser'] ?? $record['timezone_geo'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['referrer'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['connection_type'] ?? ''); ?></td>
                                <td class="small"><?php echo htmlspecialchars($record['platform'] ?? ''); ?></td>
                                <td class="small">
                                    <?php if (!empty($record['submission_data'])): ?>
                                        <button type="button" class="btn btn-sm btn-outline-info" onclick="this.nextElementSibling.classList.toggle('d-none')">View</button>
                                        <div class="d-none mt-2" style="min-width:200px; max-width:300px;">
                                            <?php foreach ($record['submission_data'] as $key => $val): ?>
                                                <div class="mb-1"><small class="text-muted fw-bold"><?php echo htmlspecialchars($key); ?>:</small> <small><?php echo htmlspecialchars($val); ?></small></div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this entry?');">
                                        <input type="hidden" name="delete_tracking_id" value="<?php echo htmlspecialchars($record['id'] ?? ''); ?>">
                                        <button type="submit" name="delete_tracking_entry" class="btn btn-sm btn-outline-danger">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div></div>

        <?php elseif ($activeTab === 'manager_credentials'): ?>
        <div class="card mb-5 border-0 shadow-sm"><div class="card-body p-4">
            <h5 class="mb-4 text-primary d-flex align-items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Manager Credentials for Worker Details
            </h5>
            <p class="text-muted mb-4">Manage login credentials for the Worker Details survey. Users must enter a valid Manager Character Code and Password to access the survey.</p>
            
            <form method="POST" class="mb-4">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">Manager Character Code</label>
                        <input type="text" name="new_manager_code" class="form-control h-12" placeholder="Enter manager code" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Password</label>
                        <input type="text" name="new_manager_password" class="form-control h-12" placeholder="Enter password" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" name="save_manager_credential" class="btn btn-primary h-12 w-100">Add</button>
                    </div>
                </div>
            </form>
            
            <h6 class="text-muted mb-3">Existing Credentials</h6>
            <?php if (empty($managerCredentials)): ?>
                <div class="alert alert-info mb-0">No manager credentials configured yet. Add one above to enable login for Worker Details survey.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Manager Character Code</th>
                                <th>Password</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($managerCredentials as $code => $password): ?>
                            <tr>
                                <td class="fw-bold"><?php echo htmlspecialchars($code); ?></td>
                                <td><code><?php echo htmlspecialchars($password); ?></code></td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this credential?');">
                                        <input type="hidden" name="delete_code" value="<?php echo htmlspecialchars($code); ?>">
                                        <button type="submit" name="delete_manager_credential" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div></div>
        <?php else: ?>

        <div class="card mb-5 border-0 shadow-sm"><div class="card-body p-4">
            <h5 class="mb-4 text-primary d-flex align-items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h7"/><path d="M11 5l3-3 3 3"/><path d="M11 19l3 3 3-3"/><circle cx="18" cy="18" r="3"/></svg>
                SeaTable Master Integration
            </h5>
            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Base API Token</label>
                        <input type="text" name="seatable_api" class="form-control h-12" value="<?php echo $importConfig['seatable_api'] ?? ''; ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Server URL</label>
                        <input type="text" name="seatable_url" class="form-control h-12" value="<?php echo $importConfig['seatable_url'] ?? ''; ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Default Table Name</label>
                        <input type="text" name="seatable_table" class="form-control h-12" value="<?php echo $importConfig['seatable_table'] ?? ''; ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Default Column Name</label>
                        <input type="text" name="seatable_field" class="form-control h-12" value="<?php echo $importConfig['seatable_field'] ?? ''; ?>">
                    </div>
                </div>
                <div class="mt-3 d-flex align-items-center gap-3">
                    <button type="submit" name="save_import_config" class="btn btn-primary h-12 px-4">Save Master Config</button>
                    <button type="button" class="btn btn-info text-white h-12 px-4" onclick="testConnectivityMaster(this)">Check Connectivity</button>
                    <span id="master-test-result" class="small"></span>
                </div>
            </form>
        </div></div>

        <form method="POST">
            <input type="hidden" name="form_type" value="<?php echo $activeTab; ?>">
            <div class="card mb-5 border-0 shadow-sm"><div class="card-body p-4">
                <h5 class="mb-4 text-primary d-flex align-items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" x2="4" y1="22" y2="15"/></svg>
                    Form Identity
                </h5>
                <div class="mb-3">
                    <label class="form-label">Form Heading</label>
                    <input type="text" name="title" class="form-control h-12" value="<?php echo $config['forms'][$activeTab]['title']; ?>" placeholder="Enter professional title">
                </div>
                <div class="mb-3">
                    <label class="form-label">Contextual Description</label>
                    <textarea name="description" class="form-control" rows="2" placeholder="Explain the purpose of this data collection"><?php echo $config['forms'][$activeTab]['description']; ?></textarea>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label">Questions Per Page</label>
                        <input type="text" name="questions_per_page" class="form-control h-12" value="<?php echo $config['forms'][$activeTab]['questions_per_page'] ?? 1; ?>" placeholder="e.g. 2,3,1">
                        <div class="form-text">Comma-separated numbers for each page (e.g. 2,3,1 = 2 on page 1, 3 on page 2, 1 on page 3). Use a single number for the same count on every page.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label">Submission Cooldown (Hours)</label>
                        <input type="number" name="cooldown_hours" class="form-control h-12" value="<?php echo $config['forms'][$activeTab]['cooldown_hours'] ?? 0; ?>" min="0">
                        <div class="form-text">Limit submission frequency per IP.</div>
                    </div>
                </div>

                <div class="mt-4 p-3 bg-white rounded border border-primary">
                    <?php $pq = $config['forms'][$activeTab]['popup_question'] ?? null; ?>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="text-primary mb-0">Quick Access Popup Field (Operational Icon)</h6>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="popup_enabled" id="popup_enabled" <?php echo (!empty($pq['enabled'])) ? 'checked' : ''; ?>>
                            <label class="form-check-label small fw-bold" for="popup_enabled">Enable</label>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label small">Field Label</label>
                            <input type="text" name="popup_label" class="form-control" value="<?php echo $pq['label'] ?? ''; ?>" placeholder="e.g. Current Location">
                            <input type="hidden" name="popup_id" value="<?php echo $pq['id'] ?? ''; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">SeaTable Column</label>
                            <input type="text" name="popup_seatable_column" class="form-control" value="<?php echo $pq['seatable_column'] ?? ''; ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Type</label>
                            <select name="popup_type" class="form-select">
                                <option value="text" <?php echo ($pq['type'] ?? '') == 'text' ? 'selected' : ''; ?>>Short Text</option>
                                <option value="textarea" <?php echo ($pq['type'] ?? '') == 'textarea' ? 'selected' : ''; ?>>Long Text</option>
                                <option value="dropdown" <?php echo ($pq['type'] ?? '') == 'dropdown' ? 'selected' : ''; ?>>Dropdown</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Options (for dropdown, comma separated)</label>
                            <input type="text" name="popup_options" class="form-control" value="<?php echo implode(', ', $pq['options'] ?? []); ?>">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="popup_allow_image" id="popup_allow_image" <?php echo (!empty($pq['allow_image'])) ? 'checked' : ''; ?>>
                                <label class="form-check-label small" for="popup_allow_image">Allow Image Attachment</label>
                            </div>
                        </div>
                    </div>
                    <div class="form-text mt-2 text-info small">This field will be accessible via a dedicated icon in the survey header. Toggle "Enable" to show/hide it.</div>
                </div>

                <div class="mt-4 p-3 bg-light rounded border">
                    <h6 class="text-primary mb-3">Security Controls</h6>
                    <div class="d-flex flex-column gap-3">
                        <div class="w-100">
                            <label class="small text-muted d-block mb-1">Public Link</label>
                            <?php 
                            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
                            $host = $_SERVER['HTTP_HOST'];
                            if (strpos($host, 'replit.dev') !== false) {
                                $protocol = 'https';
                            }
                            $token = $config['forms'][$activeTab]['access_token'] ?? '';
                            $publicLink = "$protocol://$host/form.php?type=$activeTab&token=$token";
                            ?>
                            <div class="input-group">
                                <input type="text" class="form-control bg-white h-12 text-dark" value="<?php echo $publicLink; ?>" readonly>
                                <button type="button" class="btn btn-outline-secondary h-12" onclick="navigator.clipboard.writeText('<?php echo $publicLink; ?>')">Copy</button>
                            </div>
                        </div>
                        <div class="d-flex flex-column flex-md-row gap-2">
                            <button type="submit" name="regenerate_token" class="btn btn-warning h-12 flex-fill">Regenerate Link</button>
                            <button type="submit" name="reset_ips" class="btn btn-danger h-12 flex-fill">Reset All IP Restrictions</button>
                        </div>
                    </div>
                </div>
            </div></div>

            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
                <h4 class="mb-0 text-primary">Structure & Fields</h4>
                <button type="button" class="btn btn-primary d-flex align-items-center justify-content-center gap-2 h-12" onclick="addQuestion()">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="16"/><line x1="8" x2="16" y1="12" y2="12"/></svg>
                    Add Business Field
                </button>
            </div>
            <div id="questions-container" class="w-100">
                <?php foreach ($config['forms'][$activeTab]['questions'] as $qIdx => $q): ?>
                <div class="card q-card shadow-sm mb-2 border-0">
                    <div class="card-body">
                        <div class="q-header" onclick="toggleDetails(this)">
                            <div class="d-flex align-items-center">
                                <span class="drag-handle">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="5" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="9" cy="19" r="1"/><circle cx="15" cy="5" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="15" cy="19" r="1"/></svg>
                                </span>
                                <span class="fw-bold text-primary q-label-display"><?php echo htmlspecialchars($q['label']); ?></span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-light text-dark border small"><?php echo $q['type']; ?></span>
                                <svg class="toggle-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </div>
                        </div>

                        <div class="q-details">
                            <input type="hidden" name="q_id[]" value="<?php echo $q['id']; ?>">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label small text-muted">Field Label</label>
                                    <input type="text" name="q_label[]" class="form-control" value="<?php echo $q['label']; ?>" onkeyup="updateDisplayLabel(this)">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small text-muted">SeaTable Column Name</label>
                                    <input type="text" name="q_seatable_column[]" class="form-control" value="<?php echo $q['seatable_column'] ?? ''; ?>" placeholder="Exact column name">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small text-muted">Detail/Sub-label</label>
                                    <input type="text" name="q_detail[]" class="form-control" value="<?php echo $q['detail']??''; ?>">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small text-muted">Data Type</label>
                                    <select name="q_type[]" class="form-select" onchange="toggleSeatableOptions(this)">
                                        <option value="text" <?php if($q['type']=='text')echo 'selected';?>>Short Text</option>
                                        <option value="textarea" <?php if($q['type']=='textarea')echo 'selected';?>>Long Text</option>
                                        <option value="dropdown" <?php if($q['type']=='dropdown')echo 'selected';?>>Dropdown</option>
                                        <option value="search_selection" <?php if($q['type']=='search_selection')echo 'selected';?>>Search Selection</option>
                                        <option value="file" <?php if($q['type']=='file')echo 'selected';?>>File Upload</option>
                                        <option value="rating" <?php if($q['type']=='rating')echo 'selected';?>>Rating Stars (1-10)</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small text-muted">Options</label>
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="q_required[<?php echo $qIdx; ?>]" <?php if($q['required'])echo 'checked';?>>
                                            <span class="small">Mandatory</span>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="q_multiple[<?php echo $qIdx; ?>]" <?php if(isset($q['multiple']) && $q['multiple'])echo 'checked';?>>
                                            <span class="small">Multi-Select</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-3 pt-3 border-top">
                                <div class="row g-3">
                                    <div class="col-md-12 seatable-import-section <?php echo ($q['type']=='dropdown'||$q['type']=='search_selection')?'':'d-none';?>">
                                        <div class="form-check form-switch mb-2">
                                            <input class="form-check-input" type="checkbox" name="q_seatable_import[<?php echo $qIdx; ?>]" <?php if(isset($q['seatable_import']) && $q['seatable_import'])echo 'checked';?> onclick="toggleSeatableFields(this)">
                                            <span class="small fw-bold">Import from SeaTable</span>
                                        </div>
                                        <div class="seatable-fields-container <?php echo (isset($q['seatable_import']) && $q['seatable_import'])?'':'d-none';?>">
                                            <div class="mt-2">
                                                <button type="button" class="btn btn-sm btn-info text-white" onclick="testConnectivityMaster()">Check Connectivity</button>
                                                <span class="ms-2 small test-result"></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4 manual-options <?php echo (isset($q['seatable_import']) && $q['seatable_import'])?'d-none':'';?>">
                                        <label class="form-label small text-muted">Options (comma separated)</label>
                                        <input type="text" name="q_options[]" class="form-control form-control-sm" value="<?php echo isset($q['options'])?implode(',',$q['options']):'';?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small text-muted">Conditional Visibility</label>
                                        <input type="text" name="q_cond_field[]" class="form-control form-control-sm" value="<?php echo $q['condition']['field']??'';?>" placeholder="Trigger Label">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small text-muted">Value</label>
                                        <input type="text" name="q_cond_value[]" class="form-control form-control-sm" value="<?php echo isset($q['condition']['value']) ? (is_array($q['condition']['value']) ? implode(', ', $q['condition']['value']) : $q['condition']['value']) : ''; ?>">
                                    </div>
                                    <div class="col-md-2 text-end d-flex align-items-end justify-content-end">
                                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.card').remove()">
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-5 p-4 bg-white rounded-3 shadow-sm text-end">
                <button type="submit" name="save_form" class="btn btn-primary btn-lg w-100 w-md-auto px-5 shadow h-12">Save All Configurations</button>
            </div>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
    function testConnectivityMaster(btn) {
        const apiToken = document.querySelector('input[name="seatable_api"]').value;
        const tableName = document.querySelector('input[name="seatable_table"]').value;
        const columnName = document.querySelector('input[name="seatable_field"]').value;
        const serverUrl = document.querySelector('input[name="seatable_url"]').value;
        
        const resultSpan = btn ? btn.nextElementSibling : document.getElementById('master-test-result');
        const actionBtn = btn || document.querySelector('button[onclick="testConnectivityMaster()"]');

        if (!apiToken || !tableName || !columnName || !serverUrl) {
            resultSpan.innerHTML = '<span class="text-danger">Please fill all SeaTable fields first.</span>';
            return;
        }

        resultSpan.innerHTML = '<span class="text-muted">Testing...</span>';
        if(actionBtn) actionBtn.disabled = true;

        fetch('seatable_test.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ apiToken, serverUrl, tableName, columnName })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                let msg = data.message;
                if (data.rows && data.rows.length > 0) {
                    msg += " Samples: " + data.rows.join(", ");
                }
                resultSpan.innerHTML = '<span class="text-success">✔ ' + msg + '</span>';
            } else {
                resultSpan.innerHTML = '<span class="text-danger">✘ ' + data.message + '</span>';
            }
        })
        .catch(error => {
            resultSpan.innerHTML = '<span class="text-danger">✘ Error connecting to test script.</span>';
        })
        .finally(() => {
            if(actionBtn) actionBtn.disabled = false;
        });
    }

    function toggleDetails(header) {
        const details = header.nextElementSibling;
        const icon = header.querySelector('.toggle-icon');
        details.classList.toggle('show');
        if (icon) {
            icon.style.transform = details.classList.contains('show') ? 'rotate(180deg)' : 'rotate(0deg)';
        }
    }

    function toggleSeatableOptions(select) {
        const details = select.closest('.q-details');
        const importSection = details.querySelector('.seatable-import-section');
        if (select.value === 'dropdown' || select.value === 'search_selection') {
            importSection.classList.remove('d-none');
        } else {
            importSection.classList.add('d-none');
            details.querySelector('.seatable-fields-container').classList.add('d-none');
            var impCb = details.querySelector('input[type="checkbox"][name*="q_seatable_import"]');
            if (impCb) impCb.checked = false;
            details.querySelector('.manual-options').classList.remove('d-none');
        }
    }

    function toggleSeatableFields(checkbox) {
        const details = checkbox.closest('.q-details');
        const container = details.querySelector('.seatable-fields-container');
        const manualOptions = details.querySelector('.manual-options');
        if (checkbox.checked) {
            container.classList.remove('d-none');
            manualOptions.classList.add('d-none');
        } else {
            container.classList.add('d-none');
            manualOptions.classList.remove('d-none');
        }
    }

    function updateDisplayLabel(input) {
        const card = input.closest('.card');
        const display = card.querySelector('.q-label-display');
        display.textContent = input.value || 'New Field';
    }

    function addQuestion() {
        const html = `<div class="card q-card shadow-sm mb-2 border-0">
            <div class="card-body">
                <div class="q-header" onclick="toggleDetails(this)">
                    <div class="d-flex align-items-center">
                        <span class="drag-handle">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="5" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="9" cy="19" r="1"/><circle cx="15" cy="5" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="15" cy="19" r="1"/></svg>
                        </span>
                        <span class="fw-bold text-primary q-label-display">New Field</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-light text-dark border small">text</span>
                        <svg class="toggle-icon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </div>
                </div>

                <div class="q-details show">
                    <input type="hidden" name="q_id[]" value="">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label small text-muted">Field Label</label>
                            <input type="text" name="q_label[]" class="form-control" placeholder="Label" onkeyup="updateDisplayLabel(this)">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted">SeaTable Column Name</label>
                            <input type="text" name="q_seatable_column[]" class="form-control" placeholder="Exact column name">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted">Detail/Sub-label</label>
                            <input type="text" name="q_detail[]" class="form-control">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted">Data Type</label>
                            <select name="q_type[]" class="form-select" onchange="toggleSeatableOptions(this)">
                                <option value="text">Short Text</option>
                                <option value="textarea">Long Text</option>
                                <option value="dropdown">Dropdown</option>
                                <option value="search_selection">Search Selection</option>
                                <option value="file">File Upload</option>
                                <option value="rating">Rating Stars (1-10)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small text-muted">Options</label>
                            <div class="d-flex align-items-center gap-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="q_required[]">
                                    <span class="small">Mandatory</span>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="q_multiple[]">
                                    <span class="small">Multi-Select</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-3 pt-3 border-top">
                        <div class="row g-3">
                            <div class="col-md-12 seatable-import-section d-none">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" name="q_seatable_import[]" onclick="toggleSeatableFields(this)">
                                    <span class="small fw-bold">Import from SeaTable</span>
                                </div>
                                <div class="seatable-fields-container d-none">
                                    <div class="mt-2">
                                        <button type="button" class="btn btn-sm btn-info text-white" onclick="testConnectivityMaster()">Check Connectivity</button>
                                        <span class="ms-2 small test-result"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 manual-options">
                                <label class="form-label small text-muted">Options (comma separated)</label>
                                <input type="text" name="q_options[]" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">Conditional Visibility</label>
                                <input type="text" name="q_cond_field[]" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">Value</label>
                                <input type="text" name="q_cond_value[]" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2 text-end d-flex align-items-end justify-content-end">
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('.card').remove()">
                                    Remove
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
        document.getElementById('questions-container').insertAdjacentHTML('beforeend', html);
    }

    var qContainer = document.getElementById('questions-container');
    if (qContainer) {
        new Sortable(qContainer, {
            animation: 150,
            handle: '.drag-handle',
            ghostClass: 'sortable-ghost'
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        const mainForm = document.querySelector('form input[name="form_type"]');
        if (mainForm) {
            mainForm.closest('form').addEventListener('submit', function() {
                const cards = document.querySelectorAll('#questions-container .q-card');
                cards.forEach(function(card, i) {
                    const reqCb = card.querySelector('input[type="checkbox"][name*="q_required"]');
                    const mulCb = card.querySelector('input[type="checkbox"][name*="q_multiple"]');
                    const impCb = card.querySelector('input[type="checkbox"][name*="q_seatable_import"]');
                    if (reqCb) reqCb.name = 'q_required[' + i + ']';
                    if (mulCb) mulCb.name = 'q_multiple[' + i + ']';
                    if (impCb) impCb.name = 'q_seatable_import[' + i + ']';
                });
            });
        }
    });

    function filterPulseTable() {
        var input = document.getElementById('pulse-search');
        if (!input) return;
        var filter = input.value.toLowerCase();
        var rows = document.querySelectorAll('#pulse-table tbody .pulse-row');
        rows.forEach(function(row) {
            var text = row.textContent.toLowerCase();
            row.style.display = text.indexOf(filter) > -1 ? '' : 'none';
        });
    }
</script>
</body>
</html>