<?php
$auth_config = require 'seatable_auth.php';
if (!($auth_config['is_authorized'] ?? false)) {
    header("HTTP/1.1 404 Not Found");
    exit("404 Not Found");
}
$config = json_decode(file_get_contents('config.json'), true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Survey System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
</head>
<body class="bg-light">
    <button class="theme-toggle" id="theme-toggle" title="Toggle Dark Mode">
        <svg class="moon-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        <svg class="sun-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.77" x2="5.64" y2="18.35"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
    </button>
    <div class="app-container d-flex flex-column justify-content-center align-items-center min-vh-100 py-5">
        <div class="text-center mb-5 w-100">
            <?php if (!empty($config['site_logo'])): ?>
                <div class="bg-white p-4 rounded-3 shadow-sm d-inline-block mb-4 border">
                    <img src="<?php echo htmlspecialchars($config['site_logo']); ?>" alt="Logo" class="img-fluid" style="max-height: 60px;">
                </div>
            <?php endif; ?>
            <h1 class="portal-title mb-3">Enterprise Survey Intelligence</h1>
            <p class="lead text-muted mx-auto md:text-lg" style="max-width: 600px;">Optimized data collection and sentiment analysis platform for professional organizations.</p>
        </div>
        <div class="w-100">
            <div class="row g-3 g-md-4 justify-content-center">
                <?php
                $workerToken = $config['forms']['worker']['access_token'] ?? '';
                $sentimentToken = $config['forms']['sentiment']['access_token'] ?? '';
                ?>
                <div class="col-12 col-sm-6 col-md-5">
                    <a href="form.php?type=worker&token=<?php echo $workerToken; ?>" class="card h-100 text-decoration-none p-4 p-md-5 text-center hover-lift border-0 shadow-sm bg-white">
                        <div class="bg-brand-soft rounded-circle p-3 d-inline-flex align-items-center justify-content-center mb-4 mx-auto" style="width: 70px; height: 70px; background: var(--brand-soft);">
                            <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </div>
                        <h4 class="text-primary mb-2">Operational Data</h4>
                        <p class="text-muted mb-0">Worker submission protocols</p>
                    </a>
                </div>
                <?php $workerDetailsToken = $config['forms']['worker_details']['access_token'] ?? ''; ?>
                <div class="col-12 col-sm-6 col-md-5">
                    <a href="worker_details_login.php?token=<?php echo $workerDetailsToken; ?>" class="card h-100 text-decoration-none p-4 p-md-5 text-center hover-lift border-0 shadow-sm bg-white">
                        <div class="bg-brand-soft rounded-circle p-3 d-inline-flex align-items-center justify-content-center mb-4 mx-auto" style="width: 70px; height: 70px; background: var(--brand-soft);">
                            <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M19 8v2h2v-2h-2zm0-4h2v2h-2V4zm-4 4h2v2h-2V8zm0-4h2v2h-2V4z"/></svg>
                        </div>
                        <h4 class="text-primary mb-2">Worker Details</h4>
                        <p class="text-muted mb-0">Worker registration matrix</p>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-md-5">
                    <a href="form.php?type=sentiment&token=<?php echo $sentimentToken; ?>" class="card h-100 text-decoration-none p-4 p-md-5 text-center hover-lift border-0 shadow-sm bg-white">
                        <div class="bg-brand-soft rounded-circle p-3 d-inline-flex align-items-center justify-content-center mb-4 mx-auto" style="width: 70px; height: 70px; background: var(--brand-soft);">
                            <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z"/><path d="M18 10h.01"/><path d="M6 10h.01"/><path d="M8 15s1.5 2 4 2 4-2 4-2"/></svg>
                        </div>
                        <h4 class="text-primary mb-2">Pulse Surveys</h4>
                        <p class="text-muted mb-0">Sentiment analysis matrix</p>
                    </a>
                </div>
            </div>
            <div class="text-center mt-3">
                <a href="admin.php" class="btn btn-link text-muted text-decoration-none small d-inline-flex align-items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Administrative Console
                </a>
            </div>
        </div>
    </div>
    <style>
        .hover-lift { transition: transform 0.2s ease, box-shadow 0.2s ease; }
        .hover-lift:hover { transform: translateY(-5px); box-shadow: 0 15px 35px rgba(0,0,0,0.1) !important; }
    </style>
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
</body>
</html>