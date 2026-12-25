<?php
require_once 'utility_functions.php';
session_start();
checkSession();
$conn = getDbConnection();
$username = $_SESSION["username"];

// Fetch reservation summary
$querySummary = "SELECT total_reservations, upcoming_reservations, avg_monthly_flights, diamond_score 
                 FROM customer_reservation_summary 
                 WHERE username = :username";
$stmtSum = oci_parse($conn, $querySummary);
oci_bind_by_name($stmtSum, ":username", $username);
oci_execute($stmtSum);
$resSummary = oci_fetch_assoc($stmtSum);
oci_free_statement($stmtSum);

// Fetch reservation details
$queryDetails = "SELECT r.reservation_id, r.seating_grade, TO_CHAR(f.flight_date, 'YYYY-MM-DD') AS flight_date,
                        fr.airline_name, fr.flight_number
                 FROM reservation r
                 JOIN flight f ON r.flight_id = f.flight_id
                 JOIN flight_route fr ON f.route_id = fr.route_id
                 WHERE r.customer_username = :username";
$stmtDet = oci_parse($conn, $queryDetails);
oci_bind_by_name($stmtDet, ":username", $username);
oci_execute($stmtDet);
$resDetails = [];
while ($row = oci_fetch_assoc($stmtDet)) {
    $resDetails[] = $row;
}
oci_free_statement($stmtDet);
oci_close($conn);

ob_start();
?>
<h2>My Reservations Summary</h2>
<p><strong>Total Reservations:</strong> <?= htmlspecialchars($resSummary["TOTAL_RESERVATIONS"]) ?></p>
<p><strong>Upcoming Reservations:</strong> <?= htmlspecialchars($resSummary["UPCOMING_RESERVATIONS"]) ?></p>
<p><strong>Average Monthly Reservations:</strong> <?= htmlspecialchars($resSummary["AVG_MONTHLY_FLIGHTS"]) ?></p>
<p><strong>Diamond Score:</strong> <?= htmlspecialchars($resSummary["DIAMOND_SCORE"]) ?></p>

<h2>Reservation Details</h2>
<table border="1" cellspacing="0" cellpadding="5">
    <tr>
        <th>Reservation ID</th>
        <th>Airline</th>
        <th>Flight Number</th>
        <th>Flight Date</th>
        <th>Seating Grade</th>
    </tr>
    <?php foreach ($resDetails as $detail): ?>
    <tr>
        <td><?= htmlspecialchars($detail["RESERVATION_ID"]) ?></td>
        <td><?= htmlspecialchars($detail["AIRLINE_NAME"]) ?></td>
        <td><?= htmlspecialchars($detail["FLIGHT_NUMBER"]) ?></td>
        <td><?= htmlspecialchars($detail["FLIGHT_DATE"]) ?></td>
        <td><?= htmlspecialchars($detail["SEATING_GRADE"]) ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php
$page_content = ob_get_clean();
include "layout.php";
?>
