<?php
/**
 * my-rides.php — Manage driver's own published rides
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('driver');

$pdo = db();
$driver_id = current_user_id();

// Handle status change actions (e.g. Cancel ride or mark completed)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $action  = $_POST['action'] ?? '';
    $ride_id = (int)($_POST['ride_id'] ?? 0);

    if ($ride_id > 0) {
        // Fetch ride ensuring ownership
        $stmt = $pdo->prepare("SELECT id, status, available_seats, total_seats FROM rides WHERE id = :id AND driver_id = :did");
        $stmt->execute([':id' => $ride_id, ':did' => $driver_id]);
        $ride = $stmt->fetch();

        if ($ride) {
            if ($action === 'cancel' && $ride['status'] === 'published') {
                $pdo->beginTransaction();
                try {
                    // Update ride status to cancelled
                    $u_stmt = $pdo->prepare("UPDATE rides SET status = 'cancelled' WHERE id = :id");
                    $u_stmt->execute([':id' => $ride_id]);

                    // Update any pending bookings to rejected/cancelled
                    $b_stmt = $pdo->prepare("
                        UPDATE bookings 
                        SET status = 'cancelled' 
                        WHERE ride_id = :id AND status IN ('pending', 'confirmed')
                    ");
                    $b_stmt->execute([':id' => $ride_id]);

                    $pdo->commit();
                    flash_set('success', 'Ride listing #' . $ride_id . ' has been cancelled.');
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    flash_set('error', 'Failed to cancel the ride. Please try again.');
                }
            } elseif ($action === 'complete' && $ride['status'] === 'published') {
                $pdo->beginTransaction();
                try {
                    $u_stmt = $pdo->prepare("UPDATE rides SET status = 'completed' WHERE id = :id");
                    $u_stmt->execute([':id' => $ride_id]);

                    // Complete confirmed bookings
                    $b_stmt = $pdo->prepare("
                        UPDATE bookings 
                        SET status = 'completed' 
                        WHERE ride_id = :id AND status = 'confirmed'
                    ");
                    $b_stmt->execute([':id' => $ride_id]);

                    $pdo->commit();
                    flash_set('success', 'Ride #' . $ride_id . ' marked as completed.');
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    flash_set('error', 'Failed to update ride status.');
                }
            }
        }
    }
    redirect('/my-rides.php');
}

// Filter tab: all, active, completed, cancelled
$tab = $_GET['tab'] ?? 'all';
$allowed_tabs = ['all', 'published', 'completed', 'cancelled'];
if (!in_array($tab, $allowed_tabs)) $tab = 'all';

$sql = "
    SELECT r.*, 
           v.make_model AS vehicle_name, 
           v.registration_number,
           (SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'pending') AS pending_requests_count,
           (SELECT COUNT(*) FROM bookings b WHERE b.ride_id = r.id AND b.status = 'confirmed') AS confirmed_passengers_count
    FROM rides r
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE r.driver_id = :did
";

$params = [':did' => $driver_id];

if ($tab !== 'all') {
    $sql .= " AND r.status = :status";
    $params[':status'] = $tab;
}

$sql .= " ORDER BY r.departure_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rides = $stmt->fetchAll();

$page_title = 'My Rides';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">My Offered Rides</h1>
      <p class="text-gray-600 text-sm mt-1">Review your published journeys, manage passenger bookings, or cancel listings.</p>
    </div>
    <a href="/offer-ride.php" class="btn-primary py-2.5 px-5 text-sm inline-flex items-center gap-2">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
      </svg>
      Offer a New Ride
    </a>
  </div>

  <?= render_flash() ?>

  <!-- Tabs Navigation -->
  <div class="flex items-center gap-2 border-b border-gray-200 mb-6 overflow-x-auto">
    <a href="/my-rides.php?tab=all" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'all' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      All Rides
    </a>
    <a href="/my-rides.php?tab=published" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'published' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Active / Published
    </a>
    <a href="/my-rides.php?tab=completed" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'completed' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Completed
    </a>
    <a href="/my-rides.php?tab=cancelled" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'cancelled' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Cancelled
    </a>
  </div>

  <?php if (empty($rides)): ?>
    <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center">
      <div class="w-16 h-16 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4">
        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17H9V5l-2 2m10 10V9l-3-4H5"/>
        </svg>
      </div>
      <h3 class="text-lg font-bold text-gray-900 mb-1">No rides found</h3>
      <p class="text-sm text-gray-500 mb-6">You don't have any ride listings matching this category yet.</p>
      <a href="/offer-ride.php" class="btn-primary py-2.5 px-5 text-sm inline-flex">
        Publish Your First Ride
      </a>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($rides as $r): ?>
        <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm hover:border-gray-300 transition-colors">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            
            <!-- Route and details -->
            <div class="space-y-2">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="text-base sm:text-lg font-bold text-gray-900">
                  <?= e($r['origin']) ?>
                </span>
                <span class="text-gray-400">&rarr;</span>
                <span class="text-base sm:text-lg font-bold text-gray-900">
                  <?= e($r['destination']) ?>
                </span>
                <?= render_badge($r['status']) ?>
              </div>

              <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs sm:text-sm text-gray-500">
                <div class="flex items-center gap-1.5">
                  <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                  </svg>
                  <span><?= date('D, M j, Y · g:i A', strtotime($r['departure_at'])) ?></span>
                </div>

                <div class="flex items-center gap-1.5">
                  <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                  </svg>
                  <span>
                    <strong><?= (int)$r['available_seats'] ?></strong> of <?= (int)$r['total_seats'] ?> seats left
                  </span>
                </div>

                <?php if ($r['vehicle_name']): ?>
                  <div class="flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    <span><?= e($r['vehicle_name']) ?></span>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Pending request alert -->
              <?php if ((int)$r['pending_requests_count'] > 0): ?>
                <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">
                  <span>🔔 <?= (int)$r['pending_requests_count'] ?> pending booking request(s) waiting for your review</span>
                  <a href="/ride-requests.php?ride_id=<?= $r['id'] ?>" class="underline ml-1">Review now &rarr;</a>
                </div>
              <?php endif; ?>
            </div>

            <!-- Price & Actions -->
            <div class="flex items-center justify-between lg:justify-end gap-4 pt-3 lg:pt-0 border-t lg:border-t-0 border-gray-100">
              <div class="text-left lg:text-right">
                <span class="text-xs text-gray-500 block">Seat Price</span>
                <span class="text-lg font-extrabold text-gray-900"><?= format_currency($r['price_per_seat']) ?></span>
              </div>

              <div class="flex items-center gap-2">
                <a href="/ride-details.php?id=<?= $r['id'] ?>" class="px-3.5 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                  Details
                </a>

                <?php if ($r['status'] === 'published'): ?>
                  <!-- Mark Complete Form -->
                  <form action="/my-rides.php" method="POST" onsubmit="return confirm('Mark this ride as completed?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ride_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="complete">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-green-50 text-green-700 hover:bg-green-100 text-xs font-semibold transition border border-green-200">
                      Complete
                    </button>
                  </form>

                  <!-- Cancel Form -->
                  <form action="/my-rides.php" method="POST" onsubmit="return confirm('Are you sure you want to cancel this ride listing? Confirmed bookings will also be cancelled.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="ride_id" value="<?= $r['id'] ?>">
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="px-3 py-2 rounded-xl bg-red-50 text-red-700 hover:bg-red-100 text-xs font-semibold transition border border-red-200">
                      Cancel
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
