<?php
/**
 * my-bookings.php — Manage passenger's ride bookings
 * Allows passenger to view their booking requests and cancel eligible bookings safely.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('passenger');

$pdo = db();
$passenger_id = current_user_id();

// Handle cancellation request by passenger
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($booking_id > 0 && $action === 'cancel') {
        try {
            $pdo->beginTransaction();

            // Lock booking row to prevent race condition
            $stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.passenger_id, b.seats_requested, b.status, r.departure_at
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                WHERE b.id = :bid AND b.passenger_id = :pid
                FOR UPDATE
            ");
            $stmt->execute([':bid' => $booking_id, ':pid' => $passenger_id]);
            $b = $stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking request not found or access denied.');
            } elseif (!in_array($b['status'], ['pending', 'confirmed'])) {
                $pdo->rollBack();
                flash_set('error', 'This booking can no longer be cancelled (current status: ' . $b['status'] . ').');
            } else {
                $was_confirmed = ($b['status'] === 'confirmed');

                // Update booking status to cancelled
                $upd = $pdo->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = :bid");
                $upd->execute([':bid' => $booking_id]);

                // If it was confirmed, restore the reserved seats to the ride
                if ($was_confirmed) {
                    $r_upd = $pdo->prepare("
                        UPDATE rides 
                        SET available_seats = available_seats + :seats 
                        WHERE id = :rid
                    ");
                    $r_upd->execute([
                        ':seats' => (int)$b['seats_requested'],
                        ':rid'   => (int)$b['ride_id'],
                    ]);
                }

                $pdo->commit();
                flash_set('success', 'Booking #' . $booking_id . ' has been cancelled successfully.');
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('error', 'Database error while cancelling booking.');
        }
    }
    redirect('/my-bookings.php');
}

// Fetch all passenger bookings
$tab = $_GET['tab'] ?? 'all';
$allowed_tabs = ['all', 'pending', 'confirmed', 'completed', 'cancelled'];
if (!in_array($tab, $allowed_tabs)) $tab = 'all';

$sql = "
    SELECT b.*,
           r.origin, r.destination, r.departure_at, r.status AS ride_status,
           u.name AS driver_name, u.phone AS driver_phone,
           v.make_model AS vehicle_name
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE b.passenger_id = :pid
";

$params = [':pid' => $passenger_id];
if ($tab !== 'all') {
    $sql .= " AND b.status = :status";
    $params[':status'] = $tab;
}
$sql .= " ORDER BY b.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$page_title = 'My Bookings';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">My Bookings</h1>
      <p class="text-gray-600 text-sm mt-1">Review your travel requests, confirmed seats, and past journeys.</p>
    </div>
    <a href="/find-rides.php" class="btn-primary py-2.5 px-5 text-sm inline-flex items-center gap-2">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
      </svg>
      Find a Ride
    </a>
  </div>

  <?= render_flash() ?>

  <!-- Tabs Navigation -->
  <div class="flex items-center gap-2 border-b border-gray-200 mb-6 overflow-x-auto">
    <a href="/my-bookings.php?tab=all" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'all' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      All Requests
    </a>
    <a href="/my-bookings.php?tab=pending" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'pending' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Pending Approval
    </a>
    <a href="/my-bookings.php?tab=confirmed" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'confirmed' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Confirmed
    </a>
    <a href="/my-bookings.php?tab=completed" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'completed' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Completed
    </a>
    <a href="/my-bookings.php?tab=cancelled" 
       class="px-4 py-2 text-sm font-semibold border-b-2 whitespace-nowrap <?= $tab === 'cancelled' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">
      Cancelled / Rejected
    </a>
  </div>

  <?php if (empty($bookings)): ?>
    <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center">
      <div class="w-16 h-16 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4">
        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
        </svg>
      </div>
      <h3 class="text-lg font-bold text-gray-900 mb-1">No bookings found</h3>
      <p class="text-sm text-gray-500 mb-6">You haven't requested any seats in this category yet.</p>
      <a href="/find-rides.php" class="btn-primary py-2.5 px-5 text-sm inline-flex">
        Explore Available Rides
      </a>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($bookings as $b): ?>
        <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm hover:border-gray-300 transition-colors">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">

            <!-- Route and details -->
            <div class="space-y-2">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="text-base sm:text-lg font-bold text-gray-900"><?= e($b['origin']) ?></span>
                <span class="text-gray-400">&rarr;</span>
                <span class="text-base sm:text-lg font-bold text-gray-900"><?= e($b['destination']) ?></span>
                <?= render_badge($b['status']) ?>
              </div>

              <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs sm:text-sm text-gray-500">
                <div class="flex items-center gap-1.5 font-medium text-gray-700">
                  <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                  </svg>
                  <span><?= date('D, M j, Y · g:i A', strtotime($b['departure_at'])) ?></span>
                </div>

                <div class="flex items-center gap-1.5">
                  <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                  </svg>
                  <span>Driver: <strong><?= e($b['driver_name']) ?></strong></span>
                </div>

                <div class="flex items-center gap-1.5">
                  <span class="px-2 py-0.5 rounded bg-gray-100 font-semibold text-gray-800 text-xs">
                    <?= (int)$b['seats_requested'] ?> <?= (int)$b['seats_requested'] === 1 ? 'seat' : 'seats' ?> reserved
                  </span>
                </div>
              </div>

              <?php if (!empty($b['message'])): ?>
                <p class="text-xs text-gray-500 italic bg-gray-50 px-3 py-1.5 rounded-lg border border-gray-100 inline-block">
                  Your note: "<?= e($b['message']) ?>"
                </p>
              <?php endif; ?>

              <?php if ($b['status'] === 'confirmed' && $b['driver_phone']): ?>
                <p class="text-xs font-semibold text-green-700">
                  📞 Driver Contact: <?= e($b['driver_phone']) ?>
                </p>
              <?php endif; ?>
            </div>

            <!-- Price & Actions -->
            <div class="flex items-center justify-between lg:justify-end gap-4 pt-3 lg:pt-0 border-t lg:border-t-0 border-gray-100">
              <div class="text-left lg:text-right">
                <span class="text-xs text-gray-500 block">Total Due</span>
                <span class="text-lg font-extrabold text-gray-900"><?= format_currency($b['total_price']) ?></span>
                <span class="text-xs text-gray-400 block"><?= format_currency($b['price_per_seat_snapshot']) ?>/seat</span>
              </div>

              <div class="flex items-center gap-2">
                <a href="/ride-details.php?id=<?= $b['ride_id'] ?>" class="px-3.5 py-2 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                  Ride Details
                </a>

                <?php if (in_array($b['status'], ['pending', 'confirmed'])): ?>
                  <!-- Cancel Booking Form -->
                  <form action="/my-bookings.php" method="POST" onsubmit="return confirm('Are you sure you want to cancel this booking request?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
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
