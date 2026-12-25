<?php
// content_manage_users.php
require_once 'utility_functions.php';
checkSession();

// Only an admin (or hybrid) may manage users.
if (!is_admin_user($_SESSION['username'])) {
    die("Access denied.");
}

$conn = getDbConnection();
$message = "";
$edit_mode = false;
$edit_user_data = [
    "USERNAME" => "",
    "PASSWORD" => "",
    "FIRST_NAME" => "",
    "LAST_NAME" => "",
    "PHONE" => "",
    "START_DATE" => "",
    "REGISTRATION_DATE" => "",
    "CUSTOMER_TYPE" => "",
    "STATE_OR_COUNTRY" => "",
    "USER_ROLE" => ""
];

$current_user = $_SESSION['username'];

// ---------- Handle User Deletion ----------
if (isset($_GET["delete"])) {
    $delete_user = $_GET["delete"];
    if ($delete_user !== $current_user) { // Prevent deleting your own account
        $stmt = oci_parse($conn, "DELETE FROM app_users WHERE username = :username");
        oci_bind_by_name($stmt, ":username", $delete_user);
        oci_execute($stmt);
        oci_free_statement($stmt);
        oci_commit($conn);
        $message = "User '$delete_user' deleted.";
    } else {
        $message = "Error: You cannot delete your own account.";
    }
}

// ---------- Handle Editing: Load User Data ----------
if (isset($_GET["edit"])) {
    $edit_mode = true;
    $edit_username = $_GET["edit"];
    $stmt = oci_parse($conn, "
        SELECT username, password, first_name, last_name, phone, user_role,
               TO_CHAR(start_date, 'YYYY-MM-DD') AS START_DATE,
               TO_CHAR(registration_date, 'YYYY-MM-DD') AS REGISTRATION_DATE,
               customer_type, state_or_country
        FROM app_users
        WHERE username = :username
    ");
    oci_bind_by_name($stmt, ":username", $edit_username);
    oci_execute($stmt);
    if ($row = oci_fetch_assoc($stmt)) {
        $edit_user_data = $row;
    }
    oci_free_statement($stmt);
}

// ---------- Initialize Data for Non-Edit, Non-POST Request ----------
if (!isset($_GET['edit']) && $_SERVER["REQUEST_METHOD"] !== "POST") {
    $edit_user_data = [
        "USERNAME" => "",
        "PASSWORD" => "",
        "FIRST_NAME" => "",
        "LAST_NAME" => "",
        "PHONE" => "",
        "START_DATE" => "",
        "REGISTRATION_DATE" => "",
        "CUSTOMER_TYPE" => "",
        "STATE_OR_COUNTRY" => "",
        "USER_ROLE" => ""
    ];
}

// ---------- Handle Form Submission (Add or Edit User) ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Determine if this is an edit operation
    $is_edit = isset($_POST["editing_username"]);
    // For new user, we auto-generate the username using the stored procedure.
    if (!$is_edit) {
        // For new user, we'll generate username from first and last names.
        $fname = trim($_POST["first_name"]);
        $lname = trim($_POST["last_name"]);
        $stmt = oci_parse($conn, "BEGIN sp_generate_customer_username(:fname, :lname, :out_username); END;");
        oci_bind_by_name($stmt, ":fname", $fname);
        oci_bind_by_name($stmt, ":lname", $lname);
        oci_bind_by_name($stmt, ":out_username", $new_username, 10);
        oci_execute($stmt);
        oci_free_statement($stmt);
        $form_user = $new_username;
    } else {
        $form_user = $_POST["editing_username"];
    }
    
    $password = trim($_POST["create_password"]);
    $fname = trim($_POST["first_name"]);
    $lname = trim($_POST["last_name"]);
    $phone = trim($_POST["phone"]);
    $type = $_POST["user_type"]; // Expected values: "regular", "admin", "hybrid"
    $start_date = $_POST["start_date"] ?? '';
    $registration_date = $_POST["registration_date"] ?? '';
    $cust_type = $_POST["customer_type"] ?? ''; // "domestic" or "foreign"
    $soc = trim($_POST["state_or_country"]);
    
    // For our new schema, user_role is stored directly
    // In our design, for "hybrid" both dates are set; for "admin" only start_date; for "regular" only registration_date.
    if (!$is_edit) {
        // Check if username already exists (should not happen if auto-generated)
        $stmt = oci_parse($conn, "SELECT 1 FROM app_users WHERE username = :username");
        oci_bind_by_name($stmt, ":username", $form_user);
        oci_execute($stmt);
        if (oci_fetch($stmt)) {
            $message = "Error: Username already exists!";
        } else {
            // Insert new user into app_users
            $insertQuery = "
                INSERT INTO app_users 
                (username, password, first_name, last_name, phone, user_role, start_date, registration_date, customer_type, state_or_country)
                VALUES (:u, :p, :f, :l, :phone, :role,
                        CASE WHEN :role IN ('admin', 'hybrid') THEN TO_DATE(:start, 'YYYY-MM-DD') ELSE NULL END,
                        CASE WHEN :role IN ('regular', 'hybrid') THEN TO_DATE(:reg, 'YYYY-MM-DD') ELSE NULL END,
                        :cust_type, :soc)
            ";
            $stmtIns = oci_parse($conn, $insertQuery);
            oci_bind_by_name($stmtIns, ":u", $form_user);
            oci_bind_by_name($stmtIns, ":p", $password);
            oci_bind_by_name($stmtIns, ":f", $fname);
            oci_bind_by_name($stmtIns, ":l", $lname);
            oci_bind_by_name($stmtIns, ":phone", $phone);
            oci_bind_by_name($stmtIns, ":role", $type);
            oci_bind_by_name($stmtIns, ":start", $start_date);
            oci_bind_by_name($stmtIns, ":reg", $registration_date);
            oci_bind_by_name($stmtIns, ":cust_type", $cust_type);
            oci_bind_by_name($stmtIns, ":soc", $soc);
            if (oci_execute($stmtIns, OCI_NO_AUTO_COMMIT)) {
                oci_commit($conn);
                $message = "User '$form_user' added successfully.";
            } else {
                oci_rollback($conn);
                $message = "Error adding user.";
            }
            oci_free_statement($stmtIns);
        }
        oci_free_statement($stmt);
    } else {
        // For editing, first verify that the new password is not the same as the current password.
        $stmt = oci_parse($conn, "SELECT password FROM app_users WHERE username = :u");
        oci_bind_by_name($stmt, ":u", $form_user);
        oci_execute($stmt);
        $row = oci_fetch_assoc($stmt);
        oci_free_statement($stmt);
        if ($row && $row["PASSWORD"] === $password) {
            $message = "Error: New password cannot be the same as the current password.";
        } else {
            // Update the user's details in app_users
            $stmt = oci_parse($conn, "
                UPDATE app_users SET 
                    password = :p, 
                    first_name = :f, 
                    last_name = :l, 
                    phone = :phone,
                    user_role = :role,
                    start_date = CASE WHEN :role IN ('admin', 'hybrid') THEN TO_DATE(:start, 'YYYY-MM-DD') ELSE NULL END,
                    registration_date = CASE WHEN :role IN ('regular', 'hybrid') THEN TO_DATE(:reg, 'YYYY-MM-DD') ELSE NULL END,
                    customer_type = :cust_type, 
                    state_or_country = :soc
                WHERE username = :u
            ");
            oci_bind_by_name($stmt, ":u", $form_user);
            oci_bind_by_name($stmt, ":p", $password);
            oci_bind_by_name($stmt, ":f", $fname);
            oci_bind_by_name($stmt, ":l", $lname);
            oci_bind_by_name($stmt, ":phone", $phone);
            oci_bind_by_name($stmt, ":role", $type);
            oci_bind_by_name($stmt, ":start", $start_date);
            oci_bind_by_name($stmt, ":reg", $registration_date);
            oci_bind_by_name($stmt, ":cust_type", $cust_type);
            oci_bind_by_name($stmt, ":soc", $soc);
            oci_execute($stmt, OCI_NO_AUTO_COMMIT);
            oci_free_statement($stmt);
            oci_commit($conn);
            $message = "User '$form_user' updated successfully.";
        }
    }
}

// ---------- Prepare Search Results (List All Users) ----------
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
if ($search !== '') {
    $search_sql = "
        SELECT username, first_name, last_name, phone, 
               TO_CHAR(start_date, 'YYYY-MM-DD') AS start_date, 
               TO_CHAR(registration_date, 'YYYY-MM-DD') AS registration_date,
               customer_type, state_or_country, user_role
        FROM app_users
        WHERE LOWER(username) LIKE :search OR LOWER(first_name || ' ' || last_name) LIKE :search
        ORDER BY username
    ";
    $stmt = oci_parse($conn, $search_sql);
    $search_param = '%' . strtolower($search) . '%';
    oci_bind_by_name($stmt, ":search", $search_param);
} else {
    $stmt = oci_parse($conn, "
        SELECT username, first_name, last_name, phone, 
               TO_CHAR(start_date, 'YYYY-MM-DD') AS start_date, 
               TO_CHAR(registration_date, 'YYYY-MM-DD') AS registration_date,
               customer_type, state_or_country, user_role
        FROM app_users
        ORDER BY username
    ");
}
oci_execute($stmt);
?>

<!DOCTYPE html>
<html>
<head>
    <title>User Management</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f3f7f9; padding: 20px; }
        h2 { color: #1c1c1c; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #aaa; padding: 8px; text-align: left; }
        th { background-color: #dde7f0; }
        .locked { background-color: #e2e2e2; color: #555; }
        .btn { padding: 6px 14px; background: #007bff; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
        .btn:hover { background: #0056b3; }
        .error { color: red; margin: 10px 0; }
    </style>
    <script>
    function updateDateFields(role) {
        const startDate = document.getElementById('start_date');
        const regDate = document.getElementById('registration_date');

        if (role === 'admin') {
            startDate.disabled = false;
            regDate.disabled = true;
            regDate.style.background = '#eee';
            startDate.style.background = '';
        } else if (role === 'regular') {
            startDate.disabled = true;
            regDate.disabled = false;
            startDate.style.background = '#eee';
            regDate.style.background = '';
        } else if (role === 'hybrid') {
            startDate.disabled = false;
            regDate.disabled = false;
            startDate.style.background = '';
            regDate.style.background = '';
        } else {
            startDate.disabled = true;
            regDate.disabled = true;
            startDate.style.background = '#eee';
            regDate.style.background = '#eee';
        }
    }

    window.onload = function() {
        const roleElem = document.getElementById('user_type');
        if(roleElem) {
            updateDateFields(roleElem.value);
        }
    };
    </script>
</head>
<body>
<h2>User Management</h2>
<?php if ($message): ?><p class="error"><?= htmlspecialchars($message) ?></p><?php endif; ?>

<!-- Search Form -->
<form method="get" action="content_manage_users.php">
    <input type="text" name="search" placeholder="Search by username or name" value="<?= htmlspecialchars($search) ?>">
    <input type="submit" class="btn" value="Search">
    <?php if ($search !== ''): ?>
        <a href="content_manage_users.php" class="btn" style="background:#888;">Clear</a>
    <?php endif; ?>
</form>

<!-- User Add/Edit Form -->
<form method="post" action="content_manage_users.php">
    <?php if ($edit_mode): ?>
        <input type="hidden" name="editing_username" value="<?= htmlspecialchars($edit_user_data['USERNAME']) ?>">
        <input type="text" value="<?= htmlspecialchars($edit_user_data['USERNAME']) ?>" readonly class="locked">
    <?php else: ?>
        <p>Username will be automatically generated.</p>
    <?php endif; ?>

    <input type="password" name="create_password" placeholder="Password" required>
    <input type="text" name="first_name" placeholder="First Name" value="<?= $edit_mode ? htmlspecialchars($edit_user_data['FIRST_NAME']) : '' ?>" required>
    <input type="text" name="last_name" placeholder="Last Name" value="<?= $edit_mode ? htmlspecialchars($edit_user_data['LAST_NAME']) : '' ?>" required>
    <input type="text" name="phone" placeholder="Phone" value="<?= $edit_mode ? htmlspecialchars($edit_user_data['PHONE'] ?? '') : '' ?>">
    <br><br>
    User Type: 
    <select name="user_type" id="user_type" onchange="updateDateFields(this.value)" required>
        <option value="">Choose...</option>
        <option value="regular" <?= ($edit_mode && strtolower($edit_user_data['USER_ROLE']) === 'regular') ? 'selected' : '' ?>>Regular</option>
        <option value="admin" <?= ($edit_mode && strtolower($edit_user_data['USER_ROLE']) === 'admin') ? 'selected' : '' ?>>Admin</option>
        <option value="hybrid" <?= ($edit_mode && strtolower($edit_user_data['USER_ROLE']) === 'hybrid') ? 'selected' : '' ?>>Hybrid</option>
    </select>
    <br><br>
    Start Date (for Admin/Hybrid): 
    <input type="date" name="start_date" id="start_date" <?= (!$edit_mode || ($edit_mode && strtolower($edit_user_data['USER_ROLE']) === 'regular')) ? 'disabled style="background:#eee"' : '' ?> value="<?= ($edit_mode && !empty($edit_user_data['START_DATE'])) ? htmlspecialchars($edit_user_data['START_DATE']) : '' ?>">
    <br><br>
    Registration Date (for Regular/Hybrid): 
    <input type="date" name="registration_date" id="registration_date" <?= (!$edit_mode || ($edit_mode && strtolower($edit_user_data['USER_ROLE']) === 'admin')) ? 'disabled style="background:#eee"' : '' ?> value="<?= ($edit_mode && !empty($edit_user_data['REGISTRATION_DATE'])) ? htmlspecialchars($edit_user_data['REGISTRATION_DATE']) : '' ?>">
    <br><br>
    Customer Type (for Regular/Hybrid): 
    <select name="customer_type" required>
        <option value="">Choose...</option>
        <option value="domestic" <?= ($edit_mode && isset($edit_user_data['CUSTOMER_TYPE']) && strtolower($edit_user_data['CUSTOMER_TYPE']) === 'domestic') ? 'selected' : '' ?>>Domestic</option>
        <option value="foreign" <?= ($edit_mode && isset($edit_user_data['CUSTOMER_TYPE']) && strtolower($edit_user_data['CUSTOMER_TYPE']) === 'foreign') ? 'selected' : '' ?>>Foreign</option>
    </select>
    <br><br>
    State/Country (2-letter code, for Regular/Hybrid):
    <input type="text" name="state_or_country" maxlength="2" value="<?= ($edit_mode && isset($edit_user_data['STATE_OR_COUNTRY'])) ? htmlspecialchars($edit_user_data['STATE_OR_COUNTRY']) : '' ?>" required>
    <br><br>
    <input type="submit" class="btn" value="<?= $edit_mode ? 'Update User' : 'Add User' ?>">
    <?php if ($edit_mode): ?>
        <a href="content_manage_users.php" class="btn" style="background:#aaa">Cancel</a>
    <?php endif; ?>
</form>

<!-- User List Table -->
<table>
    <tr>
        <th>Username</th>
        <th>Full Name</th>
        <th>Roles</th>
        <th>Date Info</th>
        <th>Action</th>
    </tr>
    <?php
    $has_results = false;
    while ($row = oci_fetch_assoc($stmt)):
        $has_results = true;
        $roles = [];
        if (!is_null($row['START_DATE']) && !is_null($row['REGISTRATION_DATE'])) {
            $roles[] = "Hybrid";
        } elseif (!is_null($row['START_DATE'])) {
            $roles[] = "Admin";
        } elseif (!is_null($row['REGISTRATION_DATE'])) {
            $roles[] = "Regular";
        }
    ?>
        <tr>
            <td><?= htmlspecialchars($row['USERNAME']) ?></td>
            <td><?= htmlspecialchars($row['FIRST_NAME'] . ' ' . $row['LAST_NAME']) ?></td>
            <td><?= implode(", ", $roles) ?></td>
            <td>
                <?php if (!is_null($row['START_DATE'])): ?>Start: <?= htmlspecialchars($row['START_DATE']) ?><br><?php endif; ?>
                <?php if (!is_null($row['REGISTRATION_DATE'])): ?>Registered: <?= htmlspecialchars($row['REGISTRATION_DATE']) ?><?php endif; ?>
            </td>
            <td>
                <?php if ($current_user !== $row['USERNAME']): ?>
                    <a href="content_manage_users.php?edit=<?= urlencode($row['USERNAME']) ?>">Edit</a> |
                    <a href="content_manage_users.php?delete=<?= urlencode($row['USERNAME']) ?>" style="color:red">Delete</a>
                <?php else: ?>
                    <a href="content_manage_users.php?edit=<?= urlencode($row['USERNAME']) ?>">Edit</a> (you)
                <?php endif; ?>
            </td>
        </tr>
    <?php endwhile; ?>
    <?php if (!$has_results): ?>
        <tr><td colspan="5">No users found.</td></tr>
    <?php endif; ?>
</table>

<?php
$page_content = ob_get_clean();
include 'layout.php';
?>
