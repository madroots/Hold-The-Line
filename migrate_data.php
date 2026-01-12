<?php
// Migration script for Hold the Line!
$db = new SQLite3('activities.db');

// Create the new users table structure (if not already created)
$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY, 
    username TEXT UNIQUE, 
    pin TEXT, 
    role TEXT DEFAULT 'user'
)");

$db->exec("CREATE TABLE IF NOT EXISTS activities (
    id INTEGER PRIMARY KEY, 
    user_id INTEGER, 
    date TEXT,
    FOREIGN KEY (user_id) REFERENCES users (id)
)");

// Check if users table is empty and populate with defaults if needed
$userCount = $db->querySingle("SELECT COUNT(*) FROM users");
if ($userCount == 0) {
    $stmt = $db->prepare("INSERT INTO users (username, pin, role) VALUES (?, ?, ?)");
    
    // Admin user
    $stmt->bindValue(1, 'admin');
    $stmt->bindValue(2, '0000');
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
}

// Migrate existing data from old format to new format
$result = $db->query("SELECT name, date FROM activities WHERE user_id IS NULL OR user_id = ''");
if ($result) {
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $username = $row['name'];
        $date = $row['date'];
        
        // Get user ID for this username
        $userStmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $userStmt->bindValue(1, $username);
        $userResult = $userStmt->execute();
        $userRow = $userResult->fetchArray(SQLITE3_ASSOC);
        
        if ($userRow) {
            $userId = $userRow['id'];
            // Insert activity with user_id
            $insertStmt = $db->prepare("INSERT INTO activities (user_id, date) VALUES (?, ?)");
            $insertStmt->bindValue(1, $userId, SQLITE3_INTEGER);
            $insertStmt->bindValue(2, $date, SQLITE3_TEXT);
            $insertStmt->execute();
        }
    }
    
    // Remove old data with string names (not user_id)
    $db->exec("DELETE FROM activities WHERE user_id IS NULL OR user_id = '' OR name IS NOT NULL");
}

echo "Data migration completed successfully!";
?>