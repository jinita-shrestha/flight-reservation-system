<?php
// admin_home.php
require_once 'utility_functions.php';
checkSession();
if (!is_admin_user($_SESSION['username'])) {
    die("Access denied. Admins only.");
}
ob_start();
?>
<h2>Admin Dashboard</h2>
<p>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</p>
<p>Select an option from the sidebar to manage customers, enter seating grades, etc.</p>
<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
