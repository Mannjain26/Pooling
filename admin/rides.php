<?php
/**
 * admin/rides.php — Manage system ride listings
 * Strict role check: admin only.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();

// Handle ride cancellation by admin
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $ride_id = (int)($_POST['ride_id'] ?? 0);
    $action  = $_POST['action'] ?? '';

    if ($ride_id > 0 && $action === 'cancel') {
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE rides SET status = 'cancelled' WHERE id = :id");
            $upd->execute([':id' => $ride_id]);

            // Cancel any pending/confirmed bookings on this ride
            $b_upd = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE ride_id = :rid AND status IN ('pending', 'confirmed')");
            $b_upd->execute([':rid' => $ride_id]);

            $pdo->commit();
            flash_set('success', 'Ride listing #' . $ride_id . ' has been cancelled by admin.');
        } catch (PDOException $e) {
            $pdo->rollBack();
            flash_set('error', 'Failed to cancel the ride.');
        }
    }
    redirect('/admin/rides.php');
}

// Filters
$status_filter = $_GET['status'] ?? 'all';
$q = trim($_GET['q'] ?? '');

$conditions = ['1=1'];
$params = [];

if ($status_filter !== 'all' && in_array($status_filter, ['published', 'completed', 'cancelled'])) {
    $conditions[] = "r.status = :status";
    $params[':status'] = $status_filter;
}

if (!empty($q)) {
    $conditions[] = "(r.origin LIKE :q OR r.destination LIKE :q OR u.name LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

$where = implode(' AND ', $conditions);

$sql = "
    SELECT r.*,
           u.name AS driver_name, u.email AS driver_email,
           (SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id) AS bookings_count
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    WHERE $where
    ORDER BY r.id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rides = $stmt->fetchAll();

$page_title = 'Manage Rides — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <div class="flex items-center gap-2 mb-1">
        <a href="/admin/index.php" class="text-xs font-semibold text-blue-600 hover:underline">&larr; Admin Overview</a>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Ride Listings Management</h1>
      <p class="text-gray-600 text-sm mt-1">Review all published, completed, or cancelled rides across the platform.</p>
    </div>
  </div>

  <?= render_flash() ?>

  <!-- Filters Row -->
  <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/rides.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search route or driver name..."
             class="px-4 py-2 rounded-xl border border-gray-300 text-sm w-full sm:w-80 focus:ring-blue-500 focus:outline-none focus:ring-2">
      <select name="status" class="px-3 py-2 rounded-xl border border-gray-300 text-sm text-gray-700 focus:outline-none">
        <option value="all" <?= $status_filter === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="published" <?= $status_filter === 'published' ? 'selected' : '' ?>>Published</option>
        <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled" <?= $status_filter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
      </select>
      <button type="submit" class="btn-primary py-2 px-4 text-xs font-bold">Filter</button>
      <?php if (!empty($q) || $status_filter !== 'all'): ?>
        <a href="/admin/rides.php" class="text-xs text-gray-500 hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-gray-500">
      Total: <?= count($rides) ?> listings
    </div>
  </div>

  <!-- Rides Table -->
  <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 border-b border-gray-200 text-xs uppercase font-semibold text-gray-500 tracking-wider">
          <tr>
            <th class="px-6 py-3.5">ID / Route</th>
            <th class="px-6 py-3.5">Driver</th>
            <th class="px-6 py-3.5">Departure</th>
            <th class="px-6 py-3.5">Seats &amp; Price</th>
            <th class="px-6 py-3.5">Status</th>
            <th class="px-6 py-3.5 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($rides as $r): ?>
            <tr class="hover:bg-gray-50/70 transition-colors">
              <td class="px-6 py-4">
                <span class="text-xs text-gray-400 font-mono">#<?= $r['id'] ?></span>
                <div class="font-bold text-gray-900 mt-0.5">
                  <?= e($r['origin']) ?> &rarr; <?= e($r['destination']) ?>
                </div>
              </td>
              <td class="px-6 py-4">
                <div class="font-semibold text-gray-900"><?= e($r['driver_name']) ?></div>
                <div class="text-xs text-gray-400"><?= e($r['driver_email']) ?></div>
              </td>
              <td class="px-6 py-4 text-xs text-gray-600">
                <?= date('M j, Y · g:i A', strtotime($r['departure_at'])) ?>
              </td>
              <td class="px-6 py-4 text-xs">
                <div><strong><?= (int)$r['available_seats'] ?></strong>/<?= (int)$r['total_seats'] ?> seats avail</div>
                <div class="text-gray-900 font-bold mt-0.5"><?= format_currency($r['price_per_seat']) ?></div>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($r['status']) ?>
              </td>
              <td class="px-6 py-4 text-right space-x-2">
                <a href="/ride-details.php?id=<?= $r['id'] ?>" class="text-xs text-blue-600 hover:underline font-semibold" target="_blank">
                  View
                </a>
                <?php if ($r['status'] === 'published'): ?>
                  <form action="/admin/rides.php" method="POST" class="inline" onsubmit="return confirm('Cancel this ride listing as admin?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ride_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="text-xs text-red-600 hover:text-red-800 font-semibold px-2 py-1 rounded hover:bg-red-50">
                      Cancel
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
