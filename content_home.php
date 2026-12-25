<?php
// content_home.php
require_once 'utility_functions.php';
checkSession();
ob_start();
?>
<h2>Home</h2>
<p>Welcome to the Flight Reservation System. Use the sidebar to navigate through available options.</p>
<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
