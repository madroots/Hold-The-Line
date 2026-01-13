<?php
// Hold the Line! with Admin User Management
// Database setup
$db = new SQLite3('activities.db');

// Create users table if it doesn't exist
$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    username TEXT UNIQUE,
    pin TEXT,
    role TEXT DEFAULT 'user'
)");

// Create activities table if it doesn't exist
$db->exec("CREATE TABLE IF NOT EXISTS activities (
    id INTEGER PRIMARY KEY,
    user_id INTEGER,
    date TEXT,
    type TEXT DEFAULT 'failure', -- 'failure' or 'success'
    message_index INTEGER, -- Store the index of the message used
    FOREIGN KEY (user_id) REFERENCES users (id)
)");

// Ensure the type column exists (for existing databases)
@$db->exec("ALTER TABLE activities ADD COLUMN type TEXT DEFAULT 'failure'");

// Ensure the message_index column exists (for existing databases)
@$db->exec("ALTER TABLE activities ADD COLUMN message_index INTEGER");

// Create calendar_permissions table if it doesn't exist
$db->exec("CREATE TABLE IF NOT EXISTS calendar_permissions (
    id INTEGER PRIMARY KEY,
    viewer_id INTEGER,
    owner_id INTEGER,
    permission_level TEXT DEFAULT 'none', -- 'none', 'view', 'edit'
    FOREIGN KEY (viewer_id) REFERENCES users (id),
    FOREIGN KEY (owner_id) REFERENCES users (id)
)");

// Initialize default users if table is empty
$userCount = $db->querySingle("SELECT COUNT(*) FROM users");
if ($userCount == 0) {
    $stmt = $db->prepare("INSERT INTO users (username, pin, role) VALUES (?, ?, ?)");

    // Admin user
    $stmt->bindValue(1, 'admin');
    $stmt->bindValue(2, '0000'); // Default admin PIN
    $stmt->bindValue(3, 'admin');
    $stmt->execute();

    // Regular users
    $stmt = $db->prepare("INSERT INTO users (username, pin, role) VALUES (?, ?, ?)");
    $stmt->bindValue(1, 'Simon');
    $stmt->bindValue(2, '2414');
    $stmt->bindValue(3, 'user');
    $stmt->execute();

    $stmt = $db->prepare("INSERT INTO users (username, pin, role) VALUES (?, ?, ?)");
    $stmt->bindValue(1, 'Tabita');
    $stmt->bindValue(2, '1997');
    $stmt->bindValue(3, 'user');
    $stmt->execute();

    // Create default permissions: users can view their own calendars
    // Get user IDs
    $simon_id = $db->querySingle("SELECT id FROM users WHERE username = 'Simon'");
    $tabita_id = $db->querySingle("SELECT id FROM users WHERE username = 'Tabita'");

    // Add permissions for users to view their own calendars
    setCalendarPermission($simon_id, $simon_id, 'view');
    setCalendarPermission($tabita_id, $tabita_id, 'view');
}

// Ensure existing activities without type column are updated to have type = 'failure'
// Check if the type column exists
$result = $db->query("PRAGMA table_info(activities)");
$hasTypeColumn = false;
while ($row = $result->fetchArray()) {
    if ($row['name'] === 'type') {
        $hasTypeColumn = true;
        break;
    }
}

if ($hasTypeColumn) {
    // Update existing records to have type = 'failure' if they don't have a type
    $db->exec("UPDATE activities SET type = 'failure' WHERE type IS NULL OR type = ''");
}

// Ensure existing activities without message_index column are updated
// Check if the message_index column exists
$result = $db->query("PRAGMA table_info(activities)");
$hasMessageIndexColumn = false;
while ($row = $result->fetchArray()) {
    if ($row['name'] === 'message_index') {
        $hasMessageIndexColumn = true;
        break;
    }
}

if ($hasMessageIndexColumn) {
    // Update existing records to have a default message_index
    $db->exec("UPDATE activities SET message_index = 0 WHERE message_index IS NULL");
}

session_start();

// Handle PIN submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pin'])) {
    $input_pin = $_POST['pin'];

    // Check for user PIN
    $stmt = $db->prepare("SELECT id, username, role FROM users WHERE pin = ?");
    $stmt->bindValue(1, $input_pin);
    $result = $stmt->execute();

    if ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $_SESSION['user_id'] = $row['id'];
        $_SESSION['username'] = $row['username'];
        $_SESSION['role'] = $row['role'];
    } else {
        echo "<script>alert('Invalid PIN!'); window.location='index.php';</script>";
        exit;
    }
}

// Handle success logging - for success, we store it as a success type
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_success'])) {
    if (!isset($_SESSION['user_id'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $date = date('Y-m-d');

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

    $stmt = $db->prepare("INSERT INTO activities (user_id, date, type, message_index) VALUES (?, ?, 'success', ?)");
    $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $stmt->bindValue(3, $message_index, SQLITE3_INTEGER);
    $stmt->execute();
    echo "<script>window.location='index.php?success=1';</script>";
    exit;
}

// Handle failure logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_failure'])) {
    if (!isset($_SESSION['user_id'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $date = date('Y-m-d');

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

    $stmt = $db->prepare("INSERT INTO activities (user_id, date, type, message_index) VALUES (?, ?, ?, ?)");
    $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $stmt->bindValue(3, 'failure', SQLITE3_TEXT);
    $stmt->bindValue(4, $message_index, SQLITE3_INTEGER);
    $stmt->execute();
    echo "<script>window.location='index.php';</script>";
    exit;
}

// Handle past date failure logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_past_activity'])) {
    if (!isset($_SESSION['user_id'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $date = $_POST['past_date'];

    // Validate date format
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        echo "<script>alert('Invalid date format!'); window.location='index.php';</script>";
        exit;
    }

    // Check if activity already exists for this date
    $stmt = $db->prepare("SELECT id FROM activities WHERE user_id = ? AND date = ?");
    $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $result = $stmt->execute();
    $existing_record = $result->fetchArray(SQLITE3_ASSOC);

    // If record exists, delete it first to allow update
    if ($existing_record) {
        $delete_stmt = $db->prepare("DELETE FROM activities WHERE id = ?");
        $delete_stmt->bindValue(1, $existing_record['id'], SQLITE3_INTEGER);
        $delete_stmt->execute();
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

    $stmt = $db->prepare("INSERT INTO activities (user_id, date, type, message_index) VALUES (?, ?, ?, ?)");
    $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $stmt->bindValue(3, 'failure', SQLITE3_TEXT);
    $stmt->bindValue(4, $message_index, SQLITE3_INTEGER);
    $stmt->execute();
    echo "<script>window.location='index.php';</script>";
    exit;
}

// Handle past date success logging
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_past_success'])) {
    if (!isset($_SESSION['user_id'])) {
        echo "<script>alert('You must enter a PIN first!'); window.location='index.php';</script>";
        exit;
    }
    $user_id = $_SESSION['user_id'];
    $date = $_POST['past_date'];

    // Validate date format
    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
        echo "<script>alert('Invalid date format!'); window.location='index.php';</script>";
        exit;
    }

    // Check if activity already exists for this date
    $stmt = $db->prepare("SELECT id FROM activities WHERE user_id = ? AND date = ?");
    $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $result = $stmt->execute();
    $existing_record = $result->fetchArray(SQLITE3_ASSOC);

    // If record exists, delete it first to allow update
    if ($existing_record) {
        $delete_stmt = $db->prepare("DELETE FROM activities WHERE id = ?");
        $delete_stmt->bindValue(1, $existing_record['id'], SQLITE3_INTEGER);
        $delete_stmt->execute();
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

    $stmt = $db->prepare("INSERT INTO activities (user_id, date, type, message_index) VALUES (?, ?, ?, ?)");
    $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
    $stmt->bindValue(2, $date, SQLITE3_TEXT);
    $stmt->bindValue(3, 'success', SQLITE3_TEXT);
    $stmt->bindValue(4, $message_index, SQLITE3_INTEGER);
    $stmt->execute();
    echo "<script>window.location='index.php';</script>";
    exit;
}

// Get calendar data by user ID
function getActivityDates($user_id) {
    global $db;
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
        $stmt = $db->prepare("SELECT date, type FROM activities WHERE user_id = ?");
        $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $dates = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            // Only return failure dates for the calendar
            if ($row['type'] === 'failure') {
                $dates[] = $row['date'];
            }
        }
        return json_encode($dates);
    } else {
        // Fallback for databases without type column
        $stmt = $db->prepare("SELECT date FROM activities WHERE user_id = ?");
        $stmt->bindValue(1, $user_id, SQLITE3_INTEGER);
        $result = $stmt->execute();
        $dates = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $dates[] = $row['date'];
        }
        return json_encode($dates);
    }
}

// Get user ID by username
function getUserIdByUsername($username) {
    global $db;
    $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bindValue(1, $username);
    $result = $stmt->execute();
    $row = $result->fetchArray(SQLITE3_ASSOC);
    return $row ? $row['id'] : null;
}

// Get all users
function getAllUsers() {
    global $db;
    $result = $db->query("SELECT id, username, role FROM users ORDER BY username");
    $users = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $users[] = $row;
    }
    return $users;
}

// Add new user (admin only)
function addNewUser($username, $pin) {
    global $db;
    $stmt = $db->prepare("INSERT INTO users (username, pin, role) VALUES (?, ?, 'user')");
    $stmt->bindValue(1, $username);
    $stmt->bindValue(2, $pin);
    return $stmt->execute();
}

// Delete user (admin only)
function deleteUser($user_id) {
    global $db;
    // First delete all activities for this user
    $stmt = $db->prepare("DELETE FROM activities WHERE user_id = ?");
    $stmt->bindValue(1, $user_id);
    $stmt->execute();

    // Then delete the user
    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bindValue(1, $user_id);
    return $stmt->execute();
}

// Reset user records (admin only)
function resetUserRecords($user_id) {
    global $db;
    // Delete all activities for this user
    $stmt = $db->prepare("DELETE FROM activities WHERE user_id = ?");
    $stmt->bindValue(1, $user_id);
    return $stmt->execute();
}


// Update user role (admin only)
function updateUserRole($user_id, $role) {
    global $db;
    $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
    $stmt->bindValue(1, $role);
    $stmt->bindValue(2, $user_id);
    return $stmt->execute();
}

// Change user PIN (admin only)
function changeUserPin($user_id, $new_pin) {
    global $db;
    $stmt = $db->prepare("UPDATE users SET pin = ? WHERE id = ?");
    $stmt->bindValue(1, $new_pin);
    $stmt->bindValue(2, $user_id);
    return $stmt->execute();
}

// Get calendar permission for a viewer and owner
function getCalendarPermission($viewer_id, $owner_id) {
    global $db;
    $stmt = $db->prepare("SELECT permission_level FROM calendar_permissions WHERE viewer_id = ? AND owner_id = ?");
    $stmt->bindValue(1, $viewer_id);
    $stmt->bindValue(2, $owner_id);
    $result = $stmt->execute();
    $row = $result->fetchArray(SQLITE3_ASSOC);
    return $row ? $row['permission_level'] : 'none';
}

// Set calendar permission for a viewer and owner
function setCalendarPermission($viewer_id, $owner_id, $permission_level) {
    global $db;
    // Check if a permission record already exists
    $checkStmt = $db->prepare("SELECT id FROM calendar_permissions WHERE viewer_id = ? AND owner_id = ?");
    $checkStmt->bindValue(1, $viewer_id);
    $checkStmt->bindValue(2, $owner_id);
    $checkResult = $checkStmt->execute();
    $existing = $checkResult->fetchArray(SQLITE3_ASSOC);

    if ($existing) {
        // Update existing record
        $stmt = $db->prepare("UPDATE calendar_permissions SET permission_level = ? WHERE viewer_id = ? AND owner_id = ?");
        $stmt->bindValue(1, $permission_level);
        $stmt->bindValue(2, $viewer_id);
        $stmt->bindValue(3, $owner_id);
    } else {
        // Insert new record
        $stmt = $db->prepare("INSERT INTO calendar_permissions (viewer_id, owner_id, permission_level) VALUES (?, ?, ?)");
        $stmt->bindValue(1, $viewer_id);
        $stmt->bindValue(2, $owner_id);
        $stmt->bindValue(3, $permission_level);
    }
    return $stmt->execute();
}

// Get all calendar permissions for a user
function getCalendarPermissions($user_id) {
    global $db;
    $stmt = $db->prepare("
        SELECT cp.id, cp.viewer_id, cp.owner_id, cp.permission_level, u.username as owner_name
        FROM calendar_permissions cp
        JOIN users u ON cp.owner_id = u.id
        WHERE cp.viewer_id = ?
        ORDER BY u.username
    ");
    $stmt->bindValue(1, $user_id);
    $result = $stmt->execute();
    $permissions = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $permissions[] = $row;
    }
    return $permissions;
}

// Get all users except the given user
function getUsersExcept($exclude_user_id) {
    global $db;
    $stmt = $db->prepare("SELECT id, username FROM users WHERE id != ? ORDER BY username");
    $stmt->bindValue(1, $exclude_user_id);
    $result = $stmt->execute();
    $users = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $users[] = $row;
    }
    return $users;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hold the Line!</title>
    <!-- Icons for phones and favicon -->
    <link rel="icon" type="image/png" href="favicon.png">
    <link rel="apple-touch-icon" href="icon-192x192.png">
    <link rel="manifest" href="manifest.json">
    <!-- FullCalendar CSS and JS -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" />
    <!-- Material Symbols -->
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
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
            padding: 0;
            margin: 0;
        }

        .container {
            max-width: 100%;
            margin: 0;
            padding: 0;
        }

        .login-container {
            background-color: #1e1e1e;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 8px 16px rgba(0, 0, 0, 0.3);
        }

        /* New Login Page Styles */
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }

        .backdrop-blur-8 {
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .backdrop-blur-12 {
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }

        .pin-dot {
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .glass-button {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .glass-input-container {
            background: linear-gradient(180deg, rgba(37, 123, 244, 0.05) 0%, rgba(37, 123, 244, 0) 100%);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .dashboard-container {
            width: 100%;
        }

        /* Global Styles for New UI Design */
        .login-page {
            background: #0a0a0c;
            position: relative;
            overflow: hidden;
            border-radius: 0;
            box-shadow: none;
            padding: 0;
            display: flex;
            flex-direction: column;
            height: 100vh;
        }

        .login-header {
            display: flex;
            justify-content: space-between;
            width: 100%;
            padding: 24px;
            box-sizing: border-box;
        }

        .close-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            color: rgba(255,255,255,0.25);
        }

        .close-btn:hover {
            background: rgba(255,255,255,0.1);
        }

        .streak-badge {
            background: rgba(37, 123, 244, 0.1);
            border: 1px solid rgba(37, 123, 244, 0.2);
            border-radius: 24px;
            padding: 4px 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .streak-badge span:first-child {
            font-size: 14px;
            color: #257BF4;
        }

        .streak-badge span:last-child {
            font-size: 12px;
            font-weight: bold;
            color: #257BF4;
            letter-spacing: 0.08em;
        }

        .spacer {
            width: 40px;
            height: 40px;
        }

        .login-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 0 24px;
            margin-top: -40px;
        }

        .app-logo {
            margin-bottom: 16px;
            padding: 12px;
            border-radius: 20px;
            background: rgba(37, 123, 244, 0.2);
            border: 1px solid rgba(37, 123, 244, 0.3);
            box-shadow: 0 0 20px rgba(37, 123, 244, 0.3);
        }

        .app-logo span {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            font-size: 40px;
            color: #257BF4;
            display: block;
        }

        .welcome-title {
            color: white;
            font-size: 28px;
            font-weight: bold;
            line-height: 1.2;
            letter-spacing: -0.015em;
            text-align: center;
            margin-bottom: 8px;
        }

        .container {
            max-width: 100%;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background-color: #121212;
            color: #e0e0e0;
            min-height: 100vh;
            padding: 0;
            margin: 0;
        }

        .welcome-subtitle {
            color: rgba(255,255,255,0.6);
            font-size: 14px;
            font-weight: normal;
            line-height: 1.4;
            text-align: center;
            margin-bottom: 20px;
        }

        .pin-display {
            background: linear-gradient(180deg, rgba(37, 123, 244, 0.05) 0%, rgba(37, 123, 244, 0) 100%);
            backdrop-filter: blur(8px);
            display: flex;
            justify-content: center;
            gap: 12px;
            padding: 16px;
            border-radius: 20px;
            border: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 24px;
        }

        .pin-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .filled-dot {
            background: #257BF4;
            box-shadow: 0 0 8px rgba(37, 123, 244, 0.6);
        }

        .empty-dot {
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.3);
        }

        .keypad-form {
            width: 100%;
        }

        .keypad-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            width: 100%;
            padding: 0 12px;
            margin-bottom: 24px;
        }

        .login-page {
            background: radial-gradient(circle at top right, #111a2d 0%, #0a0a0c 100%);
            position: relative;
            overflow: hidden;
            border-radius: 0;
            box-shadow: none;
            padding: 0;
            display: flex;
            flex-direction: column;
            height: 100vh;
        }

        .login-container {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            height: 100vh;
            max-width: 100%;
            margin: 0;
            padding: 0;
        }

        .login-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 0 24px;
            flex: 1;
            overflow: hidden;
            min-height: 0; /* Allow flex child to shrink below its content height */
        }

        /* Add decorative background elements */
        .login-page::before {
            content: "";
            position: absolute;
            -z-index: -10;
            bottom: -10%;
            left: -20%;
            width: 400px;
            height: 400px;
            border-radius: 50%;
            background: rgba(37, 123, 244, 0.1);
            filter: blur(120px);
        }

        .login-page::after {
            content: "";
            position: absolute;
            -z-index: -10;
            top: 20%;
            right: -30%;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            background: rgba(37, 123, 244, 0.05);
            filter: blur(100px);
        }

        .keypad-btn {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            height: 70px;
            border-radius: 14px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            color: white;
        }

        .keypad-btn:hover {
            background: rgba(37, 123, 244, 0.3);
        }

        .keypad-btn:active {
            transform: scale(0.95);
            background: #257BF4;
        }

        .keypad-number {
            font-size: 22px;
            font-weight: 600;
            color: white;
        }

        .keypad-letter {
            font-size: 9px;
            color: rgba(255,255,255,0.6);
            font-weight: 500;
        }

        .face-btn {
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .face-btn span {
            font-size: 32px;
            color: rgba(255,255,255,0.8);
        }

        .backspace-btn {
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: rgba(255,255,255,0.8);
        }

        .backspace-btn span {
            font-size: 32px;
        }

        .login-actions {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }

        .login-btn {
            color: white;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.15em;
            font-size: 14px;
            width: 100%;
            padding: 12px;
            border-radius: 16px;
            background: linear-gradient(135deg, #257BF4, #1a6bc4);
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(37, 123, 244, 0.3);
        }

        .login-btn:hover {
            background: linear-gradient(135deg, #1a6bc4, #0f5bc4);
            box-shadow: 0 6px 16px rgba(37, 123, 244, 0.4);
            transform: translateY(-2px);
        }

        .forgot-pin-btn {
            color: rgba(255,255,255,0.19);
            font-size: 12px;
            font-weight: 500;
            background: none;
            border: none;
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .forgot-pin-btn:hover {
            color: rgba(255,255,255,0.5);
        }

        .home-indicator {
            height: 6px;
            width: 128px;
            background: rgba(255,255,255,0.2);
            border-radius: 100px;
            align-self: center;
            margin: 16px 0 8px;
        }

        /* Glassmorphism utility class */
        .glass-button {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .glass-input-container {
            background: linear-gradient(180deg, rgba(37, 123, 244, 0.05) 0%, rgba(37, 123, 244, 0) 100%);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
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
            <?php if (!isset($_SESSION['user_id'])): ?>
                <div class="login-container login-page">
                    <div class="login-content">
                        <!-- App Logo/Icon -->
                        <div class="app-logo">
                            <span class="material-symbols-outlined">check_circle</span>
                        </div>
                        <!-- App Title -->
                        <h2 class="welcome-title">Hold the Line!</h2>
                        <p class="welcome-subtitle">Enter your secure PIN to track your progress</p>

                        <!-- PIN Input Display (Glassmorphism Effect) -->
                        <div class="pin-display">
                            <!-- Empty dots -->
                            <div class="pin-dot empty-dot"></div>
                            <div class="pin-dot empty-dot"></div>
                            <div class="pin-dot empty-dot"></div>
                            <div class="pin-dot empty-dot"></div>
                        </div>

                        <!-- Numeric Keypad Grid -->
                        <form method="POST" class="keypad-form">
                            <div class="keypad-grid">
                                <!-- Numbers 1-9 -->
                                <button type="button" class="keypad-btn" onclick="appendDigit('1')">
                                    <span class="keypad-number">1</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('2')">
                                    <span class="keypad-number">2</span>
                                    <span class="keypad-letter">ABC</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('3')">
                                    <span class="keypad-number">3</span>
                                    <span class="keypad-letter">DEF</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('4')">
                                    <span class="keypad-number">4</span>
                                    <span class="keypad-letter">GHI</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('5')">
                                    <span class="keypad-number">5</span>
                                    <span class="keypad-letter">JKL</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('6')">
                                    <span class="keypad-number">6</span>
                                    <span class="keypad-letter">MNO</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('7')">
                                    <span class="keypad-number">7</span>
                                    <span class="keypad-letter">PQRS</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('8')">
                                    <span class="keypad-number">8</span>
                                    <span class="keypad-letter">TUV</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('9')">
                                    <span class="keypad-number">9</span>
                                    <span class="keypad-letter">WXYZ</span>
                                </button>
                                <!-- Bottom Row -->
                                <button type="button" class="keypad-btn face-btn">
                                    <span class="material-symbols-outlined">face</span>
                                </button>
                                <button type="button" class="keypad-btn" onclick="appendDigit('0')">
                                    <span class="keypad-number">0</span>
                                </button>
                                <button type="button" class="keypad-btn backspace-btn" onclick="backspace()">
                                    <span class="material-symbols-outlined">backspace</span>
                                </button>
                            </div>

                            <!-- Hidden input for PIN -->
                            <input type="hidden" name="pin" id="pinInput" required>

                            <!-- Bottom Actions -->
                            <div class="login-actions">
                                <button type="button" class="forgot-pin-btn">Forgot PIN?</button>
                            </div>
                        </form>
                    </div>
                    <!-- iOS Home Indicator -->
                    <div class="home-indicator"></div>
                </div>

                <script>
                    let currentPin = '';

                    function appendDigit(digit) {
                        if (currentPin.length < 4) {
                            currentPin += digit;
                            updatePinDisplay();

                            if (currentPin.length === 4) {
                                document.getElementById('pinInput').value = currentPin;
                                document.querySelector('form').submit();
                            }
                        }
                    }

                    function backspace() {
                        if (currentPin.length > 0) {
                            currentPin = currentPin.slice(0, -1);
                            updatePinDisplay();
                        }
                    }

                    function updatePinDisplay() {
                        const dots = document.querySelectorAll('.pin-dot');
                        for (let i = 0; i < dots.length; i++) {
                            if (i < currentPin.length) {
                                dots[i].className = 'pin-dot filled-dot';
                            } else {
                                dots[i].className = 'pin-dot empty-dot';
                            }
                        }
                    }
                </script>
            <?php else:
                $current_user_id = $_SESSION['user_id'];
                $current_username = $_SESSION['username'];
                $current_role = $_SESSION['role'];
            ?>
                <button class="settings-btn" onclick="document.getElementById('settingsModal').style.display='block'">
                    <i class="fas fa-cog"></i>
                </button>
                
                <div class="welcome-section">
                    <div class="welcome-text">Welcome, <?php echo htmlspecialchars($current_username); ?>!</div>
                    <?php if($current_role === 'admin'): ?>
                        <div style="color: #ff9800; font-weight: bold;">(Admin)</div>
                    <?php endif; ?>

                    <?php
                    // Calculate streak and stats - for habit tracker, streak is consecutive days without failure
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
                        // Use the type column to get only failures
                        $stmt = $db->prepare("SELECT date FROM activities WHERE user_id = ? AND type = 'failure' ORDER BY date DESC");
                        $stmt->bindValue(1, $current_user_id);
                        $result = $stmt->execute();
                        $failure_dates = [];
                        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                            $failure_dates[] = $row['date'];
                        }
                    } else {
                        // Fallback for databases without type column
                        $stmt = $db->prepare("SELECT date FROM activities WHERE user_id = ? ORDER BY date DESC");
                        $stmt->bindValue(1, $current_user_id);
                        $result = $stmt->execute();
                        $failure_dates = [];
                        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                            $failure_dates[] = $row['date'];
                        }
                    }

                    // NEW STREAK CALCULATION LOGIC - COMPLETE REWORK
                    // Get all activity dates for this user with their types
                    $stmt = $db->prepare("SELECT date, type FROM activities WHERE user_id = ? ORDER BY date ASC");
                    $stmt->bindValue(1, $current_user_id);
                    $result = $stmt->execute();
                    $all_activities = [];
                    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                        $all_activities[$row['date']] = $row['type'];
                    }

                    // Find the first failure date to establish the start of tracking
                    $first_failure_date = null;
                    foreach ($all_activities as $date => $type) {
                        if ($type === 'failure') {
                            $first_failure_date = $date;
                            break;
                        }
                    }

                    // If no failures exist, streak is 0
                    if (!$first_failure_date) {
                        $streak = 0;
                    } else {
                        // Calculate current streak: count consecutive days without failure backwards from today if there's a success record for today, otherwise yesterday
                        $today = new DateTime();
                        $today_str = $today->format('Y-m-d');
                        $yesterday = clone $today;
                        $yesterday->modify('-1 day');

                        // Check if there's a success record for today in the database
                        $today_has_success = isset($all_activities[$today_str]) && $all_activities[$today_str] === 'success';
                        $end_date = $today_has_success ? $today : $yesterday;

                        $current_streak = 0;
                        $check_date = clone $end_date;
                        $start_date = new DateTime($first_failure_date);

                        // Count backwards from end_date until we hit a failure or the start date
                        while ($check_date >= $start_date) {
                            $check_date_str = $check_date->format('Y-m-d');

                            // If this date has a failure, break the streak
                            if (isset($all_activities[$check_date_str]) && $all_activities[$check_date_str] === 'failure') {
                                break;
                            }

                            // Increment streak (either success or no record for the day)
                            $current_streak++;

                            // Move to previous day
                            $check_date->modify('-1 day');
                        }

                        $streak = $current_streak;
                    }

                    // NEW SUCCESS DAYS CALCULATION LOGIC - COMPLETE REWORK
                    // Using the same all_activities array from the current streak calculation
                    $total_days = 0;

                    if ($first_failure_date) {
                        // Calculate from first failure date to today if there's a success record for today, otherwise yesterday
                        $start_date = new DateTime($first_failure_date);
                        $today = new DateTime();
                        $today_str = $today->format('Y-m-d');
                        $yesterday = clone $today;
                        $yesterday->modify('-1 day');

                        // Check if there's a success record for today in the database
                        $today_has_success = isset($all_activities[$today_str]) && $all_activities[$today_str] === 'success';
                        $end_date = $today_has_success ? $today : $yesterday;

                        // Count all days from start date to end date that are not failures
                        $current_date = clone $start_date;
                        while ($current_date <= $end_date) {
                            $date_str = $current_date->format('Y-m-d');

                            // If this date exists in activities and is a failure, don't count it
                            // Otherwise, count it as a success day (either success or unmarked)
                            if (!isset($all_activities[$date_str]) || $all_activities[$date_str] !== 'failure') {
                                $total_days++;
                            }

                            $current_date->modify('+1 day');
                        }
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
                            <div>Current Streak</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 1.2rem; font-weight: bold; color: #4CAF50;"><?php echo $total_days; ?></div>
                            <div>Success Days</div>
                        </div>
                    </div>

                    <?php
                    // NEW LONGEST STREAK CALCULATION LOGIC - COMPLETE REWORK
                    $longest_streak = 0;

                    if ($first_failure_date) {
                        // Calculate longest streak by finding the longest sequence of consecutive days without failure
                        $start_date = new DateTime($first_failure_date);
                        $today = new DateTime();
                        $today_str = $today->format('Y-m-d');
                        $yesterday = clone $today;
                        $yesterday->modify('-1 day');

                        // Check if there's a success record for today in the database
                        $today_has_success = isset($all_activities[$today_str]) && $all_activities[$today_str] === 'success';
                        $end_date = $today_has_success ? $today : $yesterday;

                        $current_streak = 0;
                        $max_streak = 0;

                        // Go from start date to end date
                        $current_date = clone $start_date;
                        while ($current_date <= $end_date) {
                            $date_str = $current_date->format('Y-m-d');

                            // If this date has a failure, break the current streak
                            if (isset($all_activities[$date_str]) && $all_activities[$date_str] === 'failure') {
                                // End current streak and update max if needed
                                if ($current_streak > $max_streak) {
                                    $max_streak = $current_streak;
                                }
                                $current_streak = 0; // Reset current streak
                            } else {
                                // No failure, continue streak (success or unmarked day)
                                $current_streak++;
                            }

                            $current_date->modify('+1 day');
                        }

                        // Don't forget to check the final streak
                        if ($current_streak > $max_streak) {
                            $max_streak = $current_streak;
                        }

                        $longest_streak = $max_streak;
                    }
                    ?>

                    <div style="display: flex; justify-content: space-around; margin-top: 10px;">
                        <div style="text-align: center;">
                            <div style="font-size: 1.2rem; font-weight: bold; color: #FF9800;"><?php echo $longest_streak; ?></div>
                            <div>Longest Streak</div>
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
                    $stmt = $db->prepare("SELECT id FROM activities WHERE user_id = ? AND date = ? AND type = 'failure'");
                    $stmt->bindValue(1, $current_user_id, SQLITE3_INTEGER);
                    $stmt->bindValue(2, $today, SQLITE3_TEXT);
                    $result = $stmt->execute();
                    $today_has_failure = $result->fetchArray(SQLITE3_ASSOC) !== false;

                    // Also check for success records (in case user manually added one)
                    $stmt = $db->prepare("SELECT id FROM activities WHERE user_id = ? AND date = ? AND type = 'success'");
                    $stmt->bindValue(1, $current_user_id, SQLITE3_INTEGER);
                    $stmt->bindValue(2, $today, SQLITE3_TEXT);
                    $result = $stmt->execute();
                    $today_has_success = $result->fetchArray(SQLITE3_ASSOC) !== false;

                    $today_recorded = $today_has_failure || $today_has_success;
                } else {
                    // Fallback for databases without type column - check for any record
                    $stmt = $db->prepare("SELECT id FROM activities WHERE user_id = ? AND date = ?");
                    $stmt->bindValue(1, $current_user_id, SQLITE3_INTEGER);
                    $stmt->bindValue(2, $today, SQLITE3_TEXT);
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
                    $success_messages = array_values($success_messages); // Re-index array

                    if (!empty($success_messages)) {
                        $random_message = $success_messages[array_rand($success_messages)];
                    } else {
                        $random_message = "Great job staying strong today!";
                    }

                    echo '<div style="background-color: #2d2d2d; padding: 20px; border-radius: 12px; margin-bottom: 20px; text-align: center;">';
                    echo '<div style="font-size: 1.4rem; color: #4CAF50; margin-bottom: 10px;"><i class="fas fa-check-circle"></i></div>'; // Green icon for success
                    echo '<div style="font-size: 1.2rem; color: #e0e0e0;">' . htmlspecialchars($random_message) . '</div>';
                    echo '</div>';
                } else {
                    // Check if today has an activity record and get the stored message
                    $stmt = $db->prepare("SELECT type, message_index FROM activities WHERE user_id = ? AND date = ?");
                    $stmt->bindValue(1, $current_user_id, SQLITE3_INTEGER);
                    $stmt->bindValue(2, $today, SQLITE3_TEXT);
                    $result = $stmt->execute();
                    $today_activity = $result->fetchArray(SQLITE3_ASSOC);

                    if ($today_activity) {
                        $activity_type = $today_activity['type'];
                        $message_index = $today_activity['message_index'];

                        // Load messages
                        $messages = file('messages.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

                        if ($activity_type === 'success') {
                            $filtered_messages = array_filter($messages, function($line) {
                                return strpos($line, 'success:') === 0;
                            });
                            $filtered_messages = array_values($filtered_messages); // Re-index array

                            if (isset($filtered_messages[$message_index])) {
                                $stored_message = substr($filtered_messages[$message_index], 8); // Remove 'success:' prefix
                            } else {
                                $stored_message = "Great job staying strong today!";
                            }

                            echo '<div style="background-color: #2d2d2d; padding: 20px; border-radius: 12px; margin-bottom: 20px; text-align: center;">';
                            echo '<div style="font-size: 1.4rem; color: #4CAF50; margin-bottom: 10px;"><i class="fas fa-check-circle"></i></div>'; // Green icon for success
                            echo '<div style="font-size: 1.2rem; color: #e0e0e0;">' . htmlspecialchars($stored_message) . '</div>';
                            echo '</div>';
                        } else { // failure
                            $filtered_messages = array_filter($messages, function($line) {
                                return strpos($line, 'failure:') === 0;
                            });
                            $filtered_messages = array_values($filtered_messages); // Re-index array

                            if (isset($filtered_messages[$message_index])) {
                                $stored_message = substr($filtered_messages[$message_index], 8); // Remove 'failure:' prefix
                            } else {
                                $stored_message = "Tomorrow is a new opportunity!";
                            }

                            echo '<div style="background-color: #2d2d2d; padding: 20px; border-radius: 12px; margin-bottom: 20px; text-align: center;">';
                            echo '<div style="font-size: 1.4rem; color: #FF5722; margin-bottom: 10px;"><i class="fas fa-exclamation-circle"></i></div>'; // Orange icon for failure
                            echo '<div style="font-size: 1.2rem; color: #e0e0e0;">' . htmlspecialchars($stored_message) . '</div>';
                            echo '</div>';
                        }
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
                }
                ?>

                <!-- Secondary Buttons -->
                <a href="index.php?view=<?php echo urlencode($current_username); ?>" class="secondary-btn">
                    <i class="fas fa-calendar-alt"></i> Show My Calendar
                </a>

                <!-- Display calendars user has access to -->
                <?php foreach(getAllUsers() as $user): ?>
                    <?php if($user['username'] !== $current_username): ?>
                        <?php
                        $permission = getCalendarPermission($current_user_id, $user['id']);
                        if ($permission === 'view' || $current_role === 'admin') {
                        ?>
                            <a href="index.php?view=<?php echo urlencode($user['username']); ?>" class="secondary-btn">
                                <i class="fas fa-calendar"></i> Show <?php echo htmlspecialchars($user['username']); ?>'s Calendar
                            </a>
                        <?php
                        }
                        ?>
                    <?php endif; ?>
                <?php endforeach; ?>

                <!-- Logout button -->
                <a href="index.php?logout=1" class="secondary-btn" style="margin-top: 15px; text-align: center;">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>

                <!-- Admin panel (only visible to admin) -->
                <?php if($current_role === 'admin'): ?>
                    <div class="admin-panel">
                        <h3>Admin Panel</h3>

                        <!-- Add new user form -->
                        <form method="POST" action="?action=add_user" class="form-group">
                            <label>Add New User:</label>
                            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 5px;">
                                <input type="text" name="new_username" placeholder="Username" required style="padding: 10px;">
                                <input type="text" name="new_pin" placeholder="PIN (4+ digits)" required style="padding: 10px;">
                                <button type="submit" style="padding: 10px;">Add</button>
                            </div>
                        </form>

                        <!-- User list -->
                        <h4>Manage Users</h4>
                        <div class="user-list">
                            <?php foreach(getAllUsers() as $user): ?>
                                <?php if($user['username'] !== 'admin'): ?>
                                <div class="user-item">
                                    <div>
                                        <strong><?php echo htmlspecialchars($user['username']); ?></strong>
                                        <?php if($user['role'] === 'admin'): ?>
                                            <span style="color: #ff9800;">(Admin)</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="user-actions">
                                        <a href="index.php?view=<?php echo urlencode($user['username']); ?>" class="btn-small" style="padding: 6px 10px; font-size: 0.9rem;">
                                            View
                                        </a>
                                        <?php if($user['id'] !== $current_user_id): ?>
                                            <form method="POST" action="?action=update_role" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <select name="role" onchange="this.form.submit();" style="padding: 5px; font-size: 0.8rem;">
                                                    <option value="user" <?php echo $user['role'] === 'user' ? 'selected' : ''; ?>>User</option>
                                                    <option value="admin" <?php echo $user['role'] === 'admin' ? 'selected' : ''; ?>>Admin</option>
                                                </select>
                                            </form>
                                            <form method="POST" action="?action=change_pin" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <input type="password" name="new_pin" placeholder="New PIN" style="width: 80px; font-size: 0.8rem; padding: 5px;" required>
                                                <button type="submit" style="padding: 5px 8px; font-size: 0.8rem;">PIN</button>
                                            </form>
                                            <form method="POST" action="?action=reset_user_records" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <button type="submit" style="padding: 5px 8px; font-size: 0.8rem; background-color: #FF9800;">Reset</button>
                                            </form>
                                            <form method="POST" action="?action=delete_user" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <button type="submit" style="padding: 5px 8px; font-size: 0.8rem; background-color: #f44336;">Del</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" action="?action=change_pin" style="display: inline;">
                                                <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                                <input type="password" name="new_pin" placeholder="New PIN" style="width: 80px; font-size: 0.8rem; padding: 5px;" required>
                                                <button type="submit" style="padding: 5px 8px; font-size: 0.8rem;">PIN</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <!-- Calendar Permissions Management -->
                        <h4>Calendar Permissions</h4>
                        <?php $allUsers = getAllUsers(); ?>
                        <?php foreach($allUsers as $user): ?>
                            <?php if($user['username'] !== 'admin'): ?>
                                <div class="user-item">
                                    <div style="width: 150px; font-weight: bold;"><?php echo htmlspecialchars($user['username']); ?> can view:</div>
                                    <div style="flex-grow: 1; display: flex; flex-wrap: wrap; gap: 15px; justify-content: flex-end;">
                                        <?php foreach($allUsers as $owner): ?>
                                            <?php if($owner['username'] !== 'admin'): ?>
                                                <?php
                                                $permission = getCalendarPermission($user['id'], $owner['id']);
                                                $checked = ($permission === 'view') ? 'checked' : '';
                                                ?>
                                                <div style="display: flex; align-items: center; gap: 5px;">
                                                    <input type="checkbox"
                                                           id="perm_<?php echo $user['id']; ?>_<?php echo $owner['id']; ?>"
                                                           <?php echo $checked; ?>
                                                           onchange="updatePermission(<?php echo $user['id']; ?>, <?php echo $owner['id']; ?>, this.checked)">
                                                    <label for="perm_<?php echo $user['id']; ?>_<?php echo $owner['id']; ?>" style="margin: 0;"><?php echo htmlspecialchars($owner['username']); ?></label>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php else:
            $view_user = $_GET['view'];

            // Check if user can view this calendar based on permissions
            $current_user_id = $_SESSION['user_id'];
            $view_user_id = getUserIdByUsername($view_user);

            // If it's an "all" view request, only admins can access it
            if ($view_user === 'all') {
                if ($current_role !== 'admin') {
                    echo "<div class='calendar-container'><p>Unauthorized to view this calendar.</p>";
                    echo '<a href="index.php" class="back-button"><i class="fas fa-arrow-left"></i> Back to Main</a></div>';
                    exit;
                }
            }
            // If viewing own calendar, allow
            elseif ($view_user === $current_username) {
                // Allow - user can view own calendar
            }
            // If not viewing own calendar, check permissions
            else {
                $permission = getCalendarPermission($current_user_id, $view_user_id);
                if ($permission !== 'view' && $current_role !== 'admin') {
                    echo "<div class='calendar-container'><p>Unauthorized to view this calendar.</p>";
                    echo '<a href="index.php" class="back-button"><i class="fas fa-arrow-left"></i> Back to Main</a></div>';
                    exit;
                }
            }

            // Special handling for "all" calendars view (admin only)
            if($view_user === 'all' && $current_role === 'admin'):
        ?>
                <h2>All Users' Calendars</h2>
                <?php foreach(getAllUsers() as $user): ?>
                    <?php if($user['username'] !== 'admin'): ?>
                        <h3><?php echo htmlspecialchars($user['username']); ?>'s Calendar</h3>
                        <div id="calendar-<?php echo $user['id']; ?>"></div>
                        <script>
                            document.addEventListener('DOMContentLoaded', function () {
                                var calendarEl = document.getElementById('calendar-<?php echo $user['id']; ?>');
                                if (calendarEl) {
                                    var calendar = new FullCalendar.Calendar(calendarEl, {
                                        initialView: 'dayGridMonth',
                                        headerToolbar: {
                                            left: 'prev,next today',
                                            center: 'title',
                                            right: 'dayGridMonth,timeGridWeek,timeGridDay'
                                        },
                                        themeSystem: 'standard',
                                        events: <?php echo getActivityDates($user['id']); ?>.map(date => ({
                                            title: 'Activity',
                                            start: date,
                                            allDay: true,
                                            backgroundColor: '#1e88e5',
                                            borderColor: '#1e88e5'
                                        }))
                                    });
                                    calendar.render();
                                }
                            });
                        </script>
                    <?php endif; ?>
                <?php endforeach; ?>
                <a href="index.php" class="back-button"><i class="fas fa-arrow-left"></i> Back to Main</a>

            <?php else:
                $view_user_id = getUserIdByUsername($view_user);
                if (!$view_user_id) {
                    echo "<div class='calendar-container'><p>User not found.</p>";
                    echo '<a href="index.php" class="back-button">Back to Main</a></div>';
                    exit;
                }
            ?>
                <h2><?php echo htmlspecialchars($view_user); ?>'s Calendar</h2>

                <div id="calendar" class="calendar-container"></div>
                <a href="index.php" class="back-button"><i class="fas fa-arrow-left"></i> Back to Main</a>

                <!-- Context Menu for marking days -->
                <div id="contextMenu" class="context-menu" style="display: none; position: absolute; background-color: #2d2d2d; border: 1px solid #444; border-radius: 8px; padding: 10px; z-index: 1000; box-shadow: 0 4px 8px rgba(0,0,0,0.3);">
                    <button id="markFailureBtn" style="width: 100%; padding: 10px; background: linear-gradient(135deg, #FF8C00, #FF4500); color: white; border: none; border-radius: 6px; cursor: pointer; margin-bottom: 5px;">Mark as Failure</button>
                    <button id="markSuccessBtn" style="width: 100%; padding: 10px; background: linear-gradient(135deg, #4CAF50, #2E7D32); color: white; border: none; border-radius: 6px; cursor: pointer; margin-bottom: 5px;">Mark as Success</button>
                    <button id="cancelBtn" style="width: 100%; padding: 10px; background-color: #555; color: white; border: none; border-radius: 6px; cursor: pointer;">Cancel</button>
                </div>

                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        var calendarEl = document.getElementById('calendar');
                        var selectedDate = null;
                        var contextMenu = document.getElementById('contextMenu');
                        var markFailureBtn = document.getElementById('markFailureBtn');
                        var markSuccessBtn = document.getElementById('markSuccessBtn');
                        var cancelBtn = document.getElementById('cancelBtn');

                        // Get the current user's ID to determine if they can edit
                        var currentUser = <?php echo $current_user_id; ?>;
                        var viewUserId = <?php echo $view_user_id; ?>;
                        var canEdit = (currentUser == viewUserId); // Only allow editing own calendar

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
                                        $stmt = $db->prepare("SELECT date, type FROM activities WHERE user_id = ? ORDER BY date ASC");
                                        $stmt->bindValue(1, $view_user_id);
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
                                        $stmt = $db->prepare("SELECT date FROM activities WHERE user_id = ? ORDER BY date ASC");
                                        $stmt->bindValue(1, $view_user_id);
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

                                    // Update context menu options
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
                        markFailureBtn.addEventListener('click', function() {
                            if (selectedDate) {
                                // Submit form to record the day as failure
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

                        markSuccessBtn.addEventListener('click', function() {
                            if (selectedDate) {
                                // Submit form to record the day as success
                                var form = document.createElement('form');
                                form.method = 'POST';
                                form.style.display = 'none';

                                var dateInput = document.createElement('input');
                                dateInput.type = 'hidden';
                                dateInput.name = 'past_date';
                                dateInput.value = selectedDate;

                                var submitInput = document.createElement('input');
                                submitInput.type = 'hidden';
                                submitInput.name = 'mark_past_success';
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
        <?php endif; ?>
    </div>

    <!-- Settings Modal -->
    <div id="settingsModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="document.getElementById('settingsModal').style.display='none'">&times;</span>
            <h3>Change Password</h3>
            <form method="POST" action="?action=change_own_password">
                <div class="form-group">
                    <label for="new_pin">New PIN (4+ digits)</label>
                    <input type="password" name="new_pin" id="new_pin" placeholder="New PIN" required>
                </div>
                <div class="form-group">
                    <label for="confirm_new_pin">Confirm New PIN</label>
                    <input type="password" name="confirm_new_pin" id="confirm_new_pin" placeholder="Confirm PIN" required>
                </div>
                <button type="submit" name="change_own_password" class="main-action-btn" style="margin-top: 10px;">Update PIN</button>
            </form>
        </div>
    </div>

    <script>
        function updatePermission(viewerId, ownerId, isChecked) {
            // Create a temporary form and submit it
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '?action=set_permission_simple';

            const viewerInput = document.createElement('input');
            viewerInput.type = 'hidden';
            viewerInput.name = 'user_who';
            viewerInput.value = viewerId;

            const ownerInput = document.createElement('input');
            ownerInput.type = 'hidden';
            ownerInput.name = 'user_whose';
            ownerInput.value = ownerId;

            const permInput = document.createElement('input');
            permInput.type = 'hidden';
            permInput.name = 'permission_level';
            permInput.value = isChecked ? 'view' : 'none';

            form.appendChild(viewerInput);
            form.appendChild(ownerInput);
            form.appendChild(permInput);
            document.body.appendChild(form);
            form.submit();
        }
        
        // Close modal when clicking outside of it
        window.onclick = function(event) {
            var modal = document.getElementById('settingsModal');
            if (event.target == modal) {
                modal.style.display = "none";
            }
        }
    </script>
</body>
</html>
<?php
// Handle user's own password change (available to all users)
if (isset($_POST['change_own_password'])) {
    $new_pin = trim($_POST['new_pin']);
    $confirm_new_pin = trim($_POST['confirm_new_pin']);

    if ($new_pin !== $confirm_new_pin) {
        echo "<script>alert('New PINs do not match!'); window.location='index.php';</script>";
    } elseif (!empty($new_pin) && strlen($new_pin) >= 4) {
        changeUserPin($_SESSION['user_id'], $new_pin);
        echo "<script>window.location='index.php';</script>";
    } else {
        echo "<script>alert('Invalid PIN. PIN must be at least 4 digits.'); window.location='index.php';</script>";
    }
}

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_SESSION['role'] === 'admin') {
        if (isset($_GET['action']) && $_GET['action'] === 'add_user') {
            $new_username = trim($_POST['new_username']);
            $new_pin = trim($_POST['new_pin']);

            if (!empty($new_username) && !empty($new_pin) && strlen($new_pin) >= 4) {
                addNewUser($new_username, $new_pin);
                echo "<script>alert('User added successfully!'); window.location='index.php';</script>";
            } else {
                echo "<script>alert('Invalid username or PIN. PIN must be at least 4 digits.'); window.location='index.php';</script>";
            }
        } elseif (isset($_GET['action']) && $_GET['action'] === 'delete_user') {
            $user_id = (int)$_POST['user_id'];
            if ($user_id !== $_SESSION['user_id']) { // Prevent admin from deleting themselves
                deleteUser($user_id);
                echo "<script>window.location='index.php';</script>";
            }
        } elseif (isset($_GET['action']) && $_GET['action'] === 'reset_user_records') {
            $user_id = (int)$_POST['user_id'];
            resetUserRecords($user_id);
            echo "<script>window.location='index.php';</script>";
        } elseif (isset($_GET['action']) && $_GET['action'] === 'update_role') {
            $user_id = (int)$_POST['user_id'];
            $role = $_POST['role'] === 'admin' ? 'admin' : 'user';

            // Prevent changing own role to prevent getting locked out
            if ($user_id !== $_SESSION['user_id']) {
                updateUserRole($user_id, $role);
                echo "<script>window.location='index.php';</script>";
            }
        } elseif (isset($_GET['action']) && $_GET['action'] === 'change_pin') {
            $user_id = (int)$_POST['user_id'];
            $new_pin = trim($_POST['new_pin']);

            if (!empty($new_pin) && strlen($new_pin) >= 4) {
                changeUserPin($user_id, $new_pin);
                echo "<script>window.location='index.php';</script>";
            } else {
                echo "<script>alert('Invalid PIN. PIN must be at least 4 digits.'); window.location='index.php';</script>";
            }
        } elseif (isset($_GET['action']) && $_GET['action'] === 'set_permission') {
            $user_who = (int)$_POST['user_who'];
            $user_whose = (int)$_POST['user_whose'];
            $permission_level = $_POST['permission_level'];

            setCalendarPermission($user_who, $user_whose, $permission_level);
            echo "<script>window.location='index.php';</script>";
        } elseif (isset($_GET['action']) && $_GET['action'] === 'remove_permission') {
            $perm_id = (int)$_POST['perm_id'];

            $db->exec("DELETE FROM calendar_permissions WHERE id = $perm_id");
            echo "<script>window.location='index.php';</script>";
        } elseif (isset($_GET['action']) && $_GET['action'] === 'set_permission_simple') {
            $user_who = (int)$_POST['user_who'];
            $user_whose = (int)$_POST['user_whose'];
            $permission_level = $_POST['permission_level'];

            setCalendarPermission($user_who, $user_whose, $permission_level);
            echo "<script>window.location='index.php';</script>";
        }
    }
}

// Logout script
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['logout'])) {
    session_destroy();
    echo "<script>window.location='index.php';</script>";
    exit;
}
?>