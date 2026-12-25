<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);



require_once 'utility_functions.php';

session_start();

$username = trim($_POST['username']);
$password = trim($_POST['password']);

$conn = getDbConnection();

$query = "SELECT username, password, user_role FROM app_users WHERE username = :username";
$stmt = oci_parse($conn, $query);
oci_bind_by_name($stmt, ":username", $username);
oci_execute($stmt);
$row = oci_fetch_assoc($stmt);
oci_free_statement($stmt);
oci_close($conn);

if ($row && $row['PASSWORD'] === $password) {
    $_SESSION['username'] = $row['USERNAME'];
    $_SESSION['user_role'] = strtolower($row['USER_ROLE']);

    // Redirect to layout with proper page based on role
    $defaultPage = ($_SESSION['user_role'] == 'admin' || $_SESSION['user_role'] == 'hybrid') 
                   ? 'admin_home' 
                   : 'customer_info';

    header("Location: layout.php?page=" . urlencode($defaultPage));
    exit;
} else {
    echo "Invalid username or password. <a href='login.html'>Try again</a>";
}
?>
