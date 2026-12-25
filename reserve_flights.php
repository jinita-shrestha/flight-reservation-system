<?php
require_once 'utility_functions.php';
session_start();
checkSession();
$conn = getDbConnection();
$flights = [];
$reservation_message = "";

// Handle flight search
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search'])) {
    $airline = trim($_POST['airline'] ?? '');
    $flight_number = trim($_POST['flight_number'] ?? '');
    $flight_date = trim($_POST['flight_date'] ?? '');

    $query = "SELECT f.flight_id, f.flight_date, f.capacity,
                     fr.airline_name, fr.flight_number,
                     (SELECT COUNT(*) FROM reservation r WHERE r.flight_id = f.flight_id) AS reserved
              FROM flight f
              JOIN flight_route fr ON f.route_id = fr.route_id
              WHERE 1=1";
    if (!empty($airline)) {
        $query .= " AND fr.airline_name = :airline";
    }
    if (!empty($flight_number)) {
        $query .= " AND fr.flight_number = :flight_number";
    }
    if (!empty($flight_date)) {
        $query .= " AND f.flight_date = TO_DATE(:flight_date, 'YYYY-MM-DD')";
    }

    $stmt = oci_parse($conn, $query);
    if (!empty($airline)) {
        oci_bind_by_name($stmt, ":airline", $airline);
    }
    if (!empty($flight_number)) {
        oci_bind_by_name($stmt, ":flight_number", $flight_number);
    }
    if (!empty($flight_date)) {
        oci_bind_by_name($stmt, ":flight_date", $flight_date);
    }
    oci_execute($stmt);
    while ($row = oci_fetch_assoc($stmt)) {
        $row['AVAILABLE'] = $row['CAPACITY'] - $row['RESERVED'];
        $flights[] = $row;
    }
    oci_free_statement($stmt);
}

// Handle single-flight reservation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reserve'], $_POST['flight_id'])) {
    $flight_id = $_POST['flight_id'];
    $username = $_SESSION['username'];

    $stmt = oci_parse($conn, "SELECT f.flight_date, f.capacity,
                                     (SELECT COUNT(*) FROM reservation r WHERE r.flight_id = f.flight_id) AS reserved
                              FROM flight f WHERE f.flight_id = :flight_id");
    oci_bind_by_name($stmt, ":flight_id", $flight_id);
    oci_execute($stmt);
    $flight = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    if ($flight) {
        $flight_date = strtotime($flight['FLIGHT_DATE']);
        $today = strtotime(date('Y-m-d'));
        if ($flight_date >= $today && $flight['RESERVED'] < $flight['CAPACITY']) {
            $dup = oci_parse($conn, "SELECT COUNT(*) AS CNT FROM reservation WHERE customer_username = :u AND flight_id = :f");
            oci_bind_by_name($dup, ":u", $username);
            oci_bind_by_name($dup, ":f", $flight_id);
            oci_execute($dup);
            $count = oci_fetch_assoc($dup)['CNT'];
            oci_free_statement($dup);

            if ($count == 0) {
                $insert = oci_parse($conn, "INSERT INTO reservation (customer_username, flight_id, seating_grade)
                                            VALUES (:u, :f, 0)");
                oci_bind_by_name($insert, ":u", $username);
                oci_bind_by_name($insert, ":f", $flight_id);
                if (oci_execute($insert)) {
                    oci_commit($conn);
                    $reservation_message = "Reservation successful!";
                } else {
                    oci_rollback($conn);
                    $reservation_message = "Error saving reservation.";
                }
                oci_free_statement($insert);
            } else {
                $reservation_message = "You have already reserved this flight.";
            }
        } else {
            $reservation_message = "Flight is not available for reservation.";
        }
    } else {
        $reservation_message = "Flight not found.";
    }
}

// Handle multi-flight reservation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['multi_reserve'], $_POST['multi_flight_ids'])) {
    $flight_ids = array_filter($_POST['multi_flight_ids'], fn($id) => !empty(trim($id)));
    $username = $_SESSION['username'];

    if (count($flight_ids) > 3) {
        $reservation_message = "You can reserve up to 3 flights only.";
    } else {
        $placeholders = implode(',', array_map(fn($i) => ":id$i", array_keys($flight_ids)));
        $query = "SELECT f.flight_id, f.flight_date, f.capacity, f.route_id,
                         (SELECT COUNT(*) FROM reservation r WHERE r.flight_id = f.flight_id) AS reserved
                  FROM flight f WHERE f.flight_id IN ($placeholders)";
        $stmt = oci_parse($conn, $query);
        foreach (array_values($flight_ids) as $i => $fid) {
            oci_bind_by_name($stmt, ":id$i", $flight_ids[$i]);
        }
        oci_execute($stmt);

        $flights_info = [];
        while ($row = oci_fetch_assoc($stmt)) {
            $row['AVAILABLE'] = $row['CAPACITY'] - $row['RESERVED'];
            $flights_info[$row['FLIGHT_ID']] = $row;
        }
        oci_free_statement($stmt);

        if (count($flights_info) != count($flight_ids)) {
            $reservation_message = "One or more flight IDs are invalid.";
        } else {
            $dates = array_column($flights_info, 'FLIGHT_DATE');
            $date_set = array_unique($dates);
            $today = strtotime(date('Y-m-d'));
            $fail_reason = "";

            if (count($date_set) > 1) {
                $fail_reason = "Flights are not on the same date.";
            } elseif (strtotime($dates[0]) < $today) {
                $fail_reason = "Flights must be today or in the future.";
            } elseif (in_array(0, array_column($flights_info, 'AVAILABLE'))) {
                $fail_reason = "One or more flights have no available seats.";
            } else {
                $query = "SELECT COUNT(*) AS CNT FROM reservation 
                          WHERE customer_username = :u AND flight_id IN ($placeholders)";
                $check = oci_parse($conn, $query);
                oci_bind_by_name($check, ":u", $username);
                foreach (array_values($flight_ids) as $i => $fid) {
                    oci_bind_by_name($check, ":id$i", $flight_ids[$i]);
                }
                oci_execute($check);
                $dup_count = oci_fetch_assoc($check)['CNT'];
                oci_free_statement($check);
                if ($dup_count > 0) {
                    $fail_reason = "You already reserved one or more selected flights.";
                }
            }

            if (empty($fail_reason) && count($flight_ids) > 1) {
                $valid_sequence = true;
                for ($i = 0; $i < count($flight_ids) - 1; $i++) {
                    $curr = $flights_info[$flight_ids[$i]]['ROUTE_ID'];
                    $next = $flights_info[$flight_ids[$i+1]]['ROUTE_ID'];
                    $check_seq = oci_parse($conn, "SELECT COUNT(*) AS CNT FROM flight_route_preceding 
                                                   WHERE flight_route_id = :curr AND preceding_route_id = :prev");
                    oci_bind_by_name($check_seq, ":curr", $next);
                    oci_bind_by_name($check_seq, ":prev", $curr);
                    oci_execute($check_seq);
                    $count = oci_fetch_assoc($check_seq)['CNT'];
                    oci_free_statement($check_seq);
                    if ($count == 0) {
                        $valid_sequence = false;
                        break;
                    }
                }
                if (!$valid_sequence) {
                    $fail_reason = "The flight sequence does not follow the preceding-flight rule.";
                }
            }

            if (!empty($fail_reason)) {
                $reservation_message = "Multi-flight reservation failed: " . $fail_reason;
            } else {
                $success = true;
                foreach ($flight_ids as $fid) {
                    $ins = oci_parse($conn, "INSERT INTO reservation (customer_username, flight_id, seating_grade)
                                             VALUES (:u, :f, 0)");
                    oci_bind_by_name($ins, ":u", $username);
                    oci_bind_by_name($ins, ":f", $fid);
                    if (!oci_execute($ins)) {
                        $success = false;
                        break;
                    }
                    oci_free_statement($ins);
                }
                if ($success) {
                    oci_commit($conn);
                    $reservation_message = "Multi-flight reservation successful!";
                } else {
                    oci_rollback($conn);
                    $reservation_message = "Multi-flight reservation failed during insertion.";
                }
            }
        }
    }
}

oci_close($conn);
ob_start();
?>

<h2>Search for Flights</h2>
<form method="POST">
    <label>Airline: <input type="text" name="airline"></label><br>
    <label>Flight Number: <input type="text" name="flight_number"></label><br>
    <label>Flight Date (YYYY-MM-DD): <input type="text" name="flight_date"></label><br>
    <input type="submit" name="search" value="Search Flights">
</form>

<?php if (!empty($flights)): ?>
    <h3>Search Results:</h3>
    <table border="1" cellspacing="0" cellpadding="5">
        <tr>
            <th>Flight ID</th>
            <th>Airline</th>
            <th>Flight Number</th>
            <th>Flight Date</th>
            <th>Available Seats</th>
            <th>Action</th>
        </tr>
        <?php foreach ($flights as $flight): ?>
            <tr>
                <td><?= htmlspecialchars($flight['FLIGHT_ID']) ?></td>
                <td><?= htmlspecialchars($flight['AIRLINE_NAME']) ?></td>
                <td><?= htmlspecialchars($flight['FLIGHT_NUMBER']) ?></td>
                <td><?= htmlspecialchars($flight['FLIGHT_DATE']) ?></td>
                <td><?= htmlspecialchars($flight['AVAILABLE']) ?></td>
                <td>
                    <?php if ($flight['AVAILABLE'] > 0): ?>
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="flight_id" value="<?= $flight['FLIGHT_ID'] ?>">
                            <input type="submit" name="reserve" value="Reserve">
                        </form>
                    <?php else: ?>
                        No seats available
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<h3>Multi-Flight Reservation (Enter up to 3 Flight IDs)</h3>
<form method="POST">
    <label>Flight ID 1: <input type="text" name="multi_flight_ids[]"></label><br>
    <label>Flight ID 2: <input type="text" name="multi_flight_ids[]"></label><br>
    <label>Flight ID 3: <input type="text" name="multi_flight_ids[]"></label><br>
    <input type="submit" name="multi_reserve" value="Reserve Multi-Flight">
</form>

<p style="color: red;"><?= htmlspecialchars($reservation_message) ?></p>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
