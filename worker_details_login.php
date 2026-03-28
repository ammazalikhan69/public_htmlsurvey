<?php
session_start();
$auth_config = require 'seatable_auth.php';
if (!($auth_config['is_authorized'] ?? false)) {
    header("HTTP/1.1 404 Not Found");
    exit("404 Not Found");
}

$config = json_decode(file_get_contents('config.json'), true);
$token = $_GET['token'] ?? '';
$form = $config['forms']['worker_details'] ?? null;

if (!$form || ($form['access_token'] ?? '') !== $token) {
    die('<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm border-0"><h3>Access Denied</h3><p>This survey link is invalid or has expired.</p></div></div><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
}


// Fetch manager credentials from SeaTable
$managerApiToken = '8e9c8b66af2bd08365582b2f9237e3e4c0fbde49';
$managerServerUrl = 'https://seatable19699.hostkey.in';
$managerTableName = 'Manager Detail Table-Grid view';
$managerCodeColumn = 'Manager Chracter Code';
$managerPassColumn = 'Manager Password (Real)';

$cacheFile = 'cache_manager_credentials.json';
$credentials = [];
$displayNames = [];
$staleCacheData = [];

if (file_exists($cacheFile)) {
    $cached = json_decode(file_get_contents($cacheFile), true) ?: [];
    if (isset($cached['credentials']) && isset($cached['display_names'])) {
        $credentials = $cached['credentials'];
        $displayNames = $cached['display_names'];
    } else {
        $staleCacheData = $cached;
    }
}

if ((empty($credentials) || empty($displayNames)) && (time() - filemtime($cacheFile) < 300)) {
    if (is_array($staleCacheData) && isset($staleCacheData[key($staleCacheData)]) && is_string($staleCacheData[key($staleCacheData)])) {
        $credentials = $staleCacheData;
    }
} else {
    $ch = curl_init("$managerServerUrl/api/v2.1/dtable/app-access-token/");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Token $managerApiToken"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $resp = json_decode(curl_exec($ch), true);
    curl_close($ch);

    $accessToken = $resp['access_token'] ?? '';
    $dtableUuid = $resp['dtable_uuid'] ?? '';

    if ($accessToken && $dtableUuid) {
        $endpoints = [
            "$managerServerUrl/api-gateway/api/v2/dtables/$dtableUuid/rows/?table_name=" . urlencode($managerTableName) . "&convert_keys=true"
        ];

        $success = false;
        $rowsRespRaw = '';
        foreach ($endpoints as $url) {
            $ch = curl_init($url);
            $authHeader = (strpos($url, '/api-gateway/') !== false) ? "Authorization: Bearer $accessToken" : "Authorization: Token $accessToken";
            curl_setopt($ch, CURLOPT_HTTPHEADER, [$authHeader, "Accept: application/json"]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $rowsRespRaw = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode === 200) {
                $success = true;
                break;
            }
        }

        if ($success) {
            $rowsResp = json_decode($rowsRespRaw, true);
            if (isset($rowsResp['rows'])) {
                $actualCodeCol = $managerCodeColumn;
                $actualPassCol = $managerPassColumn;
                if (!empty($rowsResp['rows'])) {
                    foreach (array_keys($rowsResp['rows'][0]) as $key) {
                        if (strcasecmp($key, $managerCodeColumn) === 0) $actualCodeCol = $key;
                        if (strcasecmp($key, $managerPassColumn) === 0) $actualPassCol = $key;
                    }
                }
                foreach ($rowsResp['rows'] as $row) {
                    $rawCode = trim((string)($row[$actualCodeCol] ?? ''));
                    $pass = (string)($row[$actualPassCol] ?? '');
                    if ($rawCode !== '') {
                        $displayNames[$rawCode] = $rawCode;
                        $credentials[$rawCode] = $pass;
                        if (strpos($rawCode, ' - ') !== false) {
                            $codePart = trim(explode(' - ', $rawCode, 2)[0]);
                            $credentials[$codePart] = $pass;
                        }
                    }
                }
                if (!empty($credentials)) {
                    file_put_contents($cacheFile, json_encode(['credentials' => $credentials, 'display_names' => $displayNames]));
                }
            }
        }
    }

    if (empty($credentials) && !empty($staleCacheData)) {
        $credentials = $staleCacheData;
        $displayNames = array_keys($credentials);
    }
}

$error = '';

// Handle login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $managerCode = trim($_POST['manager_code'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (isset($credentials[$managerCode]) && $credentials[$managerCode] === $password) {
        $_SESSION['worker_details_authorized'] = true;
        $_SESSION['worker_details_manager_code'] = $managerCode;
        header("Location: form.php?type=worker_details&token=" . urlencode($token));
        exit;
    } else {
        $error = 'Invalid manager character code or password';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manager Login - <?php echo htmlspecialchars($form['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
</head>
<body class="bg-slate-50 min-h-screen">
<button class="theme-toggle" id="theme-toggle" title="Toggle Dark Mode">
    <svg class="moon-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
    <svg class="sun-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.77" x2="5.64" y2="18.35"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
</button>

<script>
    (function() {
        const themeToggle = document.getElementById('theme-toggle');
        const currentTheme = localStorage.getItem('theme') || 'light';
        
        if (currentTheme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
        
        if (themeToggle) {
            themeToggle.addEventListener('click', () => {
                let theme = document.documentElement.getAttribute('data-theme');
                if (theme === 'dark') {
                    document.documentElement.removeAttribute('data-theme');
                    localStorage.setItem('theme', 'light');
                } else {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    localStorage.setItem('theme', 'dark');
                }
            });
        }
    })();
</script>

<div class="app-container py-4">
    <div class="row justify-content-center" style="margin-top: 100px;">
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card shadow-xl border-0 rounded-2xl p-4 bg-white">
                <div class="text-center mb-4">
                    <?php if (!empty($config['site_logo'])): ?>
                        <img src="<?php echo htmlspecialchars($config['site_logo']); ?>" alt="Logo" class="mx-auto mb-3 img-fluid" style="max-height: 60px;">
                    <?php endif; ?>
                    <h3 class="portal-title mb-2">Manager Login</h3>
                    <p class="text-muted small">Enter your credentials to access the Worker Details survey</p>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger mb-3"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Select Your Character Code</label>
                        <select name="manager_code" class="form-select form-select-lg h-12 rounded-xl" required>
                            <option value="" disabled selected>Select your code</option>
                            <?php foreach ($displayNames as $display): ?>
                                <option value="<?php echo htmlspecialchars($display); ?>"><?php echo htmlspecialchars($display); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control form-control-lg h-12 rounded-xl" placeholder="Enter password" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100 py-3 rounded-xl shadow-lg h-12">
                        Login & Start Survey
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                    </button>
                </form>
                
                <div class="text-center mt-4">
                    <a href="index.php" class="text-muted small text-decoration-none">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-1"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                        Return to Home
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
