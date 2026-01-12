<?php
// Simple PHP & SQLite Hold the Line! with PIN authentication

// Database setup
$db = new SQLite3('activities.db');
$db->exec("CREATE TABLE IF NOT EXISTS activities (id INTEGER PRIMARY KEY, name TEXT, date TEXT, type TEXT DEFAULT 'failure', message_index INTEGER)");
$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    username TEXT UNIQUE,
    pin TEXT,
    role TEXT DEFAULT 'user'
)");
// Ensure the message_index column exists (for existing databases)
@$db->exec("ALTER TABLE activities ADD COLUMN message_index INTEGER");

// User PINs (can be stored in a text file instead if needed)
$pins = [
    'Simon' => '2414',
    'Tabita' => '1997'
];

session_start();

// Handle PIN submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin'])) {
    foreach ($pins as $name => $pin) {
        if ($_POST['pin'] === $pin) {
            $_SESSION['user'] = $name;
            break;
        }
    }
    if (!isset($_SESSION['user'])) {
        echo "<script>alert('Invalid PIN!'); window.location='index.php';</script>";
        exit;
    }
}

// Handle success logging - for success, we store it as a success type
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_success'])) {
    if (!isset($_SESSION['user'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $name = $_SESSION['user'];
    $date = date('Y-m-d');

    // Check if record already exists for this date
    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ?");
    $stmt->bindValue(1, $name, SQLITE3_TEXT);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $result = $stmt->execute();
    $existing_record = $result->fetchArray(SQLITE3_ASSOC);

    // If record exists, update it; otherwise, insert new record
    if ($existing_record) {
        $stmt = $db->prepare("UPDATE activities SET type = 'success' WHERE name = ? AND date = ?");
        $stmt->bindValue(1, $name, SQLITE3_TEXT);
        $stmt->bindValue(2, $date, SQLITE3_TEXT);
    } else {
        // Get success messages to select a random index
        $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $success_messages = array_filter($messages, function($line) {
            return strpos($line, 'success:') === 0;
        });
        $success_messages = array_values($success_messages); // Re-index array

        if (!empty($success_messages)) {
            $message_index = array_rand($success_messages);
            $message_text = substr($success_messages[$message_index], 8); // Remove 'success:' prefix
        } else {
            $message_index = 0;
            $message_text = "Great job staying strong today!";
        }

        $stmt = $db->prepare("INSERT INTO activities (name, date, type, message_index) VALUES (:name, :date, :type, :message_index)");
        $stmt->bindValue(':name', $name, SQLITE3_TEXT);
        $stmt->bindValue(':date', $date, SQLITE3_TEXT);
        $stmt->bindValue(':type', 'success', SQLITE3_TEXT);
        $stmt->bindValue(':message_index', $message_index, SQLITE3_INTEGER);
    }
    $stmt->execute();
    echo "<script>window.location='index.php?success=1';</script>";
    exit;
}

// Handle failure logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_failure'])) {
    if (!isset($_SESSION['user'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $name = $_SESSION['user'];
    $date = date('Y-m-d');

    // Check if record already exists for this date
    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ?");
    $stmt->bindValue(1, $name, SQLITE3_TEXT);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $result = $stmt->execute();
    $existing_record = $result->fetchArray(SQLITE3_ASSOC);

    // If record exists, update it; otherwise, insert new record
    if ($existing_record) {
        $stmt = $db->prepare("UPDATE activities SET type = 'failure' WHERE name = ? AND date = ?");
        $stmt->bindValue(1, $name, SQLITE3_TEXT);
        $stmt->bindValue(2, $date, SQLITE3_TEXT);
    } else {
        // Get failure messages to select a random index
        $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $failure_messages = array_filter($messages, function($line) {
            return strpos($line, 'failure:') === 0;
        });
        $failure_messages = array_values($failure_messages); // Re-index array

        if (!empty($failure_messages)) {
            $message_index = array_rand($failure_messages);
            $message_text = substr($failure_messages[$message_index], 8); // Remove 'failure:' prefix
        } else {
            $message_index = 0;
            $message_text = "Tomorrow is a new opportunity!";
        }

        $stmt = $db->prepare("INSERT INTO activities (name, date, type, message_index) VALUES (:name, :date, :type, :message_index)");
        $stmt->bindValue(':name', $name, SQLITE3_TEXT);
        $stmt->bindValue(':date', $date, SQLITE3_TEXT);
        $stmt->bindValue(':type', 'failure', SQLITE3_TEXT);
        $stmt->bindValue(':message_index', $message_index, SQLITE3_INTEGER);
    }
    $stmt->execute();
    echo "<script>window.location='index.php';</script>";
    exit;
}

// Get calendar data
function getActivityDates($name) {
    global $db;
    $stmt = $db->prepare("SELECT date FROM activities WHERE name = :name");
    $stmt->bindValue(':name', $name, SQLITE3_TEXT);
    $result = $stmt->execute();
    $dates = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $dates[] = $row['date'];
    }
    return json_encode($dates);
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Hold the Line!</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Icons for phones and favicon -->
    <link rel="icon" type="image/png" href="favicon.png">
    <link rel="apple-touch-icon" href="icon-192x192.png">
    <link rel="manifest" href="manifest.json">
    <!-- FullCalendar CSS and JS -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" />
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Mobile-First Styling -->
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background-color: #121212;
            color: #e0e0e0;
            min-height: 100vh;
            padding: 15px;
        }

        .container {
            max-width: 500px;
            margin: 0 auto;
            padding: 15px;
        }

        .login-container {
            background-color: #1e1e1e;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.3);
        }

        .dashboard-container {
            width: 100%;
        }

        h1 {
            font-size: 1.8rem;
            margin-bottom: 25px;
            color: #ffffff;
            text-align: center;
        }

        .welcome-section {
            text-align: center;
            margin-bottom: 25px;
            padding: 15px;
            background-color: #1e1e1e;
            border-radius: 12px;
        }

        .welcome-text {
            font-size: 1.4rem;
            margin-bottom: 15px;
            color: #ffffff;
        }

        .main-action-btn {
            width: 100%;
            padding: 25px;
            font-size: 1.5rem;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, #FF8C00, #FF4500);
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 15px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.2);
        }

        .main-action-btn:hover {
            background: linear-gradient(135deg, #FF7700, #FF3300);
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.3);
        }

        .secondary-btn {
            display: block;
            width: 100%;
            padding: 15px;
            margin-bottom: 12px;
            font-size: 1.1rem;
            border: none;
            border-radius: 10px;
            background-color: #2d2d2d;
            color: #e0e0e0;
            cursor: pointer;
            transition: background-color 0.3s ease;
            text-align: center;
            text-decoration: none;
        }

        .secondary-btn:hover {
            background-color: #3d3d3d;
        }

        .settings-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: none;
            border: none;
            color: #e0e0e0;
            font-size: 1.5rem;
            cursor: pointer;
        }

        input[type='tel'],
        input[type='password'],
        input[type='date'] {
            width: 100%;
            padding: 16px;
            font-size: 1.2rem;
            border: none;
            border-radius: 10px;
            background-color: #2d2d2d;
            color: #e0e0e0;
            margin-bottom: 20px;
            text-align: center;
        }

        .calendar-container {
            background-color: #1e1e1e;
            border-radius: 15px;
            padding: 20px;
            margin-top: 20px;
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.3);
        }

        #calendar {
            margin-top: 20px;
        }

        .back-button {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 20px;
            background-color: #2d2d2d;
            color: #e0e0e0;
            text-decoration: none;
            border-radius: 10px;
            font-size: 1rem;
        }

        .back-button:hover {
            background-color: #3d3d3d;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
        }

        .modal-content {
            background-color: #1e1e1e;
            margin: 15% auto;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 400px;
            text-align: center;
            position: relative;
        }

        .close {
            position: absolute;
            top: 15px;
            right: 15px;
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }

        .close:hover {
            color: #fff;
        }

        .admin-panel {
            background-color: #1e1e1e;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
        }

        .admin-panel h3 {
            margin-top: 0;
            color: #ffffff;
            text-align: center;
        }

        .user-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            background-color: #2d2d2d;
            margin-bottom: 10px;
            border-radius: 8px;
        }

        .user-actions {
            display: flex;
            gap: 8px;
        }

        .user-actions button,
        .user-actions select {
            padding: 6px 10px;
            font-size: 0.9rem;
        }

        .form-group {
            margin: 15px 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            text-align: left;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
        }

        /* FullCalendar Dark Theme Overrides */
        .fc-header-toolbar {
            background-color: #1e1e1e;
            color: #e0e0e0;
            border-radius: 10px;
            padding: 10px;
        }

        .fc-toolbar-title {
            color: #e0e0e0;
            font-size: 1.2rem;
        }

        .fc-button {
            background-color: #1e88e5;
            border: none;
            color: white;
            transition: background-color 0.3s ease;
            font-size: 0.9rem;
            padding: 6px 12px;
        }

        .fc-button:hover {
            background-color: #1565c0;
        }

        .fc-daygrid-day {
            background-color: #2d2d2d;
            color: #e0e0e0;
            border: 1px solid #333;
        }

        .fc-daygrid-day:hover {
            background-color: #3d3d3d;
        }

        .fc-daygrid-event {
            background-color: #1e88e5;
            border: none;
            color: white;
            font-size: 0.9rem;
            padding: 2px 5px;
            border-radius: 4px;
        }

        .fc-daygrid-event:hover {
            background-color: #1565c0;
        }

        .fc-daygrid-day-number {
            color: #e0e0e0;
            font-size: 0.9rem;
        }

        .fc-col-header-cell {
            background-color: #1e1e1e;
            color: #e0e0e0;
            border: 1px solid #333;
            font-size: 0.9rem;
        }

        /* Responsive adjustments */
        @media (max-width: 500px) {
            .container {
                padding: 10px;
            }

            .login-container {
                padding: 20px;
            }

            h1 {
                font-size: 1.6rem;
            }

            .welcome-text {
                font-size: 1.3rem;
            }

            .main-action-btn {
                padding: 22px;
                font-size: 1.4rem;
            }

            .secondary-btn {
                padding: 14px;
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <?php if (!isset($_GET['view'])): ?>
            <h1>Hold the Line!</h1>

            <?php if (!isset($_SESSION['user'])): ?>
                <div class="login-container" style="display: flex; flex-direction: column; justify-content: center; align-items: center; height: 80vh;">
                    <p style="margin-bottom: 20px; align-self: center;">Enter PIN:</p>
                    <form method="POST" style="width: 100%; max-width: 300px;">
                        <input type="tel" name="pin" pattern="[0-9]*" inputmode="numeric" required style="margin-bottom: 20px;" autofocus>
                        <button type="submit" class="main-action-btn">Login</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="welcome-section">
                    <div class="welcome-text">Welcome, <?php echo $_SESSION['user']; ?>!</div>

                    <?php
                    // Calculate streak and stats - for habit tracker, streak is consecutive days without activity
                    $stmt = $db->prepare("SELECT date FROM activities WHERE name = ? ORDER BY date DESC");
                    $stmt->bindValue(1, $_SESSION['user']);
                    $result = $stmt->execute();
                    $dates = [];
                    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                        $dates[] = $row['date'];
                    }

                    $streak = 0;
                    $today = new DateTime();
                    $check_date = clone $today;
                    $check_date->setTime(0, 0, 0); // Set to start of day for comparison

                    // Count consecutive days without activity backwards from yesterday
                    // (Today doesn't count towards streak until end of day)
                    $check_date->modify('-1 day'); // Start from yesterday

                    while (true) {
                        $check_date_str = $check_date->format('Y-m-d');

                        // If we find an activity, stop counting
                        if (in_array($check_date_str, $dates)) {
                            break;
                        }

                        // If no activity found for this day, increment streak
                        $streak++;

                        // Move to previous day
                        $check_date->modify('-1 day');

                        // Stop if we've gone too far back (e.g., more than 1 year)
                        $limit_date = new DateTime();
                        $limit_date->modify('-1 year');
                        if ($check_date < $limit_date) {
                            break;
                        }
                    }

                    // Calculate total success days (only explicitly marked success days)
                    // First check if the type column exists
                    $result = $db->query("PRAGMA table_info(activities)");
                    $hasTypeColumn = false;
                    while ($row = $result->fetchArray()) {
                        if ($row['name'] === 'type') {
                            $hasTypeColumn = true;
                            break;
                        }
                    }

                    if ($hasTypeColumn) {
                        // Count only explicitly marked success days
                        $stmt = $db->prepare("SELECT COUNT(*) as success_count FROM activities WHERE name = ? AND type = 'success'");
                        $stmt->bindValue(1, $_SESSION['user']);
                        $result = $stmt->execute();
                        $success_stats = $result->fetchArray(SQLITE3_ASSOC);
                        $total_days = $success_stats['success_count'];
                    } else {
                        // Fallback for databases without type column - count all records as failures
                        $total_days = 0;
                    }

                    // Determine next milestone
                    $milestones = [1, 3, 7, 14, 30, 60, 90];
                    $next_milestone = null;
                    foreach ($milestones as $milestone) {
                        if ($streak < $milestone) {
                            $next_milestone = $milestone;
                            break;
                        }
                    }

                    // Format streak display based on milestones
                    $streak_size = "1.2rem";
                    $streak_color = "#e0e0e0";
                    if ($streak >= 90) {
                        $streak_size = "2.0rem";
                        $streak_color = "#4CAF50";
                    } elseif ($streak >= 60) {
                        $streak_size = "1.8rem";
                        $streak_color = "#8BC34A";
                    } elseif ($streak >= 30) {
                        $streak_size = "1.6rem";
                        $streak_color = "#CDDC39";
                    } elseif ($streak >= 14) {
                        $streak_size = "1.5rem";
                        $streak_color = "#FFEB3B";
                    } elseif ($streak >= 7) {
                        $streak_size = "1.4rem";
                        $streak_color = "#FFC107";
                    } elseif ($streak >= 3) {
                        $streak_size = "1.3rem";
                        $streak_color = "#FF9800";
                    }
                    ?>

                    <div style="display: flex; justify-content: space-around; margin-top: 15px;">
                        <div style="text-align: center;">
                            <div style="font-size: <?php echo $streak_size; ?>; font-weight: bold; color: <?php echo $streak_color; ?>;"><?php echo $streak; ?></div>
                            <div>Day Streak</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 1.2rem; font-weight: bold; color: #1e88e5;"><?php echo $total_days; ?></div>
                            <div>Records</div>
                        </div>
                    </div>

                    <?php if ($next_milestone): ?>
                        <div style="margin-top: 10px; font-size: 0.9rem; color: #FFC107;">
                            Next milestone: <?php echo $next_milestone; ?> days! (<?php echo $next_milestone - $streak; ?> more days)
                        </div>
                    <?php endif; ?>
                </div>

                <?php
                // Check if today's activity is already recorded
                $today = date('Y-m-d');

                // First check if the type column exists
                $result = $db->query("PRAGMA table_info(activities)");
                $hasTypeColumn = false;
                while ($row = $result->fetchArray()) {
                    if ($row['name'] === 'type') {
                        $hasTypeColumn = true;
                        break;
                    }
                }

                if ($hasTypeColumn) {
                    // Check specifically for failure records (success is absence of record)
                    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ? AND type = 'failure'");
                    $stmt->bindValue(1, $_SESSION['user']);
                    $stmt->bindValue(2, $today);
                    $result = $stmt->execute();
                    $today_has_failure = $result->fetchArray(SQLITE3_ASSOC) !== false;

                    // Also check for success records (in case user manually added one)
                    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ? AND type = 'success'");
                    $stmt->bindValue(1, $_SESSION['user']);
                    $stmt->bindValue(2, $today);
                    $result = $stmt->execute();
                    $today_has_success = $result->fetchArray(SQLITE3_ASSOC) !== false;

                    $today_recorded = $today_has_failure || $today_has_success;
                } else {
                    // Fallback for databases without type column - check for any record
                    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ?");
                    $stmt->bindValue(1, $_SESSION['user']);
                    $stmt->bindValue(2, $today);
                    $result = $stmt->execute();
                    $today_recorded = $result->fetchArray(SQLITE3_ASSOC) !== false;
                }

                // Check if success was just logged (from URL parameter)
                $just_logged_success = isset($_GET['success']);

                if ($just_logged_success) {
                    // Show success message when success was just logged
                    $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    $success_messages = array_filter($messages, function($line) {
                        return strpos($line, 'success:') === 0;
                    });
                    $success_messages = array_map(function($line) {
                        return substr($line, 8); // Remove 'success:' prefix
                    }, $success_messages);

                    if (!empty($success_messages)) {
                        $random_message = $success_messages[array_rand($success_messages)];
                    } else {
                        $random_message = "Great job staying strong today!";
                    }

                    echo '<div style="background-color: #2d2d2d; padding: 20px; border-radius: 12px; margin-bottom: 20px; text-align: center;">';
                    echo '<div style="font-size: 1.4rem; color: #4CAF50; margin-bottom: 10px;"><i class="fas fa-check-circle"></i></div>'; // Green icon for success
                    echo '<div style="font-size: 1.2rem; color: #e0e0e0;">' . htmlspecialchars($random_message) . '</div>';
                    echo '</div>';
                } elseif ($today_recorded) {
                    // If today is already recorded (failure), show failure encouraging message
                    $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                    $failure_messages = array_filter($messages, function($line) {
                        return strpos($line, 'failure:') === 0;
                    });
                    $failure_messages = array_map(function($line) {
                        return substr($line, 8); // Remove 'failure:' prefix
                    }, $failure_messages);

                    if (!empty($failure_messages)) {
                        $random_message = $failure_messages[array_rand($failure_messages)];
                    } else {
                        $random_message = "Tomorrow is a new opportunity!";
                    }

                    echo '<div style="background-color: #2d2d2d; padding: 20px; border-radius: 12px; margin-bottom: 20px; text-align: center;">';
                    echo '<div style="font-size: 1.4rem; color: #FF5722; margin-bottom: 10px;"><i class="fas fa-exclamation-circle"></i></div>'; // Orange icon for failure
                    echo '<div style="font-size: 1.2rem; color: #e0e0e0;">' . htmlspecialchars($random_message) . '</div>';
                    echo '</div>';
                } else {
                    // Show the buttons for success/failure in vertical stack with better styling
                    echo '<div style="display: flex; flex-direction: column; gap: 20px; margin-bottom: 25px;">'; // Increased gap and margin
                    echo '<form method="POST">';
                    echo '<input type="hidden" name="mark_success" value="1">';
                    echo '<button type="submit" class="main-action-btn" style="background: linear-gradient(135deg, #4CAF50, #2E7D32); padding: 22px; font-size: 1.6rem; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.2);">I made it today</button>';
                    echo '</form>';
                    echo '<form method="POST">';
                    echo '<input type="hidden" name="mark_failure" value="1">';
                    echo '<button type="submit" class="main-action-btn" style="background: linear-gradient(135deg, #FF8C00, #F57C00); padding: 18px; font-size: 1.3rem; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.2);">I failed today</button>';
                    echo '</form>';
                    echo '</div>';
                }
                ?>

                <!-- Secondary Buttons -->
                <a href="index.php?view=<?php echo urlencode($_SESSION['user']); ?>" class="secondary-btn">
                    <i class="fas fa-calendar-alt"></i> Show My Calendar
                </a>
                
                <a href="index.php?view=Simon" class="secondary-btn">
                    <i class="fas fa-calendar"></i> Show Simon's Calendar
                </a>
                
                <a href="index.php?view=Tabita" class="secondary-btn">
                    <i class="fas fa-calendar"></i> Show Tabita's Calendar
                </a>

                <br><br>
                <a href="index.php?logout=1" class="secondary-btn">Logout</a>
            <?php endif; ?>
        <?php else: ?>
            <h2><?php echo $_GET['view']; ?>'s Calendar</h2>

            <div id="calendar" class="calendar-container"></div>
            <a href="index.php" class="back-button"><i class="fas fa-arrow-left"></i> Back to Main</a>

            <!-- Context Menu for marking days -->
            <div id="contextMenu" class="context-menu" style="display: none; position: absolute; background-color: #2d2d2d; border: 1px solid #444; border-radius: 8px; padding: 10px; z-index: 1000; box-shadow: 0 4px 8px rgba(0,0,0,0.3);">
                <button id="markDayBtn" style="width: 100%; padding: 10px; background: linear-gradient(135deg, #FF8C00, #FF4500); color: white; border: none; border-radius: 6px; cursor: pointer; margin-bottom: 5px;">Record This Day</button>
                <button id="cancelBtn" style="width: 100%; padding: 10px; background-color: #555; color: white; border: none; border-radius: 6px; cursor: pointer;">Cancel</button>
            </div>

            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    var calendarEl = document.getElementById('calendar');
                    var selectedDate = null;
                    var contextMenu = document.getElementById('contextMenu');
                    var markDayBtn = document.getElementById('markDayBtn');
                    var cancelBtn = document.getElementById('cancelBtn');

                    // Get the current user's name to determine if they can edit
                    var currentUser = '<?php echo $_SESSION['user']; ?>';
                    var viewUser = '<?php echo $_GET['view']; ?>';
                    var canEdit = (currentUser == viewUser); // Only allow editing own calendar

                    if (calendarEl) {
                        var calendar = new FullCalendar.Calendar(calendarEl, {
                            initialView: 'dayGridMonth',
                            headerToolbar: {
                                left: 'prev,next today',
                                center: 'title',
                                right: 'dayGridMonth,timeGridWeek,timeGridDay'
                            },
                            themeSystem: 'standard',
                            events: <?php
                            $all_events = array(); // Initialize array to prevent errors

                            try {
                                // First check if the type column exists
                                $result = $db->query("PRAGMA table_info(activities)");
                                $hasTypeColumn = false;
                                while ($row = $result->fetchArray()) {
                                    if ($row['name'] === 'type') {
                                        $hasTypeColumn = true;
                                        break;
                                    }
                                }

                                if ($hasTypeColumn) {
                                    // Get all activity dates (both failures and successes)
                                    $stmt = $db->prepare("SELECT date, type FROM activities WHERE name = ? ORDER BY date ASC");
                                    $stmt->bindValue(1, $_GET['view']);
                                    $result = $stmt->execute();

                                    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                                        $date = $row['date'];
                                        $type = $row['type'];

                                        if ($type === 'failure') {
                                            $all_events[] = array(
                                                'title' => 'Failed',
                                                'start' => $date,
                                                'allDay' => true,
                                                'backgroundColor' => '#FF8C00', // Orange for failures
                                                'borderColor' => '#FF8C00'
                                            );
                                        } elseif ($type === 'success') {
                                            $all_events[] = array(
                                                'title' => 'Success',
                                                'start' => $date,
                                                'allDay' => true,
                                                'backgroundColor' => '#4CAF50', // Green for successes
                                                'borderColor' => '#4CAF50'
                                            );
                                        }
                                    }
                                } else {
                                    // Fallback for databases without type column
                                    $stmt = $db->prepare("SELECT date FROM activities WHERE name = ? ORDER BY date ASC");
                                    $stmt->bindValue(1, $_GET['view']);
                                    $result = $stmt->execute();
                                    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                                        $date = $row['date'];
                                        $all_events[] = array(
                                            'title' => 'Failed',
                                            'start' => $date,
                                            'allDay' => true,
                                            'backgroundColor' => '#FF8C00', // Orange for failures
                                            'borderColor' => '#FF8C00'
                                        );
                                    }
                                }
                            } catch (Exception $e) {
                                // If there's an error, return empty array to prevent calendar breaking
                                $all_events = array();
                            }

                            echo json_encode($all_events);
                            ?>,

                            dateClick: function(info) {
                                if (!canEdit) {
                                    alert("You can only edit your own calendar.");
                                    return;
                                }

                                // Check if the clicked date is in the future
                                var today = new Date();
                                today.setHours(0, 0, 0, 0);
                                var clickedDate = new Date(info.date);
                                clickedDate.setHours(0, 0, 0, 0);

                                if (clickedDate > today) {
                                    alert("You cannot record future dates.");
                                    return;
                                }

                                selectedDate = info.dateStr;

                                // Position the context menu near the clicked date
                                var rect = info.dayEl.getBoundingClientRect();
                                var scrollTop = window.pageYOffset || document.documentElement.scrollTop;

                                contextMenu.style.display = 'block';
                                contextMenu.style.top = (rect.top + scrollTop - 10) + 'px';
                                contextMenu.style.left = (rect.left + 10) + 'px';

                                // Update context menu options based on whether the day is already recorded
                                var markFailureBtn = document.getElementById('markFailureBtn');
                                var markSuccessBtn = document.getElementById('markSuccessBtn');

                                // Check if this date already has an event
                                var existingEvent = null;
                                calendar.getEvents().forEach(function(event) {
                                    if (event.start.toISOString().split('T')[0] === info.dateStr) {
                                        existingEvent = event;
                                    }
                                });

                                if (existingEvent) {
                                    // Day is already recorded, show change options
                                    if (existingEvent.title === 'Failed') {
                                        markFailureBtn.textContent = 'Keep as Failure';
                                        markSuccessBtn.textContent = 'Change to Success';
                                    } else { // Success
                                        markFailureBtn.textContent = 'Change to Failure';
                                        markSuccessBtn.textContent = 'Keep as Success';
                                    }
                                } else {
                                    // Day is not recorded, show add options
                                    markFailureBtn.textContent = 'Mark as Failure';
                                    markSuccessBtn.textContent = 'Mark as Success';
                                }
                            }
                        });
                        calendar.render();
                    }

                    // Handle context menu actions
                    markDayBtn.addEventListener('click', function() {
                        if (selectedDate) {
                            // Submit form to record the day
                            var form = document.createElement('form');
                            form.method = 'POST';
                            form.style.display = 'none';

                            var dateInput = document.createElement('input');
                            dateInput.type = 'hidden';
                            dateInput.name = 'past_date';
                            dateInput.value = selectedDate;

                            var submitInput = document.createElement('input');
                            submitInput.type = 'hidden';
                            submitInput.name = 'mark_past_activity';
                            submitInput.value = '1';

                            form.appendChild(dateInput);
                            form.appendChild(submitInput);
                            document.body.appendChild(form);
                            form.submit();
                        }
                    });

                    cancelBtn.addEventListener('click', function() {
                        contextMenu.style.display = 'none';
                    });

                    // Hide context menu when clicking elsewhere
                    document.addEventListener('click', function(e) {
                        if (!contextMenu.contains(e.target) &&
                            !(e.target.classList.contains('fc-daygrid-day') ||
                              e.target.classList.contains('fc-day-number'))) {
                            contextMenu.style.display = 'none';
                        }
                    });
                });
            </script>
        <?php endif; ?>
    </div>
</body>
</html>

<?php
// Handle past date failure logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_past_activity'])) {
    if (!isset($_SESSION['user'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $name = $_SESSION['user'];
    $date = $_POST['past_date'];

    // Validate date format
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        echo "<script>alert('Invalid date format!'); window.location='index.php';</script>";
        exit;
    }

    // Check if activity already exists for this date
    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ?");
    $stmt->bindValue(1, $name, SQLITE3_TEXT);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $result = $stmt->execute();
    $existing_record = $result->fetchArray(SQLITE3_ASSOC);

    // If record exists, update it; otherwise, insert new record
    if ($existing_record) {
        $stmt = $db->prepare("UPDATE activities SET type = 'failure' WHERE id = ?");
        $stmt->bindValue(1, $existing_record['id'], SQLITE3_INTEGER);
        $stmt->execute();
    } else {
        // Insert new failure record
        $stmt = $db->prepare("INSERT INTO activities (name, date, type) VALUES (?, ?, 'failure')");
        $stmt->bindValue(1, $name, SQLITE3_TEXT);
        $stmt->bindValue(2, $date, SQLITE3_TEXT);
        $stmt->execute();
    }

    // Get failure messages to select a random index
    $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $failure_messages = array_filter($messages, function($line) {
        return strpos($line, 'failure:') === 0;
    });
    $failure_messages = array_values($failure_messages); // Re-index array

    if (!empty($failure_messages)) {
        $message_index = array_rand($failure_messages);
        $message_text = substr($failure_messages[$message_index], 8); // Remove 'failure:' prefix
    } else {
        $message_index = 0;
        $message_text = "Tomorrow is a new opportunity!";
    }

    $stmt = $db->prepare("INSERT INTO activities (name, date, type, message_index) VALUES (?, ?, ?, ?)");
    $stmt->bindValue(1, $name, SQLITE3_TEXT);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $stmt->bindValue(3, 'failure', SQLITE3_TEXT);
    $stmt->bindValue(4, $message_index, SQLITE3_INTEGER);
    $stmt->execute();
    echo "<script>window.location='index.php';</script>";
    exit;
}

// Handle past date success logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_past_success'])) {
    if (!isset($_SESSION['user'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $name = $_SESSION['user'];
    $date = $_POST['past_date'];

    // Validate date format
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        echo "<script>alert('Invalid date format!'); window.location='index.php';</script>";
        exit;
    }

    // Check if activity already exists for this date
    $stmt = $db->prepare("SELECT id FROM activities WHERE name = ? AND date = ?");
    $stmt->bindValue(1, $name, SQLITE3_TEXT);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $result = $stmt->execute();
    $existing_record = $result->fetchArray(SQLITE3_ASSOC);

    // If record exists, update it; otherwise, insert new record
    if ($existing_record) {
        $stmt = $db->prepare("UPDATE activities SET type = 'success' WHERE id = ?");
        $stmt->bindValue(1, $existing_record['id'], SQLITE3_INTEGER);
        $stmt->execute();
    } else {
        // Insert new success record
        $stmt = $db->prepare("INSERT INTO activities (name, date, type) VALUES (?, ?, 'success')");
        $stmt->bindValue(1, $name, SQLITE3_TEXT);
        $stmt->bindValue(2, $date, SQLITE3_TEXT);
        $stmt->execute();
    }

    // Get success messages to select a random index
    $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $success_messages = array_filter($messages, function($line) {
        return strpos($line, 'success:') === 0;
    });
    $success_messages = array_values($success_messages); // Re-index array

    if (!empty($success_messages)) {
        $message_index = array_rand($success_messages);
        $message_text = substr($success_messages[$message_index], 8); // Remove 'success:' prefix
    } else {
        $message_index = 0;
        $message_text = "Great job staying strong today!";
    }

    $stmt = $db->prepare("INSERT INTO activities (name, date, type, message_index) VALUES (?, ?, ?, ?)");
    $stmt->bindValue(1, $name, SQLITE3_TEXT);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $stmt->bindValue(3, 'success', SQLITE3_TEXT);
    $stmt->bindValue(4, $message_index, SQLITE3_INTEGER);
    $stmt->execute();
    echo "<script>window.location='index.php';</script>";
    exit;
}

// Logout script
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['logout'])) {
    session_destroy();
    echo "<script>window.location='index.php';</script>";
    exit;
}
?>