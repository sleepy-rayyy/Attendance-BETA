<?php
// maintenance.php - Professional System Maintenance Screen
session_start();
require_once 'db_connect.php';

// If an admin accidentally lands here or wants to bypass, let them back to the dashboard if logged in
if (isset($_SESSION['admin_id'])) {
    header("Location: admin_dashboard.php");
    exit();
}

// Verify if maintenance mode is actually active; if turned off, redirect users back home
try {
    $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_mode'");
    $stmt->execute();
    $maintenance_active = $stmt->fetchColumn();

    if ($maintenance_active !== '1') {
        header("Location: index.php");
        exit();
    }
    
    // Fetch the scheduled end time
    $stmt_time = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'maintenance_end_time'");
    $stmt_time->execute();
    $end_time = $stmt_time->fetchColumn();

} catch (Throwable $e) {
    // If table doesn't exist yet, assume maintenance is OFF
    header("Location: index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Under Maintenance | Attendance Portal</title>
    <!-- Browser Tab Favicon Logo -->
    <link rel="icon" type="image/png" href="https://raw.githubusercontent.com/sleepy-rayyy/Videos/main/logo.png">
    <!-- Bootstrap 5 & FontAwesome -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Custom Scrollbar for Dark Theme */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #0b1120; }
        ::-webkit-scrollbar-thumb {
            background-color: #1e293b;
            border-radius: 10px;
            border: 2px solid #0b1120;
        }
        ::-webkit-scrollbar-thumb:hover { background-color: #3b82f6; }

        /* Exact color match to your screenshot */
        body {
            background-color: #0b1120; 
            color: #f8fafc;
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            min-height: 100vh; /* QA FIX: Allows expansion beyond screen height */
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 2rem 0; /* QA FIX: Prevents card from hitting the edges when scrolling */
            user-select: none;
            -webkit-user-select: none;
            overflow-x: hidden;
            overflow-y: auto; /* QA FIX: Enables vertical scrolling on small/landscape screens */
        }

        a, img, div, span, p {
            user-drag: none;
            -webkit-user-drag: none;
        }

        /* The Main Card */
        .maintenance-card {
            background-color: #1e293b; 
            border-radius: 16px;
            padding: 2.5rem 1.5rem; 
            width: 100%;
            max-width: 480px;
            margin: auto 1rem;
            text-align: center;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5);
        }

        /* Gear Icon */
        .gear-icon-wrapper {
            width: 70px;
            height: 70px;
            background-color: rgba(59, 130, 246, 0.15);
            color: #3b82f6;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin-bottom: 1.5rem;
        }

        h2 {
            font-weight: 700;
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
            color: #ffffff;
        }

        .portal-subtitle {
            color: #60a5fa;
            font-weight: 700;
            font-size: 0.8rem;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 2rem;
        }

        /* Flexible Timer Boxes */
        .timer-container {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-bottom: 2rem;
        }

        .time-box {
            background-color: #0f172a;
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 1rem 0.5rem;
            flex: 1; 
            min-width: 70px;
            text-align: center;
        }

        .time-value {
            font-size: 2rem;
            font-weight: 800;
            color: #3b82f6;
            display: block;
            line-height: 1;
        }

        .time-label {
            font-size: 0.7rem;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-top: 6px;
            display: block;
            font-weight: 600;
        }

        /* Est. Time Text */
        .estimated-text {
            color: #94a3b8;
            font-size: 0.9rem;
            margin-bottom: 1.5rem;
        }

        /* Status Update Box */
        .status-box {
            background-color: #0f172a;
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 1.25rem;
            text-align: left;
            margin-bottom: 2rem;
            display: flex;
            gap: 12px;
            align-items: flex-start;
        }

        .status-text {
            color: #cbd5e1;
            font-size: 0.85rem;
            line-height: 1.5;
            margin: 0;
        }

        /* Buttons and Links */
        .btn-check-status {
            background-color: #2563eb;
            color: #ffffff;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            padding: 0.8rem;
            width: 100%;
            transition: background-color 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-check-status:hover {
            background-color: #1d4ed8;
            color: #ffffff;
        }

        .btn-check-status.disabled {
            opacity: 0.7;
            pointer-events: none;
        }

        .btn-admin-login {
            color: #94a3b8;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 1.5rem;
            transition: color 0.2s;
        }

        .btn-admin-login:hover {
            color: #ffffff;
        }

        /* Desktop specific padding adjustments */
        @media (min-width: 576px) {
            .maintenance-card {
                padding: 3rem;
            }
            .time-box {
                padding: 1.25rem 1rem;
            }
        }
    </style>
</head>
<body oncontextmenu="return false;">

    <div class="maintenance-card">
        
        <div class="gear-icon-wrapper">
            <i class="fas fa-tools"></i>
        </div>
        
        <h2>System Maintenance</h2>
        <p class="portal-subtitle">BSIT 32006 IS Attendance Portal</p>
        
        <!-- LIVE JAVASCRIPT COUNTDOWN -->
        <?php if (!empty($end_time)): ?>
        <div id="countdown-wrapper" class="timer-container" style="display: none;">
            <div class="time-box">
                <span id="t-hours" class="time-value">00</span>
                <span class="time-label">Hours</span>
            </div>
            <div class="time-box">
                <span id="t-minutes" class="time-value">00</span>
                <span class="time-label">Mins</span>
            </div>
            <div class="time-box">
                <span id="t-seconds" class="time-value">00</span>
                <span class="time-label">Secs</span>
            </div>
        </div>
        <p id="countdown-message" class="estimated-text">
            Calculating expected return time...
        </p>
        <?php else: ?>
        <p class="estimated-text mb-4">
            Our system is currently undergoing scheduled database optimization. We will be back online shortly. Thank you for your patience.
        </p>
        <?php endif; ?>

        <div class="status-box">
            <i class="fas fa-info-circle text-info fs-5 mt-1" style="color: #0dcaf0 !important;"></i>
            <p class="status-text">
                <strong class="text-white">Status Update:</strong> Administrative officers are performing routine system checks. All existing attendance logs remain completely secure.
            </p>
        </div>

        <div>
            <button onclick="window.location.href='index.php';" class="btn-check-status" id="checkStatusBtn">
                <i class="fas fa-sync-alt"></i> Check Status
            </button>
            
            <a href="admin_login.php" class="btn-admin-login">
                <i class="fas fa-user-shield"></i> Administrator Login
            </a>
        </div>
        
    </div>

    <!-- Live Countdown Script Engine & Auto-Redirect -->
    <?php if (!empty($end_time)): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const targetDate = new Date("<?= $end_time ?>").getTime();
            const wrapper = document.getElementById('countdown-wrapper');
            const message = document.getElementById('countdown-message');
            const checkBtn = document.getElementById('checkStatusBtn');
            
            if (isNaN(targetDate)) {
                message.innerHTML = "Maintenance is actively in progress. Please stand by.";
                return;
            }

            wrapper.style.display = 'flex';
            message.innerHTML = "Estimated time until system comes back online:";

            const timerInterval = setInterval(function() {
                const now = new Date().getTime();
                const distance = targetDate - now;

                if (distance <= 0) {
                    clearInterval(timerInterval);
                    wrapper.style.display = 'none';
                    message.innerHTML = "<strong style='color: #22c55e;'>Maintenance window has concluded.</strong>";
                    
                    checkBtn.classList.add('disabled');
                    checkBtn.innerHTML = "<i class='fas fa-spinner fa-spin'></i> Entering Portal...";
                    
                    // Auto redirect when timer finishes
                    setTimeout(() => { window.location.href = 'index.php'; }, 1500);
                    return;
                }

                const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);

                document.getElementById("t-hours").innerText = hours.toString().padStart(2, '0');
                document.getElementById("t-minutes").innerText = minutes.toString().padStart(2, '0');
                document.getElementById("t-seconds").innerText = seconds.toString().padStart(2, '0');
            }, 1000);
        });
    </script>
    <?php endif; ?>
</body>
</html>