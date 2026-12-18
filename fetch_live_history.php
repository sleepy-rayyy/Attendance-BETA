<?php
session_start();
require_once 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    exit('Unauthorized');
}

$tz = new DateTimeZone('Asia/Manila');
$dt = new DateTime('now', $tz);
$current_date = $dt->format('Y-m-d');

// Grab the requested subject filter (Defaults to 'All')
$subject_filter = isset($_GET['subject']) ? trim($_GET['subject']) : 'All';

// Build the query dynamically, tracking only today's sessions
$query = "
    SELECT s.student_name, a.subject, a.attendance_status, a.time_marked 
    FROM attendance a 
    JOIN students s ON a.student_id = s.id 
    WHERE a.attendance_date = ? 
";
$params = [$current_date];

// If a specific subject is selected, add it to the filter
if ($subject_filter !== 'All' && !empty($subject_filter)) {
    $query .= " AND a.subject = ? ";
    $params[] = $subject_filter;
}

$query .= " ORDER BY a.time_marked DESC, a.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==============================================================================
// HELPER FUNCTION: Calculate "Time Ago" for a true Live Feed experience
// ==============================================================================
function timeAgo($time, $tz) {
    $time_obj = new DateTime($time, $tz);
    $now = new DateTime('now', $tz);
    $diff = $now->diff($time_obj);
    
    $minutes = ($diff->days * 24 * 60) + ($diff->h * 60) + $diff->i;
    
    if ($minutes < 1) return "Just now";
    if ($minutes < 60) return $minutes . "m ago";
    if ($minutes < 1440) return floor($minutes / 60) . "h ago";
    return "Today";
}
// ==============================================================================

if (count($history) > 0) {
    echo '<div class="d-flex flex-column gap-3 px-3 pb-4 pt-3">';
    
    foreach ($history as $log) {
        // Format time properly
        $time_exact = date('h:i A', strtotime($log['time_marked']));
        $time_relative = timeAgo($log['time_marked'], $tz);
        
        // Grab just the Last Name for a cleaner feed
        $name_parts = explode(',', $log['student_name']);
        $last_name = trim($name_parts[0]);

        // Determine dynamic status styling, icon, and text message
        $status = $log['attendance_status'];
        if ($status === 'Absent') {
            $icon = '<div class="rounded-circle d-flex align-items-center justify-content-center bg-danger bg-opacity-10 text-danger flex-shrink-0" style="width: 42px; height: 42px;"><i class="fas fa-times fs-5"></i></div>';
            $badge = '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger shadow-sm" style="font-size: 0.70rem;">Absent</span>';
            $action_text = 'marked <span class="text-danger fw-bold">absent</span> for';
            $border_color = '#ef4444';
        } elseif ($status === 'Late') {
            $icon = '<div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px; background-color: rgba(253, 126, 20, 0.12); color: #fd7e14;"><i class="fas fa-clock fs-5"></i></div>';
            $badge = '<span class="badge shadow-sm" style="font-size: 0.70rem; background-color: rgba(253, 126, 20, 0.15); color: #fd7e14; border: 1px solid rgba(253, 126, 20, 0.35);">Late</span>';
            $action_text = 'marked <span class="fw-bold" style="color: #fd7e14;">late</span> for';
            $border_color = '#fd7e14';
        } elseif ($status === 'Excuse') {
            $icon = '<div class="rounded-circle d-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary flex-shrink-0" style="width: 42px; height: 42px;"><i class="fas fa-info fs-5"></i></div>';
            $badge = '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary shadow-sm" style="font-size: 0.70rem;">Excused</span>';
            $action_text = 'marked <span class="text-primary fw-bold">excused</span> for';
            $border_color = '#3b82f6';
        } else {
            $icon = '<div class="rounded-circle d-flex align-items-center justify-content-center bg-success bg-opacity-10 text-success flex-shrink-0" style="width: 42px; height: 42px;"><i class="fas fa-check fs-5"></i></div>';
            $badge = '<span class="badge bg-success bg-opacity-10 text-success border border-success shadow-sm" style="font-size: 0.70rem;">Present</span>';
            $action_text = 'marked <span class="text-success fw-bold">present</span> for';
            $border_color = '#10b981'; // Emerald
        }

        // Output the beautifully formatted, theme-adaptive card
        echo '<div class="p-3 shadow-sm rounded-4 d-flex align-items-center gap-3" style="background-color: var(--bg-card); border-left: 4px solid ' . $border_color . '; border-top: 1px solid var(--border-light); border-right: 1px solid var(--border-light); border-bottom: 1px solid var(--border-light);">';
        echo $icon;
        
        echo '<div class="w-100" style="min-width: 0;">';
            echo '<div class="d-flex justify-content-between align-items-center mb-1">';
                echo '<strong class="text-truncate pe-2" style="color: var(--text-main); font-size: 0.95rem;">' . htmlspecialchars($last_name) . '</strong>';
                echo '<small class="text-muted fw-semibold flex-shrink-0" style="font-size: 0.75rem;" title="' . $time_exact . '">' . $time_relative . '</small>';
            echo '</div>';
            
            echo '<div class="d-flex justify-content-between align-items-end mt-1">';
                echo '<span style="font-size: 0.82rem; color: var(--text-muted); line-height: 1.2;">';
                    echo $action_text . ' <strong class="text-primary">' . htmlspecialchars($log['subject']) . '</strong>';
                echo '</span>';
                echo '<div class="flex-shrink-0 ms-2">' . $badge . '</div>';
            echo '</div>';
        echo '</div>';
        
        echo '</div>';
    }
    echo '</div>';
} else {
    // Empty State UI
    echo '<div class="text-center text-muted mt-5 py-5 px-4">';
    echo '<i class="fas fa-history fa-3x mb-3 opacity-25"></i>';
    if ($subject_filter !== 'All') {
        echo '<p style="color: var(--text-muted);">No attendance recorded for <br><b style="color: var(--text-main);">' . htmlspecialchars($subject_filter) . '</b> today.</p>';
    } else {
        echo '<p style="color: var(--text-muted);">No live activity recorded today yet.</p>';
    }
    echo '</div>';
}
?>