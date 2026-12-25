<?php
// content_dashboard.php
require_once 'utility_functions.php';
checkSession();
ob_start();
?>
<h2>Dashboard</h2>
<p>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>. Select an option from the sidebar.</p>
<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
