<?php
require_once 'utility_functions.php';
checkSession();
if (!is_admin_user($_SESSION['username'])) {
    die("Access denied.");
}

$conn = getDbConnection();
$grade_message = '';
$reservations = [];
$diamond_info = [];

// 1. Handle seating grade update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_grade'])) {
    $customer_username = $_POST['customer_username'];
    $flight_id = $_POST['flight_id'];
    $seating_grade = $_POST['seating_grade'];

    // Check current value
    $checkQuery = "SELECT seating_grade FROM reservation WHERE customer_username = :customer_username AND flight_id = :flight_id";
    $checkStmt = oci_parse($conn, $checkQuery);
    oci_bind_by_name($checkStmt, ":customer_username", $customer_username);
    oci_bind_by_name($checkStmt, ":flight_id", $flight_id);
    oci_execute($checkStmt);
    $row = oci_fetch_assoc($checkStmt);
    oci_free_statement($checkStmt);

    if ($row && $row['SEATING_GRADE'] != $seating_grade) {
        $updateQuery = "UPDATE reservation SET seating_grade = :seating_grade 
                        WHERE customer_username = :customer_username AND flight_id = :flight_id";
        $stmt = oci_parse($conn, $updateQuery);
        oci_bind_by_name($stmt, ":seating_grade", $seating_grade);
        oci_bind_by_name($stmt, ":customer_username", $customer_username);
        oci_bind_by_name($stmt, ":flight_id", $flight_id);
        if (oci_execute($stmt, OCI_NO_AUTO_COMMIT)) {
            oci_commit($conn);
            $grade_message = "Seating grade updated successfully.";
        } else {
            oci_rollback($conn);
            $grade_message = "Error updating seating grade.";
        }
        oci_free_statement($stmt);
    } else {
        $grade_message = "No change detected. Seating grade was already " . htmlspecialchars($seating_grade) . ".";
    }
}

// 2. View reservations for a given customer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['view_reservations'])) {
    $search_username = trim($_POST['search_username']);

    // Get Diamond Score and Status
    $infoQuery = "SELECT u.diamond_status, v.diamond_score
                  FROM app_users u
                  LEFT JOIN customer_reservation_summary v ON u.username = v.username
                  WHERE u.username = :username";
    $infoStmt = oci_parse($conn, $infoQuery);
    oci_bind_by_name($infoStmt, ":username", $search_username);
    oci_execute($infoStmt);
    $diamond_info = oci_fetch_assoc($infoStmt);
    oci_free_statement($infoStmt);

    // Get reservation details
    $query = "SELECT r.reservation_id, f.flight_id, fr.airline_name, fr.flight_number, f.flight_date, r.seating_grade
              FROM reservation r
              JOIN flight f ON r.flight_id = f.flight_id
              JOIN flight_route fr ON f.route_id = fr.route_id
              WHERE r.customer_username = :username
              ORDER BY f.flight_date";
    $stmt = oci_parse($conn, $query);
    oci_bind_by_name($stmt, ":username", $search_username);
    oci_execute($stmt);

    while ($row = oci_fetch_assoc($stmt)) {
        $reservations[] = $row;
    }
    oci_free_statement($stmt);
}

oci_close($conn);
ob_start();
?>

<h2>Enter/Update Seating Grade</h2>
<form method="POST" action="admin_seating_grade.php">
  <label>Customer Username: <input type="text" name="customer_username" required></label><br>
  <label>Flight ID: <input type="number" name="flight_id" required></label><br>
  <label>Seating Grade (0, 1, or 2): <input type="number" name="seating_grade" min="0" max="2" required></label><br>
  <input type="submit" name="update_grade" value="Update Grade">
</form>
<p style="color: green;"><?= htmlspecialchars($grade_message) ?></p>

<hr>

<h2>View Customer Reservations</h2>
<form method="POST" action="admin_seating_grade.php">
    <label>Enter Customer Username: 
        <input type="text" name="search_username" required>
    </label>
    <input type="submit" name="view_reservations" value="View Reservations">
</form>

<?php if (!empty($reservations)): ?>
    <h3>Reservations for <?= htmlspecialchars($_POST['search_username']) ?>:</h3>
    <p><strong>Diamond Score:</strong> <?= number_format($diamond_info['DIAMOND_SCORE'] ?? 0, 2) ?></p>
    <p><strong>Diamond Status:</strong> <?= ($diamond_info['DIAMOND_STATUS'] == 1) ? 'Yes' : 'No' ?></p>
    <table border="1" cellspacing="0" cellpadding="5">
        <tr>
            <th>Reservation ID</th>
            <th>Flight ID</th>
            <th>Airline</th>
            <th>Flight Number</th>
            <th>Flight Date</th>
            <th>Seating Grade</th>
        </tr>
        <?php foreach ($reservations as $r): ?>
            <tr>
                <td><?= $r['RESERVATION_ID'] ?></td>
                <td><?= $r['FLIGHT_ID'] ?></td>
                <td><?= $r['AIRLINE_NAME'] ?></td>
                <td><?= $r['FLIGHT_NUMBER'] ?></td>
                <td><?= $r['FLIGHT_DATE'] ?></td>
                <td><?= $r['SEATING_GRADE'] ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php elseif (isset($_POST['view_reservations'])): ?>
    <p>No reservations found for <?= htmlspecialchars($_POST['search_username']) ?>.</p>
<?php endif; ?>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
