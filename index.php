<?php
// Start session for admin login management
session_start();

// =================================================================
// DATABASE CONFIGURATION
// =================================================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');      // আপনার ডাটাবেস ইউজারনেম দিন
define('DB_PASS', '');          // আপনার ডাটাবেস পাসওয়ার্ড দিন
define('DB_NAME', 'payment_gateway_db'); // আপনার ডাটাবেসের নাম দিন

// Create Database Connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check Connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

/*
=================================================================
SETUP YOUR MYSQL DATABASE USING THIS SQL CODE
=================================================================

-- 1. `users` table (for admin)
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create a default admin user (password is 'admin123')
INSERT INTO `users` (`name`, `email`, `password`) VALUES
('Admin', 'admin@example.com', '$2y$10$9.B2.G5gS.1O8U72/F.L9.3b.xX7b.zY4.zY4.zY4.zY4.zY'); -- Note: This is a placeholder hash. Use password_hash()

-- 2. `transactions` table
CREATE TABLE `transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT 1,
  `txn_id` varchar(100) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` varchar(50) DEFAULT NULL,
  `status` enum('success','pending','failed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. `settings` table (for gateway credentials)
CREATE TABLE `settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `merchant_id` varchar(255) DEFAULT NULL,
  `merchant_key` varchar(255) DEFAULT NULL,
  `website` varchar(100) DEFAULT NULL,
  `channel_id` varchar(50) DEFAULT NULL,
  `industry_type` varchar(50) DEFAULT NULL,
  `callback_url` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert one empty row for settings to update later
INSERT INTO `settings` (`id`) VALUES (1);

*/

// =================================================================
// BACKEND LOGIC & API (Handles AJAX requests and form submissions)
// =================================================================

// Handle Admin Login
if (isset($_POST['admin_login'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];
    // In a real app, you should use prepared statements to prevent SQL injection
    $sql = "SELECT * FROM users WHERE email='$email' LIMIT 1";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        // In a real app, use password_verify($password, $user['password'])
        if ($password === 'admin123') { // Simplified for demo
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_name'] = $user['name'];
            header("Location: index.php?page=admin&view=dashboard");
            exit();
        }
    }
    header("Location: index.php?page=admin&error=1");
    exit();
}

// Handle Admin Logout
if (isset($_GET['action']) && $_GET['action'] == 'logout') {
    session_destroy();
    header("Location: index.php?page=admin");
    exit();
}

// Handle Gateway Settings Update
if (isset($_POST['update_gateway'])) {
    if (!isset($_SESSION['admin_logged_in'])) {
        die('Unauthorized');
    }
    $merchant_id = $conn->real_escape_string($_POST['merchant_id']);
    $merchant_key = $conn->real_escape_string($_POST['merchant_key']);
    $website = $conn->real_escape_string($_POST['website']);
    $channel_id = $conn->real_escape_string($_POST['channel_id']);
    $industry_type = $conn->real_escape_string($_POST['industry_type']);
    $callback_url = $conn->real_escape_string($_POST['callback_url']);

    $sql = "UPDATE settings SET 
            merchant_id = '$merchant_id', 
            merchant_key = '$merchant_key', 
            website = '$website', 
            channel_id = '$channel_id', 
            industry_type = '$industry_type', 
            callback_url = '$callback_url' 
            WHERE id = 1";

    if ($conn->query($sql)) {
        header("Location: index.php?page=admin&view=gateway&success=1");
    } else {
        header("Location: index.php?page=admin&view=gateway&error=1");
    }
    exit();
}

// Handle User Payment Simulation
if (isset($_POST['user_deposit'])) {
    $amount = floatval($_POST['amount']);
    if ($amount > 0) {
        $txn_id = "TXN" . time() . rand(1000, 9999);
        $user_id = 1; // Static user_id for demo
        $status = 'success'; // Simulate success for demo
        $method = 'UPI';

        $sql = "INSERT INTO transactions (user_id, txn_id, amount, method, status) VALUES ('$user_id', '$txn_id', '$amount', '$method', '$status')";
        $conn->query($sql);

        // Redirect back with success message
        header("Location: index.php?payment=success");
        exit();
    }
}


// API Endpoint for AJAX calls
if (isset($_GET['api'])) {
    header('Content-Type: application/json');
    
    // Dashboard Stats API
    if ($_GET['api'] == 'dashboard_stats') {
        $total_deposits = $conn->query("SELECT SUM(amount) as total FROM transactions WHERE status='success'")->fetch_assoc()['total'] ?? 0;
        $total_users = $conn->query("SELECT COUNT(id) as total FROM users")->fetch_assoc()['total'] ?? 0;
        $successful_payments = $conn->query("SELECT COUNT(id) as total FROM transactions WHERE status='success'")->fetch_assoc()['total'] ?? 0;
        $pending_payments = $conn->query("SELECT COUNT(id) as total FROM transactions WHERE status='pending'")->fetch_assoc()['total'] ?? 0;

        echo json_encode([
            'total_deposits' => number_format($total_deposits, 2),
            'total_users' => $total_users,
            'successful_payments' => $successful_payments,
            'pending_payments' => $pending_payments
        ]);
    }

    // Transactions List API
    if ($_GET['api'] == 'transactions') {
        $search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
        $status_filter = isset($_GET['status']) ? $conn->real_escape_string($_GET['status']) : '';
        
        $sql = "SELECT * FROM transactions WHERE 1=1";
        if (!empty($search)) {
            $sql .= " AND (txn_id LIKE '%$search%' OR user_id LIKE '%$search%')";
        }
        if (!empty($status_filter)) {
            $sql .= " AND status = '$status_filter'";
        }
        $sql .= " ORDER BY created_at DESC";

        $result = $conn->query($sql);
        $transactions = [];
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $transactions[] = $row;
            }
        }
        echo json_encode($transactions);
    }
    exit();
}

// =================================================================
// HTML & VIEW ROUTING
// =================================================================
$page = isset($_GET['page']) ? $_GET['page'] : 'user';

if ($page == 'admin') {
    // ADMIN PANEL VIEW
    if (!isset($_SESSION['admin_logged_in'])) {
        // Show Admin Login Page
        include 'admin_login_view.php';
    } else {
        // Show Admin Dashboard
        include 'admin_dashboard_view.php';
    }
} else {
    // USER WEB PAGE VIEW
    $view = isset($_GET['view']) ? $_GET['view'] : 'home';
    if ($view == 'payment') {
        include 'user_payment_view.php';
    } else {
        include 'user_home_view.php';
    }
}

// Close the database connection at the end
$conn->close();
?>

<?php
// =================================================================
// VIEW FILES (Included based on routing logic above)
// =================================================================

// File: user_home_view.php
function user_home_view() { ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deposit Amount</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; margin: 0; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .container { background-color: #fff; padding: 30px 40px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; width: 100%; max-width: 400px; }
        h2 { color: #333; margin-bottom: 20px; }
        .preset-amounts { display: flex; justify-content: space-around; margin-bottom: 20px; }
        .preset-btn { background-color: #e9ecef; border: 1px solid #ced4da; padding: 10px 15px; border-radius: 5px; cursor: pointer; font-size: 16px; }
        .custom-amount-input { width: calc(100% - 22px); padding: 10px; margin-bottom: 20px; border: 1px solid #ced4da; border-radius: 5px; font-size: 16px; text-align: center; }
        .deposit-btn { background-color: #007bff; color: #fff; border: none; padding: 12px 0; width: 100%; border-radius: 5px; font-size: 18px; cursor: pointer; transition: background-color 0.3s; }
        .deposit-btn:hover { background-color: #0056b3; }
        .success-message { color: #28a745; background-color: #e9f7ef; padding: 10px; border-radius: 5px; margin-bottom: 20px; border: 1px solid #a3e9a4; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Choose Amount to Deposit</h2>
        
        <?php if (isset($_GET['payment']) && $_GET['payment'] == 'success'): ?>
            <div class="success-message">Payment Successful!</div>
        <?php endif; ?>

        <form action="index.php?view=payment" method="POST">
            <div class="preset-amounts">
                <button type="button" class="preset-btn" onclick="setAmount(10)">₹10</button>
                <button type="button" class="preset-btn" onclick="setAmount(50)">₹50</button>
                <button type="button" class="preset-btn" onclick="setAmount(100)">₹100</button>
            </div>
            <input type="number" id="amount" name="amount" class="custom-amount-input" placeholder="Or Enter Custom Amount" required min="1">
            <button type="submit" class="deposit-btn">Deposit Now</button>
        </form>
    </div>
    <script>
        function setAmount(value) {
            document.getElementById('amount').value = value;
        }
    </script>
</body>
</html>
<?php }

// File: user_payment_view.php
function user_payment_view() { 
    $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
    if ($amount <= 0) {
        header("Location: index.php");
        exit();
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Make Payment</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; margin: 0; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .container { background-color: #fff; padding: 30px 40px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; width: 100%; max-width: 400px; }
        .amount-display { background-color: #e9ecef; padding: 15px; border-radius: 8px; margin-bottom: 25px; }
        .amount-display h3 { margin: 0; color: #555; font-size: 18px; }
        .amount-display p { margin: 5px 0 0; color: #007bff; font-size: 32px; font-weight: bold; }
        .payment-options { display: flex; flex-direction: column; gap: 15px; }
        .payment-btn { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 12px; border-radius: 8px; text-decoration: none; font-size: 16px; font-weight: bold; transition: opacity 0.3s; }
        .payment-btn img { height: 24px; }
        .phonepe { background-color: #6739B7; color: white; }
        .gpay { background-color: #EA4335; color: white; }
        .paytm { background-color: #00B9F1; color: white; }
        .other { background-color: #343a40; color: white; }
        .payment-btn:hover { opacity: 0.9; }
    </style>
</head>
<body>
    <div class="container">
        <div class="amount-display">
            <h3>Amount to Pay</h3>
            <p>₹<?php echo htmlspecialchars($amount); ?></p>
        </div>
        
        <div class="payment-options">
            <!-- Demo UPI Intent Links. Replace with your actual UPI details -->
            <a href="upi://pay?pa=your-upi-id@oksbi&pn=YourName&am=<?php echo $amount; ?>&cu=INR" class="payment-btn phonepe">
                <img src="https://img.icons8.com/color/48/000000/phonepe.png" alt="PhonePe"/> Pay with PhonePe
            </a>
            <a href="upi://pay?pa=your-upi-id@oksbi&pn=YourName&am=<?php echo $amount; ?>&cu=INR" class="payment-btn gpay">
                <img src="https://img.icons8.com/color/48/000000/google-pay.png" alt="Google Pay"/> Pay with Google Pay
            </a>
            <a href="upi://pay?pa=your-upi-id@oksbi&pn=YourName&am=<?php echo $amount; ?>&cu=INR" class="payment-btn paytm">
                <img src="https://img.icons8.com/color/48/000000/paytm.png" alt="Paytm"/> Pay with Paytm
            </a>
            <a href="upi://pay?pa=your-upi-id@oksbi&pn=YourName&am=<?php echo $amount; ?>&cu=INR" class="payment-btn other">
                Other UPI Apps
            </a>
        </div>

        <!-- This form simulates a successful payment for the demo -->
        <form action="index.php" method="POST" style="margin-top: 20px;">
            <input type="hidden" name="amount" value="<?php echo htmlspecialchars($amount); ?>">
            <button type="submit" name="user_deposit" style="background-color:#28a745; color:white; border:none; padding:10px; border-radius:5px; cursor:pointer;">Simulate Successful Payment</button>
        </form>
    </div>
</body>
</html>
<?php }

// File: admin_login_view.php
function admin_login_view() { ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; margin: 0; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .login-container { background-color: #fff; padding: 30px 40px; border-radius: 10px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; width: 100%; max-width: 350px; }
        h2 { color: #333; margin-bottom: 25px; }
        .form-group { margin-bottom: 20px; text-align: left; }
        .form-group label { display: block; margin-bottom: 5px; color: #555; }
        .form-group input { width: calc(100% - 22px); padding: 10px; border: 1px solid #ced4da; border-radius: 5px; font-size: 16px; }
        .login-btn { background-color: #17a2b8; color: #fff; border: none; padding: 12px 0; width: 100%; border-radius: 5px; font-size: 18px; cursor: pointer; transition: background-color 0.3s; }
        .login-btn:hover { background-color: #117a8b; }
        .error-message { color: #dc3545; background-color: #f8d7da; padding: 10px; border-radius: 5px; margin-bottom: 20px; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>Admin Panel Login</h2>
        <?php if (isset($_GET['error'])): ?>
            <div class="error-message">Invalid email or password!</div>
        <?php endif; ?>
        <form action="index.php?page=admin" method="POST">
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" required value="admin@example.com">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required value="admin123">
            </div>
            <button type="submit" name="admin_login" class="login-btn">Login</button>
        </form>
    </div>
</body>
</html>
<?php }

// File: admin_dashboard_view.php
function admin_dashboard_view() { 
    global $conn;
    $view = isset($_GET['view']) ? $_GET['view'] : 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - <?php echo ucfirst($view); ?></title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f8f9fa; margin: 0; }
        .admin-wrapper { display: flex; min-height: 100vh; }
        .sidebar { width: 250px; background-color: #343a40; color: #fff; padding-top: 20px; }
        .sidebar h3 { text-align: center; margin-bottom: 30px; }
        .sidebar-menu { list-style: none; padding: 0; margin: 0; }
        .sidebar-menu li a { display: block; color: #adb5bd; padding: 15px 20px; text-decoration: none; transition: background-color 0.3s, color 0.3s; }
        .sidebar-menu li a:hover, .sidebar-menu li a.active { background-color: #495057; color: #fff; }
        .main-content { flex: 1; padding: 30px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .header h2 { margin: 0; }
        .logout-btn { color: #007bff; text-decoration: none; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .stat-card h4 { margin: 0 0 10px; color: #6c757d; }
        .stat-card p { margin: 0; font-size: 24px; font-weight: bold; }
        .content-box { background-color: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px; border-bottom: 1px solid #dee2e6; text-align: left; }
        th { background-color: #f8f9fa; }
        .status { padding: 4px 8px; border-radius: 20px; font-size: 12px; font-weight: bold; }
        .status-success { background-color: #d4edda; color: #155724; }
        .status-pending { background-color: #fff3cd; color: #856404; }
        .status-failed { background-color: #f8d7da; color: #721c24; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; }
        .form-group input { width: 100%; padding: 8px; border: 1px solid #ced4da; border-radius: 4px; box-sizing: border-box; }
        .submit-btn { background-color: #007bff; color: #fff; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; }
        .alert { padding: 15px; margin-bottom: 20px; border: 1px solid transparent; border-radius: 4px; }
        .alert-success { color: #155724; background-color: #d4edda; border-color: #c3e6cb; }
        .filters { display: flex; gap: 15px; margin-bottom: 20px; }
        .filters input, .filters select { padding: 8px; border: 1px solid #ced4da; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <div class="sidebar">
            <h3>Admin Panel</h3>
            <ul class="sidebar-menu">
                <li><a href="index.php?page=admin&view=dashboard" class="<?php echo $view == 'dashboard' ? 'active' : ''; ?>">🏠 Dashboard</a></li>
                <li><a href="index.php?page=admin&view=gateway" class="<?php echo $view == 'gateway' ? 'active' : ''; ?>">💳 Gateway Integration</a></li>
                <li><a href="index.php?page=admin&view=transactions" class="<?php echo $view == 'transactions' ? 'active' : ''; ?>">📜 Transactions</a></li>
            </ul>
        </div>
        <div class="main-content">
            <div class="header">
                <h2><?php echo ucfirst($view); ?></h2>
                <a href="index.php?action=logout" class="logout-btn">Logout</a>
            </div>

            <?php if ($view == 'dashboard'): ?>
                <div class="stats-grid">
                    <div class="stat-card">
                        <h4>Total Deposits</h4>
                        <p id="total_deposits">₹0.00</p>
                    </div>
                    <div class="stat-card">
                        <h4>Total Users</h4>
                        <p id="total_users">0</p>
                    </div>
                    <div class="stat-card">
                        <h4>Successful Payments</h4>
                        <p id="successful_payments">0</p>
                    </div>
                    <div class="stat-card">
                        <h4>Pending Payments</h4>
                        <p id="pending_payments">0</p>
                    </div>
                </div>
                <script>
                    function fetchDashboardData() {
                        fetch('index.php?api=dashboard_stats')
                            .then(response => response.json())
                            .then(data => {
                                document.getElementById('total_deposits').textContent = '₹' + data.total_deposits;
                                document.getElementById('total_users').textContent = data.total_users;
                                document.getElementById('successful_payments').textContent = data.successful_payments;
                                document.getElementById('pending_payments').textContent = data.pending_payments;
                            });
                    }
                    fetchDashboardData();
                    setInterval(fetchDashboardData, 5000); // Refresh every 5 seconds
                </script>

            <?php elseif ($view == 'gateway'): 
                $settings = $conn->query("SELECT * FROM settings WHERE id = 1")->fetch_assoc();
            ?>
                <div class="content-box">
                    <h3>Paytm API Credentials</h3>
                    <?php if(isset($_GET['success'])): ?><div class="alert alert-success">Settings updated successfully!</div><?php endif; ?>
                    <form action="index.php?page=admin&view=gateway" method="POST">
                        <div class="form-group"><label>Merchant ID</label><input type="text" name="merchant_id" value="<?php echo htmlspecialchars($settings['merchant_id']); ?>"></div>
                        <div class="form-group"><label>Merchant Key</label><input type="text" name="merchant_key" value="<?php echo htmlspecialchars($settings['merchant_key']); ?>"></div>
                        <div class="form-group"><label>Website Name</label><input type="text" name="website" value="<?php echo htmlspecialchars($settings['website']); ?>"></div>
                        <div class="form-group"><label>Channel ID</label><input type="text" name="channel_id" value="<?php echo htmlspecialchars($settings['channel_id']); ?>"></div>
                        <div class="form-group"><label>Industry Type</label><input type="text" name="industry_type" value="<?php echo htmlspecialchars($settings['industry_type']); ?>"></div>
                        <div class="form-group"><label>Callback URL</label><input type="text" name="callback_url" value="<?php echo htmlspecialchars($settings['callback_url']); ?>"></div>
                        <button type="submit" name="update_gateway" class="submit-btn">Save Settings</button>
                    </form>
                </div>

            <?php elseif ($view == 'transactions'): ?>
                <div class="content-box">
                    <div class="filters">
                        <input type="text" id="searchInput" placeholder="Search by TXN ID or User ID...">
                        <select id="statusFilter">
                            <option value="">All Statuses</option>
                            <option value="success">Success</option>
                            <option value="pending">Pending</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>
                    <table id="transactionsTable">
                        <thead>
                            <tr>
                                <th>Transaction ID</th>
                                <th>User ID</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Payment Method</th>
                                <th>Date & Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Data will be loaded via AJAX -->
                        </tbody>
                    </table>
                </div>
                <script>
                    function fetchTransactions() {
                        const search = document.getElementById('searchInput').value;
                        const status = document.getElementById('statusFilter').value;
                        const url = `index.php?api=transactions&search=${search}&status=${status}`;

                        fetch(url)
                            .then(response => response.json())
                            .then(data => {
                                const tbody = document.querySelector('#transactionsTable tbody');
                                tbody.innerHTML = '';
                                data.forEach(txn => {
                                    const statusClass = `status-${txn.status}`;
                                    tbody.innerHTML += `
                                        <tr>
                                            <td>${txn.txn_id}</td>
                                            <td>${txn.user_id}</td>
                                            <td>₹${txn.amount}</td>
                                            <td><span class="status ${statusClass}">${txn.status}</span></td>
                                            <td>${txn.method}</td>
                                            <td>${txn.created_at}</td>
                                        </tr>
                                    `;
                                });
                            });
                    }
                    document.getElementById('searchInput').addEventListener('keyup', fetchTransactions);
                    document.getElementById('statusFilter').addEventListener('change', fetchTransactions);
                    fetchTransactions();
                    setInterval(fetchTransactions, 5000); // Auto-refresh every 5 seconds
                </script>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
<?php }

// This is the main router that calls the correct view function
if ($page == 'admin') {
    if (!isset($_SESSION['admin_logged_in'])) {
        admin_login_view();
    } else {
        admin_dashboard_view();
    }
} else {
    $view = isset($_GET['view']) ? $_GET['view'] : 'home';
    if ($view == 'payment') {
        user_payment_view();
    } else {
        user_home_view();
    }
}
?>