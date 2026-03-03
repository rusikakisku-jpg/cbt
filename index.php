<?php
ob_start(); // ✅ FIX: Output buffering - allows header() redirects from included files
// index.php (Professional Dashboard with Advanced Graphs, Date Picker & Auto-Refresh)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

require_login();

if (!isset($_SESSION['last_regen']) || time() - $_SESSION['last_regen'] > 1800) {
    session_regenerate_id(true);
    $_SESSION['last_regen'] = time();
}

$name = $_SESSION['name'] ?? $_SESSION['email'] ?? 'User';
$role = strtolower($_SESSION['role'] ?? 'user');

$is_super_admin = ($role === 'super_admin');
$is_admin = ($role === 'admin' || $is_super_admin);
$is_editor = ($is_admin || $role === 'editor');
$is_user = !$is_admin && !$is_editor;

$page = $_GET['page'] ?? 'home';

/* ---------------- DATE FILTER LOGIC ---------------- */
$filter_date = $_GET['date'] ?? date('Y-m-d'); 

/* ---------------- FETCH STATS FOR GRAPHS & CARDS ---------------- */
$today_valid_count = 0;
$today_invalid_count = 0;
$ssc_stats = ['direct' => 0, 'slug' => 0];
$user_rank_stats = ['direct' => 0, 'slug' => 0];

$hourly_labels = [];
$hourly_data = [];
$monthly_labels = [];
$curr_month_data = [];
$prev_month_data = [];

if ($page === 'home') {
    try {
        // 1. URL Counts
        $stmt_valid = $pdo->prepare("SELECT COUNT(*) FROM valid_answerkey_urls WHERE DATE(created_at) = ?");
        $stmt_valid->execute([$filter_date]);
        $today_valid_count = $stmt_valid->fetchColumn();

        $stmt_invalid = $pdo->prepare("SELECT COUNT(*) FROM invalid_answerkey_urls WHERE DATE(created_at) = ?");
        $stmt_invalid->execute([$filter_date]);
        $today_invalid_count = $stmt_invalid->fetchColumn();

        // 2. cbexams.com Stats
        $stmt_ssc = $pdo->prepare("SELECT SUM(CASE WHEN exam_slug = 'direct' THEN 1 ELSE 0 END) AS direct_count, SUM(CASE WHEN exam_slug != 'direct' THEN 1 ELSE 0 END) AS slug_count FROM ssc_cbe_users_ranks WHERE DATE(created_at) = ?");
        $stmt_ssc->execute([$filter_date]);
        $ssc_data = $stmt_ssc->fetch(PDO::FETCH_ASSOC);
        $ssc_stats['direct'] = $ssc_data['direct_count'] ?? 0;
        $ssc_stats['slug'] = $ssc_data['slug_count'] ?? 0;

        // 3. digialm.com Stats
        $stmt_ur = $pdo->prepare("SELECT SUM(CASE WHEN exam_slug = 'direct' THEN 1 ELSE 0 END) AS direct_count, SUM(CASE WHEN exam_slug != 'direct' THEN 1 ELSE 0 END) AS slug_count FROM user_ranks WHERE DATE(created_at) = ?");
        $stmt_ur->execute([$filter_date]);
        $ur_data = $stmt_ur->fetch(PDO::FETCH_ASSOC);
        $user_rank_stats['direct'] = $ur_data['direct_count'] ?? 0;
        $user_rank_stats['slug'] = $ur_data['slug_count'] ?? 0;

        // Hourly Graph Data
        for ($h = 0; $h < 24; $h++) {
            $hourly_labels[] = sprintf("%02d:00", $h);
            $stmt_h = $pdo->prepare("SELECT COUNT(*) FROM valid_answerkey_urls WHERE DATE(created_at) = ? AND HOUR(created_at) = ?");
            $stmt_h->execute([$filter_date, $h]);
            $hourly_data[] = (int)$stmt_h->fetchColumn();
        }

        // Monthly Graph Data
        for ($d = 1; $d <= 31; $d++) {
            $monthly_labels[] = $d;
            $stmt_cm = $pdo->prepare("SELECT COUNT(*) FROM valid_answerkey_urls WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE()) AND DAY(created_at) = ?");
            $stmt_cm->execute([$d]);
            $curr_month_data[] = (int)$stmt_cm->fetchColumn();

            $stmt_pm = $pdo->prepare("SELECT COUNT(*) FROM valid_answerkey_urls WHERE MONTH(created_at) = MONTH(CURRENT_DATE() - INTERVAL 1 MONTH) AND YEAR(created_at) = YEAR(CURRENT_DATE() - INTERVAL 1 MONTH) AND DAY(created_at) = ?");
            $stmt_pm->execute([$d]);
            $prev_month_data[] = (int)$stmt_pm->fetchColumn();
        }

    } catch (PDOException $e) {
        error_log("Dashboard Error: " . $e->getMessage());
    }
}

if ($page === 'delete_user' && isset($_GET['id']) && $is_admin) {
    $id = (int)$_GET['id'];
    if ($id > 0 && $id !== $_SESSION['user_id']) {
        try {
            $checkStmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
            $checkStmt->execute([$id]);
            $targetUser = $checkStmt->fetch();
            if ($targetUser && $targetUser['role'] === 'super_admin') {
                $_SESSION['message'] = "Super Admin ko delete nahi kiya ja sakta!";
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$id]);
                $_SESSION['message'] = "User successfully deleted!";
            }
        } catch (PDOException $e) { error_log($e->getMessage()); }
    }
    header("Location: /?page=all_user"); exit;
}

$allowed_pages = [
    'home' => 'home', 'add_exam' => '/pages/add_exam.php', 'exam_list' => '/pages/exam_list.php', 'edit_exam' => '/pages/edit_exam.php',
    'add_language' => '/pages/add_language.php', 'all_language' => '/pages/language_list.php', 'add_location' => '/pages/add_location.php',
    'add_location_type' => '/pages/add_location_type.php', 'all_location' => '/pages/location_list.php', 'add_blogs' => '/pages/add_blog.php',
    'all_blogs' => '/pages/all_blog.php', 'edit_blog' => '/pages/edit_blog.php', 'add_user' => '/pages/add_user.php',
    'all_user' => '/pages/all_user.php', 'setting' => '/pages/setting.php', 'edit_user' => '/pages/edit_user.php',
];

$include_file = null;
if (isset($allowed_pages[$page]) && $allowed_pages[$page] !== 'home') {
    $path = __DIR__ . $allowed_pages[$page];
    if (file_exists($path)) { $include_file = $path; }
}

function is_active($p, $current) { return $p === $current ? 'active' : ''; }
function parent_open($children, $current) { return in_array($current, $children) ? 'open active' : ''; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Dashboard - News App</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.0.0"></script>

<style>
:root {
    --bg: #0f172a; --card: #1e293b; --panel: #111827; --muted: #94a3b8;
    --accent: #6366f1; --accent-soft: rgba(99, 102, 241, 0.15);
    --border: rgba(255, 255, 255, 0.08); --header-h: 70px;
}
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
body { background: var(--bg); color: #f8fafc; min-height: 100vh; overflow-x: hidden; }

.header { display: flex; align-items: center; justify-content: space-between; padding: 0 24px; height: var(--header-h); background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(12px); border-bottom: 1px solid var(--border); position: fixed; top: 0; left: 0; right: 0; z-index: 1001; }
.logo-text { font-weight: 700; font-size: 1.25rem; background: linear-gradient(to right, #818cf8, #c084fc); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
.role-badge { background: var(--accent-soft); color: #818cf8; padding: 4px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; border: 1px solid rgba(99, 102, 241, 0.3); }

.app { display: flex; margin-top: var(--header-h); min-height: calc(100vh - var(--header-h)); }
.sidebar { background: var(--panel); border-right: 1px solid var(--border); width: 260px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); position: fixed; top: var(--header-h); bottom: 0; z-index: 1000; overflow-y: auto; overflow-x: hidden; }
.collapsed .sidebar { width: 80px; }
.collapsed .sidebar .label, .collapsed .sidebar .chev, .collapsed .sidebar .user-info { opacity: 0; visibility: hidden; width: 0; display: none; }

.menu { padding: 16px 12px; }
.nav-item { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 10px; color: var(--muted); text-decoration: none; margin-bottom: 4px; transition: 0.2s; font-weight: 500; cursor: pointer; }
.nav-item:hover { background: rgba(255,255,255,0.04); color: #fff; }
.nav-item.active { background: var(--accent); color: #fff; box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3); }
.sub-menu { padding-left: 12px; display: none; margin: 4px 0 8px 0; }
.sub-menu.open { display: block; }
.sub-item { padding: 10px 14px; border-radius: 8px; color: var(--muted); text-decoration: none; display: flex; align-items: center; gap: 10px; font-size: 0.9rem; transition: 0.2s; }
.sub-item.active { color: #fff; font-weight: 700; background: rgba(255,255,255,0.08); }

.content { flex: 1; padding: 24px; transition: all 0.3s; margin-left: 260px; width: 100%; }
.collapsed .content { margin-left: 80px; }
.content-inner { background: var(--card); border-radius: 16px; padding: 24px; border: 1px solid var(--border); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.3); }

.top-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 24px; }
.stat-card { background: rgba(255, 255, 255, 0.03); border: 1px solid var(--border); border-radius: 12px; padding: 20px; transition: 0.3s; }
.stat-label { color: var(--muted); font-size: 0.75rem; text-transform: uppercase; font-weight: 600; margin-bottom: 8px; display: block;}
.stat-value { font-size: 1.6rem; font-weight: 700; display: block;}
.stat-subtext { font-size: 0.7rem; color: var(--muted); margin-top: 8px; display: block; border-top: 1px solid var(--border); padding-top: 8px; }

.date-picker-box { background: linear-gradient(135deg, #312e81 0%, #1e1b4b 100%); padding: 20px; border-radius: 12px; border: 1px solid var(--accent); margin-bottom: 25px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 15px; }
.date-filter { background: #ffffff; border: none; color: #0f172a; padding: 10px 15px; border-radius: 8px; font-weight: 600; cursor: pointer; }

.graph-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(450px, 1fr)); gap: 24px; margin-top: 24px; }
.graph-card { background: #111827; border: 1px solid var(--border); padding: 20px; border-radius: 16px; }

.sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); backdrop-filter: blur(4px); z-index: 999; }

@media (max-width: 992px) {
    .sidebar { left: -100%; } .content { margin-left: 0 !important; }
    .app.mobile-open .sidebar { left: 0; width: 280px; }
    .app.mobile-open .sidebar-overlay { display: block; }
    .graph-grid { grid-template-columns: 1fr; }
}
</style>
</head>
<body>

<div class="header">
    <div class="header-left">
        <button id="sidebarToggle" style="background:transparent; border:none; color:#fff; font-size:1.4rem; cursor:pointer;">☰</button>
        <span class="logo-text">CBTRANK PANEL</span>
    </div>
    <div class="header-right">
        <span class="name-label">Hi, <strong><?= htmlspecialchars($name) ?></strong></span>
        <span class="role-badge"><?= strtoupper($role) ?></span>
        <a href="logout.php" style="background:#ef4444; color:white; padding:8px 16px; border-radius:8px; text-decoration:none; font-size:0.85rem; font-weight:600;">Logout</a>
    </div>
</div>

<div id="appRoot" class="app">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <aside class="sidebar">
        <nav class="menu">
            <div class="user-info" style="padding: 0 14px 20px; border-bottom: 1px solid var(--border); margin-bottom: 16px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="width: 40px; height: 40px; background: var(--accent); border-radius: 8px; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #fff;">
                        <?= strtoupper(mb_substr($name,0,1)) ?>
                    </div>
                    <div class="label">
                        <p style="font-size: 0.9rem; font-weight: 600;"><?= htmlspecialchars($name) ?></p>
                        <p style="font-size: 0.7rem; color: var(--muted);"><?= ucfirst($role) ?></p>
                    </div>
                </div>
            </div>

            <a href="/?page=home" class="nav-item <?= is_active('home', $page) ?>">🏠 <span class="label">Dashboard</span></a>

            <?php if ($is_super_admin || $is_editor): ?>
            <div class="nav-item has-children <?= parent_open(['add_exam','exam_list','edit_exam'], $page) ?>" data-target="exams-sub">📝 <span class="label">Exams</span> <span class="chev" style="margin-left:auto;">▾</span></div>
            <div id="exams-sub" class="sub-menu <?= in_array($page, ['add_exam','exam_list','edit_exam']) ? 'open' : '' ?>">
                <a href="/?page=add_exam" class="sub-item <?= is_active('add_exam', $page) ?>">Add New Exam</a>
                <a href="/?page=exam_list" class="sub-item <?= is_active('exam_list', $page) ?>">Manage Exams</a>
            </div>

            <div class="nav-item has-children" data-target="tools-sub">🛠️ <span class="label">Quick Tools</span> <span class="chev" style="margin-left:auto;">▾</span></div>
            <div id="tools-sub" class="sub-menu">
                <a href="https://setup.cbtrank.com/latest1.php" target="_blank" class="sub-item">🔗 URL Fetch</a>
                <a href="https://questionstore.quickgift.in/" target="_blank" class="sub-item">📦 Question Store</a>
                <a href="https://questionstore.quickgift.in/display.php" target="_blank" class="sub-item">🖥️ Display Question</a>
            </div>

            <div class="nav-item has-children <?= parent_open(['add_blogs','all_blogs','edit_blog'], $page) ?>" data-target="blog-sub">📰 <span class="label">Blogs</span> <span class="chev" style="margin-left:auto;">▾</span></div>
            <div id="blog-sub" class="sub-menu <?= in_array($page, ['add_blogs','all_blogs','edit_blog']) ? 'open' : '' ?>">
                <a href="/?page=add_blogs" class="sub-item <?= is_active('add_blogs', $page) ?>">Write Article</a>
                <a href="/?page=all_blogs" class="sub-item <?= is_active('all_blogs', $page) ?>">All Articles</a>
            </div>
            <div class="nav-item has-children <?= parent_open(['add_language','all_language'], $page) ?>" data-target="lang-sub">🌐 <span class="label">Language</span> <span class="chev" style="margin-left:auto;">▾</span></div>
            <div id="lang-sub" class="sub-menu <?= in_array($page, ['add_language','all_language']) ? 'open' : '' ?>">
                <a href="/?page=add_language" class="sub-item <?= is_active('add_language', $page) ?>">Add Language</a>
                <a href="/?page=all_language" class="sub-item <?= is_active('all_language', $page) ?>">All Languages</a>
            </div>
            <div class="nav-item has-children <?= parent_open(['add_location','add_location_type','all_location'], $page) ?>" data-target="loc-sub">📍 <span class="label">Location</span> <span class="chev" style="margin-left:auto;">▾</span></div>
            <div id="loc-sub" class="sub-menu <?= in_array($page, ['add_location','add_location_type','all_location']) ? 'open' : '' ?>">
                <a href="/?page=add_location" class="sub-item <?= is_active('add_location', $page) ?>">New Location</a>
                <a href="/?page=add_location_type" class="sub-item <?= is_active('add_location_type', $page) ?>">Location Types</a>
                <a href="/?page=all_location" class="sub-item <?= is_active('all_location', $page) ?>">Manage All</a>
            </div>
            <?php endif; ?>

            <?php if ($is_admin): ?>
            <div class="nav-item has-children <?= parent_open(['add_user','all_user','edit_user'], $page) ?>" data-target="user-sub">👥 <span class="label">Users</span> <span class="chev" style="margin-left:auto;">▾</span></div>
            <div id="user-sub" class="sub-menu <?= in_array($page, ['add_user','all_user','edit_user']) ? 'open' : '' ?>">
                <a href="/?page=add_user" class="sub-item <?= is_active('add_user', $page) ?>">Create User</a>
                <a href="/?page=all_user" class="sub-item <?= is_active('all_user', $page) ?>">User Directory</a>
            </div>
            <a href="/?page=setting" class="nav-item <?= is_active('setting', $page) ?>">⚙️ <span class="label">Settings</span></a>
            <?php endif; ?>
        </nav>
    </aside>

    <main class="content">
        <div class="content-inner">
            <?php if ($include_file) { include $include_file; } else { ?>
                <h1 style="font-size: 1.75rem; margin-bottom: 8px;">Dashboard Overview</h1>
                <p style="color: var(--muted); margin-bottom: 25px;">Real-time analysis of your rank system.</p>
                
                <div class="date-picker-box">
                    <div style="display:flex; align-items:center; gap:10px;">
                        <span style="font-size: 1.5rem;">📅</span>
                        <div>
                            <h4 style="margin:0; font-size:1.1rem;">Data Analysis Filter</h4>
                            <p style="margin:0; font-size:0.8rem; color: #cbd5e1;">Viewing data for <?= date('d M, Y', strtotime($filter_date)) ?></p>
                        </div>
                    </div>
                    <form id="dateFilterForm" method="GET">
                        <input type="hidden" name="page" value="home">
                        <input type="date" name="date" class="date-filter" max="<?= date('Y-m-d') ?>" value="<?= $filter_date ?>" onchange="this.form.submit()">
                    </form>
                </div>

                <div class="top-cards">
                    <div class="stat-card" style="border-left: 4px solid #10b981;"><span class="stat-label">Valid URLs</span><span class="stat-value" style="color: #10b981;"><?= number_format($today_valid_count) ?></span></div>
                    <div class="stat-card" style="border-left: 4px solid #ef4444;"><span class="stat-label">Invalid URLs</span><span class="stat-value" style="color: #ef4444;"><?= number_format($today_invalid_count) ?></span></div>
                    <div class="stat-card" style="border-left: 4px solid #818cf8;"><span class="stat-label">cbexams.com</span><span class="stat-value" style="color: #818cf8;"><?= number_format($ssc_stats['direct'] + $ssc_stats['slug']) ?></span><span class="stat-subtext">Direct: <?= $ssc_stats['direct'] ?> | Slug: <?= $ssc_stats['slug'] ?></span></div>
                    <div class="stat-card" style="border-left: 4px solid #c084fc;"><span class="stat-label">digialm.com</span><span class="stat-value" style="color: #c084fc;"><?= number_format($user_rank_stats['direct'] + $user_rank_stats['slug']) ?></span><span class="stat-subtext">Direct: <?= $user_rank_stats['direct'] ?> | Slug: <?= $user_rank_stats['slug'] ?></span></div>
                </div>

                <div class="graph-grid">
                    <div class="graph-card">
                        <h4 style="margin-bottom:20px; font-size:0.9rem; color:var(--muted);">HOURLY USER ACTIVITY (<?= date('d M', strtotime($filter_date)) ?>) - Total: <?= array_sum($hourly_data) ?></h4>
                        <canvas id="hourlyChart"></canvas>
                    </div>
                    <div class="graph-card">
                        <h4 style="margin-bottom:20px; font-size:0.9rem; color:var(--muted);">MONTHLY COMPARISON (DAILY DATA)</h4>
                        <canvas id="monthlyChart"></canvas>
                    </div>
                </div>
            <?php } ?>
        </div>
    </main>
</div>

<script>
Chart.register(ChartDataLabels);

(function() {
    const appRoot = document.getElementById('appRoot');
    const toggleBtn = document.getElementById('sidebarToggle');
    const overlay = document.getElementById('sidebarOverlay');

    toggleBtn.addEventListener('click', () => {
        if (window.innerWidth <= 992) {
            appRoot.classList.toggle('mobile-open');
            overlay.style.display = appRoot.classList.contains('mobile-open') ? 'block' : 'none';
        } else {
            appRoot.classList.toggle('collapsed');
        }
    });

    document.querySelectorAll('.nav-item.has-children').forEach(item => {
        item.addEventListener('click', function() {
            if (appRoot.classList.contains('collapsed') && window.innerWidth > 992) return;
            const targetId = this.getAttribute('data-target');
            const target = document.getElementById(targetId);
            if(target) target.classList.toggle('open');
        });
    });

    <?php if ($page === 'home'): ?>
    // --- AUTO REFRESH LOGIC ---
    const selectedDate = "<?= $filter_date ?>";
    const todayStr = new Date().toISOString().split('T')[0];
    
    if(selectedDate === todayStr) {
        setTimeout(function() {
            window.location.reload();
        }, 30000); // 30 seconds
    }

    // --- HOURLY CHART ---
    new Chart(document.getElementById('hourlyChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($hourly_labels) ?>,
            datasets: [{
                label: 'URLs',
                data: <?= json_encode($hourly_data) ?>,
                borderColor: '#6366f1',
                backgroundColor: 'rgba(99, 102, 241, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: { 
            responsive: true,
            plugins: { 
                legend: { display: false },
                datalabels: {
                    align: 'top',
                    color: '#fff',
                    font: { size: 10, weight: 'bold' },
                    formatter: function(value) { return value > 0 ? value : ''; }
                }
            },
            scales: { 
                y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#94a3b8' } },
                x: { grid: { display: false }, ticks: { color: '#94a3b8' } }
            } 
        }
    });

    // --- MONTHLY CHART ---
    new Chart(document.getElementById('monthlyChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($monthly_labels) ?>,
            datasets: [
                { 
                    label: 'Current Month (Total: <?= array_sum($curr_month_data) ?>)', 
                    data: <?= json_encode($curr_month_data) ?>, 
                    backgroundColor: '#818cf8', 
                    borderRadius: 4 
                },
                { 
                    label: 'Previous Month (Total: <?= array_sum($prev_month_data) ?>)', 
                    data: <?= json_encode($prev_month_data) ?>, 
                    backgroundColor: 'rgba(255, 159, 64, 0.4)', 
                    borderColor: 'rgba(255, 159, 64, 1)',
                    borderWidth: 1,
                    borderRadius: 4 
                }
            ]
        },
        options: { 
            responsive: true, 
            plugins: { 
                legend: { labels: { color: '#94a3b8' } },
                datalabels: {
                    anchor: 'end',
                    align: 'top',
                    color: '#94a3b8',
                    font: { size: 9 },
                    formatter: function(value) { return value > 5 ? value : ''; }
                }
            },
            scales: { 
                y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#94a3b8' } },
                x: { grid: { display: false }, ticks: { color: '#94a3b8' } }
            } 
        }
    });
    <?php endif; ?>
})();
</script>
</body>
</html>
<?php ob_end_flush(); // ✅ FIX: Flush buffered output to browser ?>