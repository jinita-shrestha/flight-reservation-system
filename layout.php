<?php
session_start();
if (!isset($_SESSION['username'])) {
    header("Location: login.html");
    exit;
}
$user_role = $_SESSION['user_role']; // Expected values: 'admin', 'regular', 'hybrid'
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Flight Reservation System</title>
  <!-- Link to your external CSS file here -->
  <link rel="stylesheet" href="styles.css">
  <style>
    /* Sample inline styles (move these to styles.css for production) */
    body { margin: 0; font-family: Arial, sans-serif; }
    .top-nav {
      background: #333; color: #fff; height: 50px; line-height: 50px;
      padding: 0 20px; position: fixed; width: 100%; top: 0; z-index: 1000;
      display: flex; justify-content: space-between;
    }
    .sidebar {
      background: #444; color: #fff; width: 200px; position: fixed;
      top: 50px; bottom: 0; overflow-y: auto; padding: 20px;
    }
    .sidebar a {
      color: #fff; text-decoration: none; display: block; margin: 10px 0;
    }
    .content {
      margin: 70px 20px 20px 240px; /* Leave room for fixed nav and sidebar */
      padding: 20px;
    }
  </style>
</head>
<body>
  <!-- Top Navigation Bar -->
  <div class="top-nav">
    <div class="logo">
      <h1 style="margin: 0; font-size: 1.2em;">Flight Reservation System</h1>
    </div>
    <div class="user-info">
      Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?> | 
      <a href="logout_action.php" style="color: #fff;">Logout</a>
    </div>
  </div>
  <!-- Sidebar Menu -->
  <div class="sidebar">
    <?php if ($user_role == 'admin' || $user_role == 'hybrid'): ?>
      <a href="admin_home.php">Admin Home</a>
      <a href="admin_manage_customers.php">Manage Customers</a>
      <a href="admin_seating_grade.php">Enter Seating Grades</a>
    <?php endif; ?>
    <?php if ($user_role == 'regular' || $user_role == 'hybrid'): ?>
      <a href="customer_info.php">My Information</a>
      <a href="customer_reservations.php">My Reservations</a>
      <a href="reserve_flights.php">Reserve a Flight</a>
    <?php endif; ?>
  </div>
  <!-- Main Content Area -->
  <div class="content">
      <?php
        // Display page-specific content.
        if (isset($page_content)) {
            echo $page_content;
        } else {
            echo "<h2>Welcome to the Flight Reservation System</h2><p>Select an option from the sidebar.</p>";
        }
      ?>
  </div>
</body>
</html>
