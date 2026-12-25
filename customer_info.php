<?php
// customer_info.php
require_once 'utility_functions.php';
checkSession();
$conn = getDbConnection();
$username = $_SESSION['username'];
$query = "SELECT username, first_name, last_name, phone, customer_type, state_or_country, diamond_status 
          FROM app_users WHERE username = :username";
$stmt = oci_parse($conn, $query);
oci_bind_by_name($stmt, ":username", $username);
oci_execute($stmt);
$userInfo = oci_fetch_assoc($stmt);
oci_free_statement($stmt);
oci_close($conn);

ob_start();
?>
<h2>My Personal Information</h2>
<p><strong>Username:</strong> <?php echo htmlspecialchars($userInfo['USERNAME']); ?></p>
<p><strong>Name:</strong> <?php echo htmlspecialchars($userInfo['FIRST_NAME'] . " " . $userInfo['LAST_NAME']); ?></p>
<p><strong>Phone:</strong> <?php echo htmlspecialchars($userInfo['PHONE']); ?></p>
<p><strong>Customer Type:</strong> <?php echo htmlspecialchars($userInfo['CUSTOMER_TYPE']); ?></p>
<p><strong>State/Country:</strong> <?php echo htmlspecialchars($userInfo['STATE_OR_COUNTRY']); ?></p>
<p><strong>Diamond Status:</strong> <?php echo $userInfo['DIAMOND_STATUS'] ? 'Yes' : 'No'; ?></p>
<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
