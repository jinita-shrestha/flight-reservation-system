<?php
// utility_functions.php
// Utility functions for CMSC 4003/5043 Project Part 2

function getDbConnection() {
    // Use the provided Oracle credentials and connection string.
    $conn = oci_connect("", "", "");
    if (!$conn) {
        $error = oci_error();
        die("Database connection failed: " . htmlentities($error['message']));
    }
    return $conn;
}

function checkSession() {
    session_start();
    if (!isset($_SESSION['username'])) {
        header("Location: login.html");
        exit;
    }
}

function is_admin_user($username) {
    $conn = getDbConnection();
    $query = "SELECT user_role FROM app_users WHERE username = :username";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":username", $username);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    if ($row) {
        $role = strtolower($row['USER_ROLE']);
        return ($role === 'admin' || $role === 'hybrid');
    }
    return false;
}

function is_regular_user($username) {
    $conn = getDbConnection();
    $query = "SELECT user_role FROM app_users WHERE username = :username";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":username", $username);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    oci_close($conn);
    if ($row) {
        return (strtolower($row['USER_ROLE']) === 'regular');
    }
    return false;
}
?>
