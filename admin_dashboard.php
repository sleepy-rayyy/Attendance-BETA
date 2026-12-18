<?php
ob_start();
require_once 'db_connect.php';

// ==============================================================================
// 1. AJAX ENDPOINT: LIVE DASHBOARD POLLING & AUTO-ABSENT WORKER (IRREGULAR-SAFE)
// ==============================================================================
if (isset($_POST['ajax_live_stats'])) {
    ob_clean();
    header('Content-Type: application/json');
    
    $tz = new DateTimeZone('Asia/Manila');
    $dt = new DateTime('now', $tz);
    $current_date = $dt->format('Y-m-d');
    $current_time = $dt->format('H:i:s');
    
    // -------------------------------------------------------------------------
    // SMART BACKGROUND WORKER: AUTO-ABSENT EXPIRED SESSIONS (Skips Irregulars Not Enrolled)
    // -------------------------------------------------------------------------
    try {
        $stmt_expired = $pdo->prepare("SELECT * FROM attendance_sessions WHERE session_token IS NOT NULL AND session_date = ? AND end_time <= ? AND deleted_at IS NULL");
        $stmt_expired->execute([$current_date, $current_time]);
        $expired_sessions = $stmt_expired->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($expired_sessions) > 0) {
            $insert_absent_stmt = $pdo->prepare("
                INSERT INTO attendance (student_id, semester, subject, term, attendance_status, attendance_date, time_marked)
                SELECT s.id, ?, ?, ?, 'Absent', ?, ?
                FROM students s
                WHERE s.deleted_at IS NULL 
                  AND (s.account_status IS NULL OR s.account_status != 'Inactive')
                  AND (
                      s.student_type = 'Regular' 
                      OR s.student_type IS NULL 
                      OR EXISTS (SELECT 1 FROM student_subjects ss WHERE ss.student_id = s.id AND ss.subject_code = ?)
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM attendance a 
                      WHERE a.student_id = s.id 
                        AND a.semester = ? 
                        AND a.subject = ? 
                        AND a.term = ? 
                        AND a.attendance_date = ?
                  )
            ");
            
            foreach ($expired_sessions as $session) {
                $exact_cutoff_time = $session['session_date'] . ' ' . $session['end_time'];
                $insert_absent_stmt->execute([
                    $session['semester'], $session['subject'], $session['term'], $current_date, $exact_cutoff_time,
                    $session['subject'],
                    $session['semester'], $session['subject'], $session['term'], $current_date
                ]);
                // Lock session token so manually cleared remarks won't be overwritten
                $pdo->prepare("UPDATE attendance_sessions SET session_token = NULL WHERE id = ?")->execute([$session['id']]);
            }
        }
    } catch (Throwable $e) {
        // Silently catch so the live dashboard polling never breaks
    }
    // -------------------------------------------------------------------------

    $ajax_date = $_POST['date'];
    $ajax_sub = $_POST['subject'];
    $ajax_sem = $pdo->query("SELECT semester_name FROM semesters WHERE is_active = 1")->fetchColumn();
    $filter_q = "WHERE attendance_date = ? AND semester = ?";
    $params = [$ajax_date, $ajax_sem];
    
    if ($ajax_sub !== 'All') {
        $filter_q .= " AND subject = ?";
        $params[] = $ajax_sub;
    }
    
    $p_count = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_q AND attendance_status = 'Present'");
    $p_count->execute($params); $pres = (int)$p_count->fetchColumn();

    $l_count = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_q AND attendance_status = 'Late'");
    $l_count->execute($params); $late = (int)$l_count->fetchColumn();
    
    $a_count = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_q AND attendance_status = 'Absent'");
    $a_count->execute($params); $abs = (int)$a_count->fetchColumn();
    
    $e_count = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_q AND attendance_status = 'Excuse'");
    $e_count->execute($params); $exc = (int)$e_count->fetchColumn();
    
    $tot = $pres + $late + $abs + $exc;
    $rate = $tot > 0 ? round((($pres + $late) / $tot) * 100, 1) : 0;
    
    echo json_encode([
        'present' => $pres,
        'late'    => $late,
        'absent'  => $abs,
        'excuse'  => $exc,
        'rate'    => $rate
    ]);
    exit();
}
// ==============================================================================

include 'header.php';
if (!isset($_SESSION['admin_id'])) { header("Location: index.php"); exit(); }

$tz = new DateTimeZone('Asia/Manila');
$dt = new DateTime('now', $tz);
$current_date = $dt->format('Y-m-d');
$current_time = $dt->format('H:i:s');

$dt_past = clone $dt;
$five_mins_ago = $dt_past->modify('-5 minutes')->format('Y-m-d H:i:s');

$active_semester = $pdo->query("SELECT semester_name FROM semesters WHERE is_active = 1")->fetchColumn();
$active_term = $pdo->query("SELECT term_name FROM term_settings WHERE is_active = 1")->fetchColumn();

// ==============================================================================
// 2. SMART FILTER LOGIC (Date-Linked Subject Fetching)
// ==============================================================================
$selected_date = $_GET['date'] ?? $current_date; 
$selected_subject = $_GET['subject'] ?? 'All';

$stmt_active_today = $pdo->prepare("
    SELECT subject FROM attendance_sessions WHERE session_date = ? AND deleted_at IS NULL
    UNION
    SELECT subject FROM attendance WHERE attendance_date = ?
    ORDER BY subject ASC
");
$stmt_active_today->execute([$selected_date, $selected_date]);
$active_subjects_today = $stmt_active_today->fetchAll(PDO::FETCH_COLUMN);

// 3. Prepare Analytics Queries for Initial Page Load
$filter_query = "WHERE attendance_date = ? AND semester = ?";
$params = [$selected_date, $active_semester];

if ($selected_subject !== 'All' && in_array($selected_subject, $active_subjects_today)) {
    $filter_query .= " AND subject = ?";
    $params[] = $selected_subject;
}

$total_students = (int)$pdo->query("SELECT COUNT(*) FROM students WHERE deleted_at IS NULL")->fetchColumn();

$stmt_p = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_query AND attendance_status = 'Present'");
$stmt_p->execute($params); $present_count = (int)$stmt_p->fetchColumn();

$stmt_l = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_query AND attendance_status = 'Late'");
$stmt_l->execute($params); $late_count = (int)$stmt_l->fetchColumn();

$stmt_a = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_query AND attendance_status = 'Absent'");
$stmt_a->execute($params); $absent_count = (int)$stmt_a->fetchColumn();

$stmt_e = $pdo->prepare("SELECT COUNT(*) FROM attendance $filter_query AND attendance_status = 'Excuse'");
$stmt_e->execute($params); $excuse_count = (int)$stmt_e->fetchColumn();

$total_filtered = $present_count + $late_count + $absent_count + $excuse_count;
$percent_rate = $total_filtered > 0 ? round((($present_count + $late_count) / $total_filtered) * 100, 1) : 0;
$display_date = ($selected_date === $current_date) ? "Today" : date('M d, Y', strtotime($selected_date));

// ==============================================================================
// 4. SMART LIVE ACTIVITY CHECKER
// ==============================================================================
$stmt_active = $pdo->prepare("SELECT COUNT(*) FROM attendance_sessions WHERE deleted_at IS NULL AND session_date = ? AND end_time >= ?");
$stmt_active->execute([$current_date, $current_time]);
$has_open_session = $stmt_active->fetchColumn() > 0;

$stmt_recent = $pdo->prepare("SELECT COUNT(*) FROM attendance WHERE attendance_date = ? AND time_marked >= ?");
$stmt_recent->execute([$current_date, $five_mins_ago]);
$has_recent_activity = $stmt_recent->fetchColumn() > 0;

$is_system_live = ($has_open_session || $has_recent_activity);
?>

<style>
    @keyframes pulse-ring {
        0% { transform: scale(0.8); box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(220, 53, 69, 0); }
        100% { transform: scale(0.8); box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
    }
    .animate-pulse { animation: pulse-ring 2s infinite; }
    .live-tick { transition: all 0.3s ease; }
    .live-tick.updated { color: var(--primary-blue) !important; transform: scale(1.1); }
</style>

<div class="container-fluid px-4 mb-5">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mt-4 mb-4">
        <div>
            <h2 class="mb-0 fw-bold text-main">Welcome, <?= htmlspecialchars($_SESSION['admin_name']) ?></h2>
            <div class="d-inline-block mt-2 px-3 py-1 bg-dark text-white rounded shadow-sm fw-bold border border-secondary">
                <i class="fas fa-calendar-check text-warning me-2"></i> Current: <?= htmlspecialchars($active_semester) ?> | <?= htmlspecialchars($active_term) ?>
            </div>
            <span class="ms-2 badge rounded-pill <?= $is_system_live ? 'bg-danger animate-pulse' : 'bg-secondary' ?>" id="systemStatusBadge">
                <?= $is_system_live ? '<i class="fas fa-satellite-dish me-1"></i> System LIVE' : 'System Idle' ?>
            </span>
        </div>
        
        <form method="GET" class="d-flex align-items-center flex-wrap gap-2 mt-3 mt-md-0 shadow-sm rounded p-2 border dashboard-card" style="background-color: var(--bg-card); border-color: var(--border-light);">
            <label class="fw-bold text-muted mb-0 me-1"><i class="fas fa-filter"></i> Filter:</label>
            <input type="date" name="date" id="filterDate" class="form-control form-control-sm w-auto cursor-pointer shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" value="<?= htmlspecialchars($selected_date) ?>" onchange="this.form.submit()">
            
            <select name="subject" id="filterSubject" class="form-select form-select-sm w-auto cursor-pointer shadow-none" style="background-color: var(--input-bg); color: var(--text-main); border-color: var(--border-light);" onchange="this.form.submit()">
                <?php if(empty($active_subjects_today)): ?>
                    <option value="All" disabled selected>No subjects today</option>
                <?php else: ?>
                    <option value="All">All Subjects</option>
                    <?php foreach($active_subjects_today as $sub): ?>
                        <option value="<?= htmlspecialchars($sub) ?>" <?= $selected_subject === $sub ? 'selected' : '' ?>><?= htmlspecialchars($sub) ?></option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </form>
    </div>
    
    <!-- 6-COLUMN METRICS (ENROLLED, PRESENT, LATE, ABSENT, EXCUSE, RATE) -->
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4">
        <div class="col">
            <div class="card dashboard-card bg-card p-3 border-start border-4 border-secondary h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1" style="font-size: 0.78rem;">Enrolled Students</h6>
                        <h3 class="mb-0 fw-bold text-main"><?= $total_students ?></h3>
                    </div>
                    <i class="fas fa-users fa-2x text-secondary opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card dashboard-card bg-card p-3 border-start border-4 border-success h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1" style="font-size: 0.78rem;">Present (<?= $display_date ?>)</h6>
                        <h3 class="mb-0 fw-bold text-success live-tick" id="stat-present"><?= $present_count ?></h3>
                    </div>
                    <i class="fas fa-check-circle fa-2x text-success opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card dashboard-card bg-card p-3 h-100 shadow-sm" style="border-left: 4px solid #fd7e14;">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1" style="font-size: 0.78rem;">Late (<?= $display_date ?>)</h6>
                        <h3 class="mb-0 fw-bold live-tick" id="stat-late" style="color: #fd7e14;"><?= $late_count ?></h3>
                    </div>
                    <i class="fas fa-clock fa-2x opacity-50" style="color: #fd7e14;"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card dashboard-card bg-card p-3 border-start border-4 border-danger h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1" style="font-size: 0.78rem;">Absent (<?= $display_date ?>)</h6>
                        <h3 class="mb-0 fw-bold text-danger live-tick" id="stat-absent"><?= $absent_count ?></h3>
                    </div>
                    <i class="fas fa-times-circle fa-2x text-danger opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card dashboard-card bg-card p-3 border-start border-4 border-warning h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1" style="font-size: 0.78rem;">Excuse (<?= $display_date ?>)</h6>
                        <h3 class="mb-0 fw-bold text-warning live-tick" id="stat-excuse"><?= $excuse_count ?></h3>
                    </div>
                    <i class="fas fa-info-circle fa-2x text-warning opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card dashboard-card bg-card p-3 border-start border-4 border-primary h-100 shadow-sm">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-muted fw-bold mb-1" style="font-size: 0.78rem;">Attendance Rate</h6>
                        <h3 class="mb-0 fw-bold text-primary live-tick" id="stat-rate"><?= $percent_rate ?>%</h3>
                    </div>
                    <i class="fas fa-chart-line fa-2x text-primary opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card dashboard-card p-4 h-100 bg-card shadow-sm border-0">
                <h5 class="mb-3 text-main fw-bold"><i class="fas fa-chart-pie text-secondary me-2"></i> Attendance Split <span class="text-primary fs-6 fw-bold">(<?= htmlspecialchars($selected_subject) ?>)</span></h5>
                
                <div id="no-data-msg" class="d-flex align-items-center justify-content-center h-100 text-muted" style="<?= ($total_filtered > 0) ? 'display:none !important;' : '' ?>">
                    <p class="mb-0"><i class="fas fa-info-circle"></i> Waiting for live attendance records...</p>
                </div>
                
                <div id="chart-container" style="position: relative; height: 250px; width: 100%; <?= ($total_filtered == 0) ? 'display:none;' : '' ?>">
                    <canvas id="pieChart"></canvas>
                </div>
            </div>
        </div>
        
        <div class="col-lg-6">
            <div class="card dashboard-card p-4 h-100 bg-card shadow-sm border-0">
                <h5 class="mb-3 text-main fw-bold"><i class="fas fa-bolt text-warning me-2"></i> Quick Actions</h5>
                <div class="d-grid gap-3 mt-2">
                    <a href="manage_attendance.php" class="btn btn-primary btn-lg fw-bold shadow-sm"><i class="fas fa-clock me-2"></i> Manage Live Sessions</a>
                    <a href="manage_subjects.php" class="btn btn-info text-white btn-lg fw-bold shadow-sm"><i class="fas fa-cogs me-2"></i> Semester & Subjects Setup</a>
                    <a href="attendance_sheet.php" class="btn btn-success btn-lg fw-bold shadow-sm"><i class="fas fa-file-excel me-2"></i> Export Master Sheet</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- FLOATING LIVE HISTORY CHAT HEAD -->
<div id="attendanceHistoryBtn" class="bg-primary text-white shadow-lg d-flex justify-content-center align-items-center" 
     style="position: fixed; bottom: 30px; right: 30px; width: 65px; height: 65px; border-radius: 50%; z-index: 1050; font-size: 26px; cursor: pointer; transition: transform 0.2s;"
     data-bs-toggle="offcanvas" data-bs-target="#liveHistoryOffcanvas"
     onmouseover="this.style.transform='scale(1.1)'" onmouseout="this.style.transform='scale(1)'">
    <i class="fas fa-history"></i>
    
    <?php if($is_system_live): ?>
        <span class="position-absolute top-0 start-100 translate-middle p-2 bg-danger border border-light rounded-circle animate-pulse" title="System is LIVE">
            <span class="visually-hidden">Live Update</span>
        </span>
    <?php else: ?>
        <span class="position-absolute top-0 start-100 translate-middle p-2 bg-secondary border border-light rounded-circle" title="System is Idle">
            <span class="visually-hidden">Idle</span>
        </span>
    <?php endif; ?>
</div>

<!-- OFFCANVAS SIDEBAR FOR LIVE HISTORY -->
<div class="offcanvas offcanvas-end shadow" tabindex="-1" id="liveHistoryOffcanvas" aria-labelledby="liveHistoryLabel" style="width: 380px; background-color: var(--bg-card);">
    <div class="offcanvas-header bg-primary text-white border-0">
        <h5 class="offcanvas-title fw-bold" id="liveHistoryLabel"><i class="fas fa-bolt text-warning me-2"></i> Live Activity Feed</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    
    <div class="border-bottom p-2 px-3 shadow-sm z-1" style="background-color: var(--bg-main); border-color: var(--border-light) !important;">
        <select id="liveHistorySubjectFilter" class="form-select fw-bold text-primary shadow-none" style="background-color: var(--input-bg); border-color: var(--border-light);">
            <?php if(empty($active_subjects_today)): ?>
                <option value="All" disabled selected>No active subjects today</option>
            <?php else: ?>
                <option value="All">All Subjects (Live)</option>
                <?php foreach($active_subjects_today as $sub): ?>
                    <option value="<?= htmlspecialchars($sub) ?>"><?= htmlspecialchars($sub) ?></option>
                <?php endforeach; ?>
            <?php endif; ?>
        </select>
    </div>
    <div class="offcanvas-body" id="liveHistoryBody" style="overflow-y: auto; background-color: var(--bg-main);">
        <div class="text-center mt-5"><div class="spinner-border text-primary" role="status"></div></div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    let attendancePieChart;
    document.addEventListener('DOMContentLoaded', function() {
        const pieCtx = document.getElementById('pieChart').getContext('2d');
        const getLegendColor = () => document.documentElement.getAttribute('data-theme') === 'dark' ? '#e0e0e0' : '#212529';

        attendancePieChart = new Chart(pieCtx, {
            type: 'doughnut',
            data: {
                labels: ['Present', 'Late', 'Absent', 'Excuse'],
                datasets: [{ 
                    data: [<?= $present_count ?>, <?= $late_count ?>, <?= $absent_count ?>, <?= $excuse_count ?>], 
                    backgroundColor: ['#198754', '#fd7e14', '#dc3545', '#ffc107'],
                    borderWidth: 2,
                    hoverOffset: 4
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { color: getLegendColor() } }
                }
            }
        });

        // Update Chart Legend color automatically on Dark/Light mode toggle
        const themeObserver = new MutationObserver(() => {
            if (attendancePieChart) {
                attendancePieChart.options.plugins.legend.labels.color = getLegendColor();
                attendancePieChart.update();
            }
        });
        themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

        function fetchLiveDashboardData() {
            const dateVal = document.getElementById('filterDate').value;
            const subVal = document.getElementById('filterSubject').value;
            const fd = new URLSearchParams();
            fd.append('ajax_live_stats', '1');
            fd.append('date', dateVal);
            fd.append('subject', subVal);

            fetch('admin_dashboard.php', { method: 'POST', body: fd })
                .then(res => res.json())
                .then(data => {
                    updateStatUI('stat-present', data.present);
                    updateStatUI('stat-late', data.late);
                    updateStatUI('stat-absent', data.absent);
                    updateStatUI('stat-excuse', data.excuse);
                    updateStatUI('stat-rate', data.rate + '%');

                    if ((data.present + data.late + data.absent + data.excuse) > 0) {
                        document.getElementById('no-data-msg').style.setProperty('display', 'none', 'important');
                        document.getElementById('chart-container').style.display = 'block';
                        
                        attendancePieChart.data.datasets[0].data = [data.present, data.late, data.absent, data.excuse];
                        attendancePieChart.update();
                    }
                })
                .catch(err => console.error("Live Polling Error:", err));
        }

        function updateStatUI(id, newValue) {
            const el = document.getElementById(id);
            if(el && el.textContent != newValue) {
                el.classList.add('updated');
                el.textContent = newValue;
                setTimeout(() => el.classList.remove('updated'), 400);
            }
        }

        setInterval(fetchLiveDashboardData, 5000);

        const liveHistoryBody = document.getElementById('liveHistoryBody');
        const offcanvasEl = document.getElementById('liveHistoryOffcanvas');
        const subjectFilter = document.getElementById('liveHistorySubjectFilter');
        
        function fetchLiveHistory() {
            const selectedSubject = subjectFilter.value;
            fetch('fetch_live_history.php?subject=' + encodeURIComponent(selectedSubject))
                .then(response => response.text())
                .then(data => { liveHistoryBody.innerHTML = data; })
                .catch(error => console.error('Error fetching history:', error));
        }

        subjectFilter.addEventListener('change', function() {
            liveHistoryBody.innerHTML = '<div class="text-center mt-5"><div class="spinner-border text-primary" role="status"></div></div>';
            fetchLiveHistory();
        });

        offcanvasEl.addEventListener('show.bs.offcanvas', function () {
            liveHistoryBody.innerHTML = '<div class="text-center mt-5"><div class="spinner-border text-primary" role="status"></div></div>';
            fetchLiveHistory();
        });

        let historyInterval;
        offcanvasEl.addEventListener('shown.bs.offcanvas', function () {
            historyInterval = setInterval(fetchLiveHistory, 5000);
        });

        offcanvasEl.addEventListener('hidden.bs.offcanvas', function () {
            clearInterval(historyInterval);
        });
    });
</script>
<?php ob_end_flush(); include 'footer.php'; ?>