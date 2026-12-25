<?php
require_once 'utility_functions.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

function isFlightReservable($flight_id) {
    $conn = getDbConnection();
    $username = $_SESSION['username'];

    // Debug log start
    file_put_contents("debug_log.txt", "Checking flight $flight_id for user $username\n", FILE_APPEND);

    $query = "SELECT f.flight_date, f.capacity, 
                     (SELECT COUNT(*) FROM reservation r WHERE r.flight_id = f.flight_id) AS reserved
              FROM flight f 
              WHERE f.flight_id = :flight_id";

    $stmt = oci_parse($conn, $query);
    if (!$stmt) {
        file_put_contents("debug_log.txt", "Failed to parse main query\n", FILE_APPEND);
        return false;
    }

    oci_bind_by_name($stmt, ":flight_id", $flight_id);
    $exec1 = oci_execute($stmt);
    if (!$exec1) {
        $e = oci_error($stmt);
        file_put_contents("debug_log.txt", "Main query failed: " . $e['message'] . "\n", FILE_APPEND);
        return false;
    }

    $flight = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    if (!$flight) {
        file_put_contents("debug_log.txt", "Flight not found.\n", FILE_APPEND);
        return false;
    }

    $flight_date = strtotime($flight['FLIGHT_DATE']);
    $today = strtotime(date('Y-m-d'));
    file_put_contents("debug_log.txt", "Flight Date: {$flight['FLIGHT_DATE']}, Today: " . date('Y-m-d') . "\n", FILE_APPEND);

    if ($flight_date < $today) {
        file_put_contents("debug_log.txt", "Flight is in the past.\n", FILE_APPEND);
        return false;
    }

    if ($flight['RESERVED'] >= $flight['CAPACITY']) {
        file_put_contents("debug_log.txt", "No seats left. Reserved: {$flight['RESERVED']}, Capacity: {$flight['CAPACITY']}\n", FILE_APPEND);
        return false;
    }

    // Check if user already reserved the flight
    $check = "SELECT COUNT(*) AS COUNT 
              FROM reservation 
              WHERE customer_username = :u AND flight_id = :f";

    $stmt2 = oci_parse($conn, $check);
    if (!$stmt2) {
        file_put_contents("debug_log.txt", "Failed to parse duplicate check query.\n", FILE_APPEND);
        return false;
    }

    oci_bind_by_name($stmt2, ":u", $username);
    oci_bind_by_name($stmt2, ":f", $flight_id);
    $exec2 = oci_execute($stmt2);
    if (!$exec2) {
        $e = oci_error($stmt2);
        file_put_contents("debug_log.txt", "Duplicate check failed: " . $e['message'] . "\n", FILE_APPEND);
        return false;
    }

    $res = oci_fetch_assoc($stmt2);
    oci_free_statement($stmt2);
    oci_close($conn);

    if ($res['COUNT'] > 0) {
        file_put_contents("debug_log.txt", "User already reserved this flight.\n", FILE_APPEND);
        return false;
    }

    file_put_contents("debug_log.txt", "Flight is reservable.\n", FILE_APPEND);
    return true;
}
?>
