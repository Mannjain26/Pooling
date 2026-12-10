<?php
/**
 * admin/bookings.php — Manage system bookings
 * Strict role check: admin only.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

// Filter parameters
$status_filter = $_GET['status'] ?? 'all';
$q = trim($_GET['q'] ?? '');

$conditions = ['1=1'];
$params = [];

if ($status_filter !== 'all' && in_array($status_filter, ['pending', 'confirmed', 'rejected', 'cancelled', 'completed'])) {
    $conditions[] = "b.status = :status";
    $params[':status'] = $status_filter;
}

if (!empty($q)) {
    $conditions[] = "(r.origin LIKE :q OR r.destination LIKE :q OR u_pass.name LIKE :q OR u_driv.name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

$where = implode(' AND ', $conditions);

$sql = "
    SELECT b.*,
           r.origin, r.destination, r.departure_at,
           u_pass.name AS passenger_name, u_pass.email AS passenger_email,
           u_driv.name AS driver_name, u_driv.email AS driver_email
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users u_pass ON b.passenger_id = u_pass.id
    JOIN users u_driv ON r.driver_id = u_driv.id
    WHERE $where
    ORDER BY b.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$page_title = 'Manage Bookings — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <div class="flex items-center gap-2 mb-1">
        <a href="/admin/index.php" class="text-xs font-semibold text-blue-600 hover:underline">&larr; Admin Overview</a>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">All System Bookings</h1>
      <p class="text-gray-600 text-sm mt-1">Audit passenger seat reservations, financial totals, and transaction states.</p>
    </div>
  </div>

  <?= render_flash() ?>

  <!-- Filters Row -->
  <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/bookings.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search route, passenger, or driver..."
             class="px-4 py-2 rounded-xl border border-gray-300 text-sm w-full sm:w-80 focus:ring-blue-500 focus:outline-none focus:ring-2">
      <select name="status" class="px-3 py-2 rounded-xl border border-gray-300 text-sm text-gray-700 focus:outline-none">
        <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="confirmed" <?= $status_filter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
      </select>
      <button type="submit" class="btn-primary py-2 px-4 text-xs font-bold">Filter</button>
      <?php if (!empty($q) || $status_filter !== 'all'): ?>
        <a href="/admin/bookings.php" class="text-xs text-gray-500 hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-gray-500">
      Total: <?= count($bookings) ?> bookings
    </div>
  </div>

  <!-- Bookings Table -->
  <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 border-b border-gray-200 text-xs uppercase font-semibold text-gray-500 tracking-wider">
          <tr>
            <th class="px-6 py-3.5">Booking ID / Route</th>
            <th class="px-6 py-3.5">Passenger</th>
            <th class="px-6 py-3.5">Driver</th>
            <th class="px-6 py-3.5">Seats &amp; Total</th>
            <th class="px-6 py-3.5">Status</th>
            <th class="px-6 py-3.5">Date</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($bookings as $b): ?>
            <tr class="hover:bg-gray-50/70 transition-colors">
              <td class="px-6 py-4">
                <span class="text-xs text-gray-400 font-mono">#<?= $b['id'] ?> (Ride #<?= $b['ride_id'] ?>)</span>
                <div class="font-bold text-gray-900 mt-0.5">
                  <?= e($b['origin']) ?> &rarr; <?= e($b['destination']) ?>
                </div>
                <div class="text-xs text-gray-500 mt-0.5">
                  Trip Date: <?= date('M j, Y', strtotime($b['departure_at'])) ?>
                </div>
              </td>
              <td class="px-6 py-4">
                <div class="font-semibold text-gray-900"><?= e($b['passenger_name']) ?></div>
                <div class="text-xs text-gray-400"><?= e($b['passenger_email']) ?></div>
              </td>
              <td class="px-6 py-4">
                <div class="font-semibold text-gray-900"><?= e($b['driver_name']) ?></div>
                <div class="text-xs text-gray-400"><?= e($b['driver_email']) ?></div>
              </td>
              <td class="px-6 py-4 text-xs">
                <div><strong><?= (int)$b['seats_requested'] ?></strong> seat(s)</div>
                <div class="text-gray-900 font-bold mt-0.5"><?= format_currency($b['total_price']) ?></div>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($b['status']) ?>
              </td>
              <td class="px-6 py-4 text-xs text-gray-500">
                <?= date('M j, Y · g:i A', strtotime($b['created_at'])) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
