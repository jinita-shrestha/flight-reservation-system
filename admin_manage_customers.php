<?php
require_once("utility_functions.php");
session_start();
checkSession();

// Only admin or hybrid can access
if (!is_admin_user($_SESSION['username'])) {
    echo "Access denied.";
    exit;
}

$conn = getDbConnection();
$message = "";

// Handle deletion
if (isset($_GET['delete'])) {
    $del_user = $_GET['delete'];
    $stmt = oci_parse($conn, "DELETE FROM app_users WHERE username = :u");
    oci_bind_by_name($stmt, ":u", $del_user);
    if (oci_execute($stmt)) {
        $message = "User '$del_user' deleted successfully.";
    } else {
        $message = "Failed to delete user '$del_user'.";
    }
    oci_free_statement($stmt);
    oci_commit($conn);
}

// Handle customer addition
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_customer"])) {
    $fname = trim($_POST['first_name']);
    $lname = trim($_POST['last_name']);
    $phone = trim($_POST['phone']);
    $password = trim($_POST['password']);
    $type = $_POST['customer_type'];
    $state_country = strtoupper(trim($_POST['state_or_country']));
    $reg_date = date('Y-m-d');

    // Generate username using stored procedure
    $stmt = oci_parse($conn, "BEGIN sp_generate_customer_username(:fn, :ln, :uname); END;");
    oci_bind_by_name($stmt, ":fn", $fname);
    oci_bind_by_name($stmt, ":ln", $lname);
    oci_bind_by_name($stmt, ":uname", $generated_username, 20);
    oci_execute($stmt);
    oci_free_statement($stmt);

    $role = 'regular';

    $stmt = oci_parse($conn, "INSERT INTO app_users 
        (username, password, first_name, last_name, phone, user_role, registration_date, customer_type, state_or_country) 
        VALUES (:u, :p, :f, :l, :ph, :r, TO_DATE(:rd, 'YYYY-MM-DD'), :ct, :sc)");
    oci_bind_by_name($stmt, ":u", $generated_username);
    oci_bind_by_name($stmt, ":p", $password);
    oci_bind_by_name($stmt, ":f", $fname);
    oci_bind_by_name($stmt, ":l", $lname);
    oci_bind_by_name($stmt, ":ph", $phone);
    oci_bind_by_name($stmt, ":r", $role);
    oci_bind_by_name($stmt, ":rd", $reg_date);
    oci_bind_by_name($stmt, ":ct", $type);
    oci_bind_by_name($stmt, ":sc", $state_country);
    if (oci_execute($stmt)) {
        $message = "Customer added successfully with username $generated_username";
    } else {
        $message = "Error adding customer.";
    }
    oci_free_statement($stmt);
    oci_commit($conn);
}

// Handle search
$search_sql = "
    SELECT username, first_name, last_name, phone, customer_type, state_or_country,
           CASE WHEN diamond_status = 1 THEN 'Yes' ELSE 'No' END AS diamond_status
    FROM app_users
    WHERE user_role IN ('regular', 'hybrid')
";
$search_terms = [];

if (!empty($_GET['search_name'])) {
    $search_sql .= " AND LOWER(first_name || ' ' || last_name) LIKE :name";
    $search_terms[':name'] = "%" . strtolower($_GET['search_name']) . "%";
}
if (!empty($_GET['search_type'])) {
    $search_sql .= " AND customer_type = :ctype";
    $search_terms[':ctype'] = $_GET['search_type'];
}
if (isset($_GET['search_diamond']) && $_GET['search_diamond'] !== "") {
    $search_sql .= " AND diamond_status = :ds";
    $search_terms[':ds'] = ($_GET['search_diamond'] === '1') ? 1 : 0;
}

$search_sql .= " ORDER BY username";
$stmt = oci_parse($conn, $search_sql);
foreach ($search_terms as $key => $val) {
    oci_bind_by_name($stmt, $key, $search_terms[$key]);
}
oci_execute($stmt);

// Generate $page_content
ob_start();
?>

<h2>Manage Customers</h2>
<?php if ($message): ?>
    <p class="message" style="color:green;font-weight:bold;"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<!-- Search Form -->
<form method="get" style="margin-bottom:15px;">
    <label>Name:</label>
    <input type="text" name="search_name" value="<?= $_GET['search_name'] ?? '' ?>">
    <label>Type:</label>
    <select name="search_type">
        <option value="">-- All --</option>
        <option value="domestic" <?= ($_GET['search_type'] ?? '') === 'domestic' ? 'selected' : '' ?>>Domestic</option>
        <option value="foreign" <?= ($_GET['search_type'] ?? '') === 'foreign' ? 'selected' : '' ?>>Foreign</option>
    </select>
    <label>Diamond:</label>
    <select name="search_diamond">
        <option value="">-- All --</option>
        <option value="1" <?= ($_GET['search_diamond'] ?? '') === '1' ? 'selected' : '' ?>>Yes</option>
        <option value="0" <?= ($_GET['search_diamond'] ?? '') === '0' ? 'selected' : '' ?>>No</option>
    </select>
    <input type="submit" value="Search">
</form>

<!-- Add Customer Form -->
<h3>Add New Customer</h3>
<form method="post">
    <input type="hidden" name="add_customer" value="1">
    <label>First Name:</label> <input type="text" name="first_name" required><br>
    <label>Last Name:</label> <input type="text" name="last_name" required><br>
    <label>Phone:</label> <input type="text" name="phone"><br>
    <label>Password:</label> <input type="password" name="password" required><br>
    <label>Customer Type:</label>
    <select name="customer_type" required>
        <option value="domestic">Domestic</option>
        <option value="foreign">Foreign</option>
    </select><br>
    <label>State/Country (2-letter code):</label> <input type="text" name="state_or_country" maxlength="2" required><br><br>
    <input type="submit" value="Add Customer">
</form>

<!-- Customer List -->
<h3>Existing Customers</h3>
<table border="1" cellpadding="8" cellspacing="0" style="border-collapse:collapse;width:100%;">
    <tr>
        <th>Username</th><th>Name</th><th>Phone</th>
        <th>Customer Type</th><th>State/Country</th><th>Diamond Status</th><th>Action</th>
    </tr>
    <?php while ($row = oci_fetch_assoc($stmt)): ?>
        <tr>
            <td><?= htmlspecialchars($row['USERNAME']) ?></td>
            <td><?= htmlspecialchars($row['FIRST_NAME'] . " " . $row['LAST_NAME']) ?></td>
            <td><?= htmlspecialchars($row['PHONE']) ?></td>
            <td><?= htmlspecialchars($row['CUSTOMER_TYPE']) ?></td>
            <td><?= htmlspecialchars($row['STATE_OR_COUNTRY']) ?></td>
            <td><?= htmlspecialchars($row['DIAMOND_STATUS']) ?></td>
            <td>
                <a href="admin_manage_customers.php?delete=<?= urlencode($row['USERNAME']) ?>" onclick="return confirm('Delete this user?')">Delete</a>
            </td>
        </tr>
    <?php endwhile; ?>
</table>

<?php
$page_content = ob_get_clean();
include "layout.php";
?>
