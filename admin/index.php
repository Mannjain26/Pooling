<?php
/**
 * admin/index.php — Administrator Dashboard
 * Strict role check: admin only.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

// Global System Statistics
$stats = [
    'total_users'      => (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'drivers'          => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'driver'")->fetchColumn(),
    'passengers'       => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'passenger'")->fetchColumn(),
    'total_rides'      => (int)$pdo->query("SELECT COUNT(*) FROM rides")->fetchColumn(),
    'published_rides'  => (int)$pdo->query("SELECT COUNT(*) FROM rides WHERE status = 'published'")->fetchColumn(),
    'total_bookings'   => (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn(),
    'confirmed_b'      => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'")->fetchColumn(),
    'contact_messages' => (int)$pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn(),
];

// Recent users
$recent_users = $pdo->query("SELECT id, name, email, role, status, created_at FROM users ORDER BY id DESC LIMIT 5")->fetchAll();

// Recent rides
$recent_rides = $pdo->query("
    SELECT r.id, r.origin, r.destination, r.departure_at, r.status, r.price_per_seat, u.name AS driver_name
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    ORDER BY r.id DESC LIMIT 5
")->fetchAll();

$page_title = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <div class="flex items-center gap-2 mb-1">
        <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-red-100 text-red-800 uppercase tracking-wide">Admin Portal</span>
        <span class="text-xs text-gray-500">System Monitoring &amp; Control</span>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Platform Overview</h1>
    </div>
    
    <div class="flex items-center gap-3">
      <a href="/admin/users.php" class="px-4 py-2 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
        Manage Users
      </a>
      <a href="/admin/rides.php" class="px-4 py-2 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
        Manage Rides
      </a>
      <a href="/admin/bookings.php" class="btn-primary py-2 px-4 text-sm font-semibold">
        View Bookings
      </a>
    </div>
  </div>

  <?= render_flash() ?>

  <!-- Global Metrics -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-5 mb-10">
    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
      <span class="text-xs font-bold text-gray-500 uppercase tracking-wide">Total Users</span>
      <p class="text-3xl font-black text-gray-900 mt-2"><?= $stats['total_users'] ?></p>
      <span class="text-xs text-gray-400 mt-1 block"><?= $stats['drivers'] ?> drivers · <?= $stats['passengers'] ?> passengers</span>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
      <span class="text-xs font-bold text-gray-500 uppercase tracking-wide">Published Rides</span>
      <p class="text-3xl font-black text-blue-600 mt-2"><?= $stats['published_rides'] ?></p>
      <span class="text-xs text-gray-400 mt-1 block">Total all-time: <?= $stats['total_rides'] ?></span>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
      <span class="text-xs font-bold text-gray-500 uppercase tracking-wide">Total Bookings</span>
      <p class="text-3xl font-black text-green-600 mt-2"><?= $stats['total_bookings'] ?></p>
      <span class="text-xs text-gray-400 mt-1 block"><?= $stats['confirmed_b'] ?> confirmed</span>
    </div>

    <div class="bg-white p-5 rounded-2xl border border-gray-200 shadow-sm">
      <span class="text-xs font-bold text-gray-500 uppercase tracking-wide">Support Messages</span>
      <p class="text-3xl font-black text-purple-600 mt-2"><?= $stats['contact_messages'] ?></p>
      <span class="text-xs text-gray-400 mt-1 block">Recorded in database</span>
    </div>
  </div>

  <!-- Recent Tables Section -->
  <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
    
    <!-- Recent Users Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
      <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
        <h3 class="font-bold text-gray-900 text-sm">Recent Registered Users</h3>
        <a href="/admin/users.php" class="text-xs font-semibold text-blue-600 hover:text-blue-700">View all &rarr;</a>
      </div>
      <div class="divide-y divide-gray-100">
        <?php foreach ($recent_users as $u): ?>
          <div class="p-4 flex items-center justify-between text-sm">
            <div>
              <p class="font-semibold text-gray-900"><?= e($u['name']) ?></p>
              <p class="text-xs text-gray-500"><?= e($u['email']) ?></p>
            </div>
            <div class="flex items-center gap-2">
              <?= render_badge($u['role']) ?>
              <?= render_badge($u['status']) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Recent Rides Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
      <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
        <h3 class="font-bold text-gray-900 text-sm">Recent Ride Listings</h3>
        <a href="/admin/rides.php" class="text-xs font-semibold text-blue-600 hover:text-blue-700">View all &rarr;</a>
      </div>
      <div class="divide-y divide-gray-100">
        <?php foreach ($recent_rides as $r): ?>
          <div class="p-4 flex items-center justify-between text-sm">
            <div>
              <p class="font-semibold text-gray-900"><?= e($r['origin']) ?> &rarr; <?= e($r['destination']) ?></p>
              <p class="text-xs text-gray-500">Driver: <?= e($r['driver_name']) ?> · <?= date('M j, Y', strtotime($r['departure_at'])) ?></p>
            </div>
            <div class="flex items-center gap-2">
              <?= render_badge($r['status']) ?>
              <span class="text-xs font-bold text-gray-900"><?= format_currency($r['price_per_seat']) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
