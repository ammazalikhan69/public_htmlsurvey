<?php
session_start();
$auth_config = require 'seatable_auth.php';
if (!($auth_config['is_authorized'] ?? false)) {
    header("HTTP/1.1 404 Not Found");
    exit("404 Not Found");
}
$config = json_decode(file_get_contents('config.json'), true);
$type = $_GET['type'] ?? 'worker';
$token = $_GET['token'] ?? '';
$form = $config['forms'][$type] ?? null;

if (!$form || ($form['access_token'] ?? '') !== $token) {
    die('<div class="container py-5 text-center"><div class="alert alert-danger shadow-sm border-0"><h3>Access Denied</h3><p>This survey link is invalid or has expired.</p></div></div><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
}

if ($type === 'worker_details') {
    if (!isset($_SESSION['worker_details_authorized']) || $_SESSION['worker_details_authorized'] !== true) {
        header("Location: worker_details_login.php?token=" . urlencode($token));
        exit;
    }
}

// SeaTable Option Fetching Logic
$importConfig = json_decode(file_get_contents('importconfig.json'), true);

foreach ($form['questions'] as &$q) {
    if (($q['type'] === 'dropdown' || $q['type'] === 'search_selection') && !empty($q['seatable_import'])) {
        $apiToken = $importConfig['seatable_api'] ?? '';
        $tableName = $importConfig['seatable_table'] ?? '';
        $columnName = $importConfig['seatable_field'] ?? '';
        $serverUrl = rtrim($importConfig['seatable_url'] ?? '', '/');

        if ($apiToken && $tableName && $columnName && $serverUrl) {
            $cacheFile = 'cache_seatable_' . md5($apiToken . $tableName . $columnName) . '.json';
            $options = [];
            $staleCacheData = [];

            if (file_exists($cacheFile)) {
                $staleCacheData = json_decode(file_get_contents($cacheFile), true) ?: [];
            }

            if (!empty($staleCacheData) && (time() - filemtime($cacheFile) < 300)) {
                $options = $staleCacheData;
            } else {
                $ch = curl_init("$serverUrl/api/v2.1/dtable/app-access-token/");
                curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Token $apiToken"]);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 10);
                $resp = json_decode(curl_exec($ch), true);
                curl_close($ch);

                $accessToken = $resp['access_token'] ?? '';
                $dtableUuid = $resp['dtable_uuid'] ?? '';

                if ($accessToken && $dtableUuid) {
                    $endpoints = [
                        "$serverUrl/api-gateway/api/v2/dtables/$dtableUuid/rows/?table_name=" . urlencode($tableName) . "&convert_keys=true"
                    ];

                    $rowsRespRaw = '';
                    $success = false;
                    foreach ($endpoints as $url) {
                        $ch = curl_init($url);
                        $authHeader = (strpos($url, '/api-gateway/') !== false) ? "Authorization: Bearer $accessToken" : "Authorization: Token $accessToken";
                        curl_setopt($ch, CURLOPT_HTTPHEADER, [
                            $authHeader,
                            "Accept: application/json"
                        ]);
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

                    $rowsResp = json_decode($rowsRespRaw, true);

                    if ($success && isset($rowsResp['rows'])) {
                        $actualColumnName = $columnName;
                        if (!empty($rowsResp['rows'])) {
                            foreach (array_keys($rowsResp['rows'][0]) as $key) {
                                if (strcasecmp($key, $columnName) === 0) {
                                    $actualColumnName = $key;
                                    break;
                                }
                            }
                        }

                        foreach ($rowsResp['rows'] as $row) {
                            if (isset($row[$actualColumnName]) && $row[$actualColumnName] !== null && $row[$actualColumnName] !== '') {
                                $val = $row[$actualColumnName];
                                if (is_array($val)) {
                                    $val = implode(', ', $val);
                                }
                                $options[] = (string)$val;
                            }
                        }
                        $options = array_values(array_unique(array_filter($options)));
                        sort($options);
                        file_put_contents($cacheFile, json_encode($options));
                    }
                }

                if (empty($options) && !empty($staleCacheData)) {
                    $options = $staleCacheData;
                }
            }
            if (!empty($options)) {
                $q['options'] = $options;
            }
        }
    }
}
unset($q);

// IP Rate Limiting Check
$ip = $_SERVER['REMOTE_ADDR'];
$ipLogs = file_exists('ip_logs.json') ? json_decode(file_get_contents('ip_logs.json'), true) : [];
$cooldownHours = $form['cooldown_hours'] ?? 0;

if ($cooldownHours > 0 && isset($ipLogs[$type][$ip])) {
    $lastSubmit = $ipLogs[$type][$ip];
    $diff = (time() - $lastSubmit) / 3600;
    if ($diff < $cooldownHours) {
        $waitTime = ceil($cooldownHours - $diff);
        die('<div class="container py-5 text-center"><div class="alert alert-warning shadow-sm border-0"><h3>Submission Cooldown</h3><p>You have already submitted this form recently. Please try again in approximately ' . $waitTime . ' hour(s).</p><button onclick="window.location.reload()" class="btn btn-primary mt-3">Refresh Page</button></div></div><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($form['title']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
</head>
<body class="bg-slate-50 min-h-screen <?php echo 'survey-' . $type; ?>">
    <?php if ($type === 'sentiment'): ?>
    <div class="multilogin-header">
        <div class="multilogin-logo">
            <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M26.6667 10C26.6667 6.3181 23.6819 3.33334 20 3.33334C16.3181 3.33334 13.3333 6.3181 13.3333 10C13.3333 13.6819 16.3181 16.6667 20 16.6667C23.6819 16.6667 26.6667 13.6819 26.6667 10Z" fill="#0052FF"/>
                <path d="M33.3333 30C33.3333 33.6819 30.3486 36.6667 26.6667 36.6667C22.9848 36.6667 20 33.6819 20 30C20 26.3181 22.9848 23.3333 26.6667 23.3333C30.3486 23.3333 33.3333 26.3181 33.3333 30Z" fill="#0052FF"/>
                <path d="M13.3333 30C13.3333 33.6819 10.3486 36.6667 6.66667 36.6667C2.98477 36.6667 0 33.6819 0 30C0 26.3181 2.98477 23.3333 6.66667 23.3333C10.3486 23.3333 13.3333 26.3181 13.3333 30Z" fill="#0052FF"/>
            </svg>
            <span class="multilogin-logo-text">USERS SENTIMENT</span>
        </div>
    </div>
    <?php endif; ?>
    <!-- Theme Toggle -->
    <button class="theme-toggle" id="theme-toggle" title="Toggle Dark Mode">
        <svg class="moon-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        <svg class="sun-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.77" x2="5.64" y2="18.35"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
    </button>

    <?php $hasPopupQuestion = !empty($form['popup_question']) && !empty($form['popup_question']['enabled']); ?>
    <?php if ($hasPopupQuestion): ?>
    <button type="button" id="popup-toggle-btn" class="theme-toggle" style="top: 80px; background: var(--brand-soft); border: 2px solid var(--brand); color: var(--brand); display: none;" title="Quick Access Field">
        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    </button>
    <?php endif; ?>

<script>
    // Theme logic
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
<script src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('surveyWizard', () => ({
        step: 0,
        questions: <?php 
            $safeQuestions = $form['questions'];
            foreach ($safeQuestions as &$sq) {
                if (empty($sq['id'])) {
                    $sq['id'] = 'q_' . bin2hex(random_bytes(4));
                }
            }
            unset($sq);
            echo json_encode(array_values($safeQuestions)); 
        ?>,
        perPageConfig: <?php 
            $pp = trim($form['questions_per_page'] ?? '1');
            if (is_numeric($pp)) {
                echo '[]';
            } else {
                $parts = array_map(function($v) { $v = (int)trim($v); return $v > 0 ? $v : 1; }, explode(',', $pp));
                $parts = array_values(array_filter($parts));
                echo json_encode($parts ?: [1]);
            }
        ?>,
        defaultPerPage: <?php 
            $pp = trim($form['questions_per_page'] ?? '1');
            $val = is_numeric($pp) ? (int)$pp : 1;
            echo $val > 0 ? $val : 1;
        ?>,
        responses: {},
        isSearchOpen: false,
        isPopupOpen: false,
        searchQuery: '',
        activeSearchQ: null,
        popupQ: <?php echo json_encode($form['popup_question'] ?? null); ?>,
        popupImagePreview: null,
        
        getPageCount(pageNum) {
            if (pageNum < 1) return 0;
            if (this.perPageConfig.length > 0 && pageNum <= this.perPageConfig.length) {
                return this.perPageConfig[pageNum - 1] || 1;
            }
            if (this.perPageConfig.length > 0) {
                return this.perPageConfig[this.perPageConfig.length - 1] || 1;
            }
            return this.defaultPerPage || 1;
        },

        getPageStart(pageNum) {
            let start = 0;
            for (let p = 1; p < pageNum; p++) {
                start += this.getPageCount(p);
            }
            return start;
        },

        get totalSteps() {
            const visible = this.getVisibleQuestions();
            let count = 0;
            let assigned = 0;
            while (assigned < visible.length && count < 100) {
                count++;
                const pc = this.getPageCount(count);
                assigned += pc > 0 ? pc : 1;
            }
            return count + 1;
        },

        isQuestionVisible(index) {
            const q = this.questions[index];
            if (!q || !q.condition || !q.condition.field || q.condition.field.trim() === '') return true;
            
            const condField = q.condition.field.trim().toLowerCase();
            const condValues = Array.isArray(q.condition.value) 
                ? q.condition.value.filter(v => String(v).trim() !== '').map(v => String(v).trim().toLowerCase())
                : (q.condition.value && String(q.condition.value).trim() !== '' ? [String(q.condition.value).trim().toLowerCase()] : []);
            
            let userValue = '';
            let hasResponse = false;
            for (let label in this.responses) {
                if (label.trim().toLowerCase() === condField) {
                    const val = this.responses[label];
                    
                    if (Array.isArray(val)) {
                        hasResponse = val.length > 0;
                        if (condValues.length === 0) return hasResponse;
                        return val.some(v => condValues.includes(String(v).trim().toLowerCase()));
                    }
                    
                    userValue = String(val || '').trim().toLowerCase();
                    hasResponse = userValue !== '';
                    break;
                }
            }
            
            if (condValues.length === 0) return hasResponse;
            return condValues.includes(userValue);
        },

        getVisibleQuestions() {
            return this.questions.filter((_, index) => this.isQuestionVisible(index));
        },

        initResponses() {
            this.responses = {};
            this.questions.forEach(q => {
                if (q.multiple || (q.type === 'search_selection' && q.multiple)) {
                    this.responses[q.label] = [];
                } else {
                    this.responses[q.label] = '';
                }
            });

            // Initialize popup question response
            if (this.popupQ) {
                if (this.popupQ.multiple) {
                    this.responses[this.popupQ.label] = [];
                } else {
                    this.responses[this.popupQ.label] = '';
                }
            }

            // Setup popup button visibility and click handler
            const popupBtn = document.getElementById('popup-toggle-btn');
            if (popupBtn) {
                const self = this;
                popupBtn.addEventListener('click', () => {
                    self.isPopupOpen = true;
                });
                this.$watch('step', (value) => {
                    popupBtn.style.display = value > 0 ? 'flex' : 'none';
                });
            }

            // Skip welcome page for worker_details
            if ("<?php echo $type; ?>" === "worker_details") {
                this.step = 1;
            }
        },

        openSearch(q) {
            
            // Ensure we use a fresh reference to the question from our questions array to get the latest options
            const freshQ = this.questions.find(quest => quest.id === q.id);
            this.activeSearchQ = freshQ || q;
            this.searchQuery = '';
            this.isSearchOpen = true;
            document.body.style.overflow = 'hidden';
        },

        closeSearch() {
            
            this.isSearchOpen = false;
            this.activeSearchQ = null;
            document.body.style.overflow = 'auto';
        },

        getFilteredOptions() {
            if (!this.activeSearchQ) return [];
            const query = (this.searchQuery || '').toLowerCase();
            const options = this.activeSearchQ.options || [];
            if (!query) return options;
            return options.filter(opt => String(opt).toLowerCase().includes(query));
        },

        selectOption(opt) {
            if (!this.activeSearchQ) return;
            const q = this.activeSearchQ;
            if (q.multiple) {
                if (!this.responses[q.label].includes(opt)) {
                    this.responses[q.label].push(opt);
                }
            } else {
                this.responses[q.label] = opt;
            }
            this.closeSearch();
        },

        getCurrentPageQuestions() {
            const visible = this.getVisibleQuestions();
            const start = this.getPageStart(this.step);
            const count = this.getPageCount(this.step);
            return visible.slice(start, start + count);
        },

        next() {
            if (this.step > 0) {
                const currentQuestions = this.getCurrentPageQuestions();
                for (let q of currentQuestions) {
                    if (q.required) {
                        const value = this.responses[q.label];
                        if (!value || (Array.isArray(value) && value.length === 0) || (typeof value === 'string' && value.trim() === '')) {
                            alert(`Please answer the mandatory question: ${q.label}`);
                            return;
                        }
                    }
                }
            }

            this.step++;
        },

        isOnCurrentPage(idx) {
            if (this.step < 1) return false;
            if (!this.isQuestionVisible(idx)) return false;
            const q = this.questions[idx];
            const visible = this.getVisibleQuestions();
            const vi = visible.indexOf(q);
            if (vi === -1) return false;
            const s = this.getPageStart(this.step);
            const c = this.getPageCount(this.step);
            return vi >= s && vi < s + c;
        },

        isLastPage() {
            const visible = this.getVisibleQuestions();
            const nextStart = this.getPageStart(this.step) + this.getPageCount(this.step);
            return nextStart >= visible.length;
        },

        prev() {
            if (this.step > 0) {
                this.step--;
            }
        },

        isSubmitting: false,

        submitForm(e) {
            e.preventDefault();
            if (this.isSubmitting) return;
            const currentQuestions = this.getCurrentPageQuestions();
            for (let q of currentQuestions) {
                if (q.required) {
                    const val = this.responses[q.label];
                    if (!val || (Array.isArray(val) && val.length === 0) || (typeof val === 'string' && val.trim() === '')) {
                        alert('Please answer the mandatory question: ' + q.label);
                        return;
                    }
                }
            }
            this.isSubmitting = true;
            const form = document.getElementById('wizard-form');
            const formData = new FormData(form);
            fetch('submit.php', {
                method: 'POST',
                body: formData
            }).then(function(resp) {
                return resp.text();
            }).then(function(html) {
                document.open();
                document.write(html);
                document.close();
            }).catch(function(err) {
                alert('Submission failed: ' + err.message + '. Please try again.');
                this.isSubmitting = false;
            }.bind(this));
        }
    }));
});
</script>

<div class="app-container py-4" x-data="surveyWizard">
    <!-- Progress Bar -->
    <div class="fixed-top px-3 py-2 bg-white/70 backdrop-blur-md border-bottom z-50">
        <div class="progress mb-0" style="height: 6px;">
            <div class="progress-bar bg-primary transition-all duration-500" 
                 role="progressbar" 
                 :style="`width: ${((step) / (totalSteps - 1)) * 100}%`" 
                 aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
        </div>
    </div>

    <div class="row justify-content-center mt-2" x-init="initResponses()">
        <div class="col-12 col-md-10 col-lg-8">
            <form action="submit.php" method="POST" enctype="multipart/form-data" id="wizard-form" novalidate @submit="submitForm($event)">
                <input type="hidden" name="form_type" value="<?php echo $type; ?>">
                <?php if ($type === 'sentiment'): ?>
                <input type="hidden" name="_track_browser" id="_track_browser" value="">
                <input type="hidden" name="_track_os" id="_track_os" value="">
                <input type="hidden" name="_track_device" id="_track_device" value="">
                <input type="hidden" name="_track_screen" id="_track_screen" value="">
                <input type="hidden" name="_track_language" id="_track_language" value="">
                <input type="hidden" name="_track_timezone" id="_track_timezone" value="">
                <input type="hidden" name="_track_referrer" id="_track_referrer" value="">
                <input type="hidden" name="_track_connection" id="_track_connection" value="">
                <input type="hidden" name="_track_platform" id="_track_platform" value="">
                <?php endif; ?>

                <!-- Welcome Screen -->
                <template x-if="step === 0">
                    <div x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0" class="text-center py-5">
                        <div class="card shadow-xl border-0 rounded-2xl p-4 p-md-5 bg-white max-w-2xl mx-auto">
                            <?php if (!empty($config['site_logo'])): ?>
                                <img src="<?php echo htmlspecialchars($config['site_logo']); ?>" alt="Logo" class="mx-auto mb-4 img-fluid" style="max-height: 80px;">
                            <?php endif; ?>
                            <h1 class="portal-title mb-3">Welcome to <?php echo htmlspecialchars($form['title']); ?></h1>
                            <p class="text-muted lead mb-5 md:text-lg"><?php echo htmlspecialchars($form['description']); ?></p>
                            <button type="button" class="btn btn-primary btn-lg w-100 py-3 rounded-xl shadow-lg h-12" @click="next()">
                                Start Survey
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                            </button>
                        </div>
                    </div>
                </template>

                <!-- Popup Question Modal -->
                <?php if ($popupQ = ($form['popup_question'] ?? null)): ?>
                <?php if (!empty($popupQ['enabled'])): ?>
                <div x-show="isPopupOpen"
                     x-cloak
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="opacity-0"
                     x-transition:enter-end="opacity-100"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="opacity-100"
                     x-transition:leave-end="opacity-0"
                     class="popup-overlay"
                     style="display: none;">
                    <div class="card popup-card shadow-2xl border-0 rounded-2xl w-100 overflow-hidden" @click.stop="" @mousedown.away="isPopupOpen = false" style="max-width: 28rem;">
                        <div class="card-header popup-card-header border-0 p-4 d-flex justify-content-between align-items-center">
                            <h5 class="mb-0 fw-bold"><?php echo htmlspecialchars($popupQ['label'] ?? 'Quick Access'); ?></h5>
                            <button type="button" class="btn-close" @click="isPopupOpen = false"></button>
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <label class="form-label fw-bold"><?php echo htmlspecialchars($popupQ['label']); ?></label>
                                <?php if ($popupQ['type'] === 'text'): ?>
                                    <input type="text" name="field_<?php echo htmlspecialchars($popupQ['id']); ?>" 
                                           x-model="responses['<?php echo addslashes($popupQ['label']); ?>']"
                                           class="form-control form-control-lg rounded-xl border-2 h-12" placeholder="Type answer...">
                                <?php elseif ($popupQ['type'] === 'textarea'): ?>
                                    <textarea name="field_<?php echo htmlspecialchars($popupQ['id']); ?>" 
                                              x-model="responses['<?php echo addslashes($popupQ['label']); ?>']"
                                              class="form-control rounded-xl border-2" rows="3" placeholder="Share thoughts..."></textarea>
                                <?php elseif ($popupQ['type'] === 'dropdown'): ?>
                                    <select name="field_<?php echo htmlspecialchars($popupQ['id']); ?>" 
                                            x-model="responses['<?php echo addslashes($popupQ['label']); ?>']"
                                            class="form-select form-select-lg rounded-xl border-2 h-12">
                                        <option value="">Select option...</option>
                                        <?php foreach (($popupQ['options'] ?? []) as $opt): ?>
                                            <option value="<?php echo htmlspecialchars($opt); ?>"><?php echo htmlspecialchars($opt); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($popupQ['allow_image'])): ?>
                            <div class="mb-3">
                                <label class="form-label fw-bold">Attach Image (Optional)</label>
                                <input type="file" name="popup_image" accept="image/*" class="form-control rounded-xl border-2"
                                       x-ref="popupFileInput"
                                       @change="popupImagePreview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                                <template x-if="popupImagePreview">
                                    <div class="mt-2 position-relative d-inline-block">
                                        <img :src="popupImagePreview" class="rounded-xl" style="max-width: 100%; max-height: 200px; object-fit: cover;">
                                        <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 rounded-circle" 
                                                @click="popupImagePreview = null; $refs.popupFileInput && ($refs.popupFileInput.value = '')"
                                                style="width: 24px; height: 24px; padding: 0; line-height: 1;">&times;</button>
                                    </div>
                                </template>
                            </div>
                            <?php endif; ?>
                            <button type="button" class="btn btn-primary w-100 h-12 rounded-xl" @click="isPopupOpen = false">Done</button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <?php endif; ?>

                <!-- Questions Pages -->
                <template x-if="step > 0 && !isLastPage() || (isLastPage() && step > 0)">
                    <div x-transition:enter="transition ease-out duration-500" 
                         x-transition:enter-start="opacity-0 scale-95" 
                         x-transition:enter-end="opacity-100 scale-100"
                         class="py-4">
                        <div class="card shadow-xl border-0 rounded-2xl overflow-hidden bg-white max-w-2xl mx-auto">
                            <div class="card-body p-4 p-md-5">
                                <?php if ($type === 'sentiment'): ?>
                                <div x-show="step === 1" class="text-center mb-3">
                                    <h2 class="portal-title mb-2" style="font-size:1.4rem;"><?php echo htmlspecialchars($form['title']); ?></h2>
                                    <p class="text-muted mb-0" style="font-size:0.85rem;line-height:1.4;"><?php echo nl2br(htmlspecialchars($form['description'])); ?></p>
                                </div>
                                <?php endif; ?>
                                <template x-for="(q, idx) in questions" :key="q.id">
                                    <div class="mb-3" x-show="isOnCurrentPage(idx)">
                                        <div class="mb-1">
                                            <label class="form-label d-flex align-items-start justify-content-between mb-1">
                                                <span class="mb-0 text-primary font-bold" style="font-size:1rem;" x-text="q.label"></span>
                                                <template x-if="q.required">
                                                    <span class="badge-required mt-1">Required</span>
                                                </template>
                                            </label>
                                            <template x-if="q.detail">
                                                <p class="text-muted mb-1" style="font-size:0.8rem;" x-text="q.detail"></p>
                                            </template>
                                        </div>

                                        <div class="mb-1">
                                            <template x-if="q.type === 'text'">
                                                <input type="text" :name="'field_' + q.id" 
                                                       x-model="responses[q.label]"
                                                       class="form-control form-control-lg py-3 rounded-xl border-2 ring-blue-200 h-12 w-100" placeholder="Type your answer here..." :required="q.required">
                                            </template>
                                            <template x-if="q.type === 'textarea'">
                                                <textarea :name="'field_' + q.id" 
                                                          x-model="responses[q.label]"
                                                          class="form-control form-control-lg py-3 rounded-xl border-2 ring-blue-200 w-100" rows="4" placeholder="Share your thoughts..." :required="q.required"></textarea>
                                            </template>
                                            <template x-if="q.type === 'dropdown' && !q.multiple">
                                                <select :name="'field_' + q.id" 
                                                        x-model="responses[q.label]"
                                                        class="form-select form-select-lg rounded-xl border-2 h-12"
                                                        :required="q.required">
                                                    <option value="">Select an option...</option>
                                                    <template x-for="opt in q.options" :key="opt">
                                                        <option :value="opt" x-text="opt"></option>
                                                    </template>
                                                </select>
                                            </template>
                                            <template x-if="q.type === 'dropdown' && q.multiple">
                                                <div>
                                                    <select :name="'field_' + q.id + '[]'" 
                                                            class="form-select form-select-lg rounded-xl border-2"
                                                            multiple
                                                            style="min-height: 120px;"
                                                            @change="responses[q.label] = Array.from($event.target.selectedOptions).map(o => o.value)">
                                                        <template x-for="opt in q.options" :key="opt">
                                                            <option :value="opt" x-text="opt" :selected="(responses[q.label] || []).includes(opt)"></option>
                                                        </template>
                                                    </select>
                                                    <small class="text-muted mt-1 d-block">Hold Ctrl/Cmd to select multiple</small>
                                                </div>
                                            </template>
                                            <template x-if="q.type === 'search_selection'">
                                                <div class="grid gap-3">
                                                    <div class="mb-3">
                                                        <button type="button" @click="openSearch(q)" class="btn btn-primary d-flex align-items-center gap-2 h-12 px-4 rounded-xl">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="16"/><line x1="8" x2="16" y1="12" y2="12"/></svg>
                                                            Add / Search
                                                        </button>
                                                    </div>

                                            <div class="selected-options d-flex flex-wrap gap-2 mb-3">
                                                <template x-if="responses[q.label] && !q.multiple && typeof responses[q.label] === 'string' && responses[q.label] !== ''">
                                                    <div class="badge bg-primary p-2 rounded-lg d-flex align-items-center gap-2">
                                                        <span x-text="responses[q.label]"></span>
                                                        <svg @click="responses[q.label] = ''" class="cursor-pointer" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                                    </div>
                                                </template>
                                                <template x-if="q.multiple">
                                                    <template x-for="opt in (responses[q.label] || [])" :key="opt">
                                                        <div class="badge bg-primary p-2 rounded-lg d-flex align-items-center gap-2">
                                                            <span x-text="opt"></span>
                                                            <svg @click="responses[q.label] = responses[q.label].filter(o => o !== opt)" class="cursor-pointer" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                                        </div>
                                                    </template>
                                                </template>
                                            </div>

                                                    <!-- Hidden inputs for form submission -->
                                                    <template x-if="!q.multiple">
                                                        <input type="hidden" :name="'field_' + q.id" :value="responses[q.label]">
                                                    </template>
                                                    <template x-if="q.multiple">
                                                        <template x-for="opt in (responses[q.label] || [])" :key="opt">
                                                            <input type="hidden" :name="'field_' + q.id + '[]'" :value="opt">
                                                        </template>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="q.type === 'file'">
                                                <div class="upload-zone p-4 p-md-5 border-2 border-dashed rounded-2xl text-center bg-slate-50">
                                                    <input type="file" :name="'field_' + q.id" :id="'file_' + q.id" :required="q.required"
                                                           style="position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); border: 0; opacity: 0;"
                                                           @change="if($event.target.files.length) { $event.target.closest('.upload-zone').querySelector('.upload-filename').textContent = $event.target.files[0].name; }">
                                                    <label :for="'file_' + q.id" class="cursor-pointer w-100" style="display: block !important; min-height: auto;">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="var(--brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mb-3 opacity-50" style="display: inline-block;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
                                                        <div class="h5 mb-1">Click to upload document</div>
                                                        <p class="text-muted small">Max file size: 10MB</p>
                                                        <p class="upload-filename text-primary small mt-2" style="font-weight: 600;"></p>
                                                    </label>
                                                </div>
                                            </template>
                                            <template x-if="q.type === 'rating'">
                                                <div class="rating-stars d-flex flex-wrap gap-2 p-3 border-2 rounded-xl bg-white shadow-sm justify-content-center" x-data="{ localRating: 0 }" x-init="localRating = responses[q.label] || 0">
                                                    <input type="hidden" :name="'field_' + q.id" x-model="responses[q.label]" :required="q.required">
                                                    <template x-for="i in 10">
                                                        <svg xmlns="http://www.w3.org/2000/svg" 
                                                             width="32" height="32" 
                                                             viewBox="0 0 24 24" 
                                                             class="cursor-pointer transition-all duration-200"
                                                             :class="i <= (localRating || responses[q.label] || 0) ? 'text-warning fill-warning' : 'text-gray-300'"
                                                             @click="responses[q.label] = i; localRating = i"
                                                             @mouseenter="localRating = i"
                                                             @mouseleave="localRating = responses[q.label]">
                                                            <path d="M12 1.7l3.09 6.26 6.91 1-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1L12 1.7z"/>
                                                        </svg>
                                                    </template>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>

                                <div class="d-flex flex-column flex-md-row gap-3 mt-5">
                                    <button type="button" class="btn btn-outline-secondary btn-lg flex-1 py-3 rounded-xl font-bold h-12" @click="prev()">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-2"><path d="m15 18-6-6 6-6"/></svg>
                                        Back
                                    </button>
                                    
                                    <template x-if="!isLastPage()">
                                        <button type="button" class="btn btn-primary btn-lg flex-1 py-3 rounded-xl font-bold shadow-lg h-12" @click="next()">
                                            Next
                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2"><path d="m9 18 6-6-6-6"/></svg>
                                        </button>
                                    </template>

                                    <template x-if="isLastPage()">
                                        <button type="submit" class="btn btn-primary btn-lg flex-1 py-3 rounded-xl font-bold shadow-lg h-12" :disabled="isSubmitting">
                                            <template x-if="!isSubmitting">
                                                <span>Complete Survey
                                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="ms-2"><path d="M20 6 9 17l-5-5"/></svg></span>
                                            </template>
                                            <template x-if="isSubmitting">
                                                <span>Submitting...
                                                <span class="spinner-border spinner-border-sm ms-2" role="status"></span></span>
                                            </template>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </form>
        </div>
    </div>

    <!-- Search Modal -->
    <template x-if="isSearchOpen">
        <div x-cloak class="fixed-inset d-flex align-items-center justify-content-center p-3" style="background: rgba(0,0,0,0.85); position: fixed; top: 0; left: 0; right: 0; bottom: 0; z-index: 9999;">
            <div class="card shadow-2xl border-0 rounded-2xl w-100 max-w-lg bg-white overflow-hidden" @click.stop="" @mousedown.away="closeSearch()" style="background-color: #ffffff !important;">
                <div class="card-header border-0 p-4 d-flex justify-content-between align-items-center" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0 !important;">
                    <h5 class="mb-0 text-primary" x-text="activeSearchQ ? activeSearchQ.label : 'Search'" style="color: #0f172a !important; font-weight: 700;"></h5>
                    <button type="button" @click="closeSearch()" class="btn-close"></button>
                </div>
                <div class="card-body p-4 pt-0">
                    <div class="mt-4 mb-4">
                        <input type="text" 
                               x-model="searchQuery" 
                               class="form-control form-control-lg rounded-xl border-2" 
                               placeholder="Type to search..."
                               style="color: #0f172a !important; background-color: #ffffff !important; border-color: #cbd5e1 !important; height: 3.5rem;"
                               @keydown.escape="closeSearch()"
                               x-init="$nextTick(() => $el.focus())">
                    </div>
                    
                    <div class="options-scroll-container" style="max-height: 400px; overflow-y: auto; padding-right: 5px;">
                        <template x-for="(opt, oIdx) in getFilteredOptions()" :key="oIdx">
                            <div @click="selectOption(opt)" class="p-3 mb-2 rounded-xl border-2 cursor-pointer transition-all d-flex justify-content-between align-items-center" 
                                 style="border: 2px solid #e2e8f0; color: #334155 !important; background-color: #ffffff !important;">
                                <span x-text="opt" style="font-weight: 500;"></span>
                                <template x-if="activeSearchQ && (activeSearchQ.multiple ? (responses[activeSearchQ.label] || []).includes(opt) : responses[activeSearchQ.label] === opt)">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 5 12"/></svg>
                                </template>
                            </div>
                        </template>
                        <template x-if="getFilteredOptions().length === 0">
                            <div class="text-center py-5 text-muted">
                                No matching options found
                            </div>
                        </template>
                    </div>
                </div>
                <div class="card-footer p-3 bg-light border-0 text-end">
                    <button type="button" @click="closeSearch()" class="btn btn-secondary px-4 rounded-xl">Close</button>
                </div>
            </div>
        </div>
    </template>
</div>

<style>
    [x-cloak] { display: none !important; }
    .popup-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 9999;
        background: rgba(0,0,0,0.85);
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1rem;
    }
    .transition-all { transition: all 0.2s ease; }
    .cursor-pointer { cursor: pointer; }
    .custom-option input:checked + label {
        border-color: var(--brand);
        background-color: var(--brand-soft);
        color: var(--brand);
        font-weight: 700;
        box-shadow: 0 0 0 4px var(--brand-soft);
    }
    .custom-option label:hover {
        border-color: var(--brand);
        background-color: var(--brand-soft);
    }
    .rounded-xl { border-radius: 1rem; }
    .rounded-2xl { border-radius: 1.5rem; }
    .border-2 { border-width: 2px !important; }
    .ring-blue-200:focus { border-color: var(--brand); box-shadow: 0 0 0 4px var(--brand-soft); }
    .options-scroll-container::-webkit-scrollbar {
        width: 6px;
    }
    .options-scroll-container::-webkit-scrollbar-track {
        background: transparent;
    }
    .options-scroll-container::-webkit-scrollbar-thumb {
        background: var(--border);
        border-radius: 10px;
    }
    [data-theme="dark"] .options-scroll-container::-webkit-scrollbar-thumb {
        background: var(--primary-light);
    }
</style>
<?php if ($type === 'sentiment'): ?>
<script>
(function() {
    var ua = navigator.userAgent;
    function getBrowser() {
        if (ua.indexOf('Edg/') > -1) return 'Microsoft Edge';
        if (ua.indexOf('OPR/') > -1 || ua.indexOf('Opera') > -1) return 'Opera';
        if (ua.indexOf('Chrome') > -1) return 'Google Chrome';
        if (ua.indexOf('Safari') > -1 && ua.indexOf('Chrome') === -1) return 'Safari';
        if (ua.indexOf('Firefox') > -1) return 'Firefox';
        if (ua.indexOf('MSIE') > -1 || ua.indexOf('Trident/') > -1) return 'Internet Explorer';
        return 'Unknown';
    }
    function getOS() {
        if (ua.indexOf('Windows NT 10') > -1) return 'Windows 10/11';
        if (ua.indexOf('Windows NT 6.3') > -1) return 'Windows 8.1';
        if (ua.indexOf('Windows NT 6.2') > -1) return 'Windows 8';
        if (ua.indexOf('Windows NT 6.1') > -1) return 'Windows 7';
        if (ua.indexOf('Windows') > -1) return 'Windows';
        if (ua.indexOf('Mac OS X') > -1) return 'macOS';
        if (ua.indexOf('Android') > -1) return 'Android';
        if (ua.indexOf('iPhone') > -1 || ua.indexOf('iPad') > -1) return 'iOS';
        if (ua.indexOf('Linux') > -1) return 'Linux';
        return 'Unknown';
    }
    function getDevice() {
        if (/Mobi|Android.*Mobile|iPhone|iPod/.test(ua)) return 'Mobile';
        if (/iPad|Android(?!.*Mobile)|Tablet/.test(ua)) return 'Tablet';
        return 'Desktop';
    }
    var s = function(id, val) { var el = document.getElementById(id); if (el) el.value = val; };
    s('_track_browser', getBrowser() + ' (' + (ua.match(/(Chrome|Firefox|Safari|Edg|OPR|MSIE|rv:)[\s\/]?([\d.]+)/)?.[0] || '') + ')');
    s('_track_os', getOS());
    s('_track_device', getDevice());
    s('_track_screen', screen.width + 'x' + screen.height + ' (viewport: ' + window.innerWidth + 'x' + window.innerHeight + ')');
    s('_track_language', navigator.language || navigator.userLanguage || 'Unknown');
    s('_track_timezone', Intl.DateTimeFormat().resolvedOptions().timeZone || 'Unknown');
    s('_track_referrer', document.referrer || 'Direct');
    s('_track_platform', navigator.platform || 'Unknown');
    var conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    s('_track_connection', conn ? (conn.effectiveType || 'Unknown') + (conn.downlink ? ' (' + conn.downlink + ' Mbps)' : '') : 'Unknown');
})();
</script>
<?php endif; ?>
</body>
</html>