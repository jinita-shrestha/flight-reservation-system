<?php
// content_change_password.php
require_once 'utility_functions.php';
checkSession();
$conn = getDbConnection();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_SESSION['username'];
    $old_pass = $_POST['old_password'];
    $new_pass = $_POST['new_password'];
    
    // Verify the old password.
    $query = "SELECT password FROM app_users WHERE username = :username";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":username", $username);
    oci_execute($stmt);
    $row = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);
    
    if ($row && $row['PASSWORD'] === $old_pass) {
        if ($old_pass !== $new_pass) {
            $updateQuery = "UPDATE app_users SET password = :new_pass WHERE username = :username";
            $stmtUpdate = oci_parse($conn, $updateQuery);
            oci_bind_by_name($stmtUpdate, ":new_pass", $new_pass);
            oci_bind_by_name($stmtUpdate, ":username", $username);
            if (oci_execute($stmtUpdate, OCI_NO_AUTO_COMMIT)) {
                oci_commit($conn);
                $message = "Password updated successfully.";
            } else {
                oci_rollback($conn);
                $message = "Password update failed.";
            }
            oci_free_statement($stmtUpdate);
        } else {
            $message = "New password must be different from the old one.";
        }
    } else {
        $message = "Old password is incorrect.";
    }
}
oci_close($conn);
ob_start();
?>
<h2>Change Password</h2>
<form method="POST" action="content_change_password.php">
    <label>Old Password: <input type="password" name="old_password" required></label><br>
    <label>New Password: <input type="password" name="new_password" required></label><br>
    <input type="submit" value="Change Password">
</form>
<p><?php echo $message; ?></p>
<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
