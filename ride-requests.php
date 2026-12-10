<?php
/**
 * ride-requests.php — Review & manage booking requests for driver's rides
 * Driver can accept or reject requests with atomic seat reservation.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('driver');

$pdo = db();
$driver_id = current_user_id();

// Handle Accept / Reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $booking_id = (int)($_POST['booking_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($booking_id > 0 && in_array($action, ['accept', 'reject'])) {
        try {
            $pdo->beginTransaction();

            // Lock booking and parent ride row
            $b_stmt = $pdo->prepare("
                SELECT b.id, b.ride_id, b.seats_requested, b.status AS booking_status,
                       r.driver_id, r.available_seats, r.status AS ride_status
                FROM bookings b
                JOIN rides r ON b.ride_id = r.id
                WHERE b.id = :bid AND r.driver_id = :did
                FOR UPDATE
            ");
            $b_stmt->execute([':bid' => $booking_id, ':did' => $driver_id]);
            $b = $b_stmt->fetch();

            if (!$b) {
                $pdo->rollBack();
                flash_set('error', 'Booking request not found or not owned by you.');
            } elseif ($b['booking_status'] !== 'pending') {
                $pdo->rollBack();
                flash_set('error', 'This request has already been processed (current status: ' . $b['booking_status'] . ').');
            } elseif ($action === 'accept') {
                $seats_req = (int)$b['seats_requested'];
                $avail     = (int)$b['available_seats'];

                if ($avail < $seats_req) {
                    $pdo->rollBack();
                    flash_set('error', 'Cannot accept request: Not enough remaining seats available (' . $avail . ' available, ' . $seats_req . ' requested).');
                } else {
                    // Update booking status to confirmed
                    $upd_b = $pdo->prepare("UPDATE bookings SET status = 'confirmed' WHERE id = :bid");
                    $upd_b->execute([':bid' => $booking_id]);

                    // Deduct seats atomically
                    $upd_r = $pdo->prepare("UPDATE rides SET available_seats = available_seats - :seats WHERE id = :rid");
                    $upd_r->execute([':seats' => $seats_req, ':rid' => $b['ride_id']]);

                    $pdo->commit();
                    flash_set('success', 'Booking request #' . $booking_id . ' accepted! Seats reserved.');
                }
            } elseif ($action === 'reject') {
                // Update booking status to rejected without altering seats
                $upd_b = $pdo->prepare("UPDATE bookings SET status = 'rejected' WHERE id = :bid");
                $upd_b->execute([':bid' => $booking_id]);

                $pdo->commit();
                flash_set('success', 'Booking request #' . $booking_id . ' has been rejected.');
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('error', 'Database error while processing booking request.');
        }
    }
    redirect('/ride-requests.php' . (isset($_GET['ride_id']) ? '?ride_id=' . (int)$_GET['ride_id'] : ''));
}

// Filter parameters
$ride_filter = (int)($_GET['ride_id'] ?? 0);
$status_filter = $_GET['status'] ?? 'pending';
$allowed_statuses = ['all', 'pending', 'confirmed', 'rejected', 'cancelled'];
if (!in_array($status_filter, $allowed_statuses)) $status_filter = 'pending';

// Query all requests on driver's rides
$sql = "
    SELECT b.*,
           r.origin, r.destination, r.departure_at, r.available_seats, r.total_seats,
           u.name AS passenger_name, u.email AS passenger_email, u.phone AS passenger_phone
    FROM bookings b
    JOIN rides r ON b.ride_id = r.id
    JOIN users u ON b.passenger_id = u.id
    WHERE r.driver_id = :did
";
$params = [':did' => $driver_id];

if ($ride_filter > 0) {
    $sql .= " AND r.id = :rid";
    $params[':rid'] = $ride_filter;
}

if ($status_filter !== 'all') {
    $sql .= " AND b.status = :status";
    $params[':status'] = $status_filter;
}

$sql .= " ORDER BY b.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Get list of driver's rides for quick dropdown filter
$rides_list_stmt = $pdo->prepare("SELECT id, origin, destination, departure_at FROM rides WHERE driver_id = :did ORDER BY departure_at DESC LIMIT 20");
$rides_list_stmt->execute([':did' => $driver_id]);
$driver_rides_list = $rides_list_stmt->fetchAll();

$page_title = 'Ride Requests';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Passenger Ride Requests</h1>
      <p class="text-gray-600 text-sm mt-1">Review passenger booking requests, approve confirmed travelers, or reject requests.</p>
    </div>
    <a href="/my-rides.php" class="px-4 py-2 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50 transition">
      &larr; Back to My Rides
    </a>
  </div>

  <?= render_flash() ?>

  <!-- Filters Row -->
  <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <!-- Status Tabs -->
    <div class="flex items-center gap-1 overflow-x-auto">
      <a href="/ride-requests.php?status=pending<?= $ride_filter ? '&ride_id='.$ride_filter : '' ?>" 
         class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition <?= $status_filter === 'pending' ? 'bg-amber-100 text-amber-900' : 'text-gray-600 hover:bg-gray-100' ?>">
        Pending
      </a>
      <a href="/ride-requests.php?status=confirmed<?= $ride_filter ? '&ride_id='.$ride_filter : '' ?>" 
         class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition <?= $status_filter === 'confirmed' ? 'bg-green-100 text-green-900' : 'text-gray-600 hover:bg-gray-100' ?>">
        Confirmed
      </a>
      <a href="/ride-requests.php?status=all<?= $ride_filter ? '&ride_id='.$ride_filter : '' ?>" 
         class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition <?= $status_filter === 'all' ? 'bg-blue-100 text-blue-900' : 'text-gray-600 hover:bg-gray-100' ?>">
        All Statuses
      </a>
    </div>

    <!-- Ride Filter Dropdown -->
    <div class="flex items-center gap-2">
      <span class="text-xs font-semibold text-gray-500 uppercase">Ride:</span>
      <select onchange="window.location.href = '/ride-requests.php?status=<?= $status_filter ?>&ride_id=' + this.value" 
              class="px-3 py-1.5 rounded-lg border border-gray-300 text-xs text-gray-700 focus:outline-none max-w-xs">
        <option value="0">All My Rides</option>
        <?php foreach ($driver_rides_list as $dr): ?>
          <option value="<?= $dr['id'] ?>" <?= $ride_filter === (int)$dr['id'] ? 'selected' : '' ?>>
            #<?= $dr['id'] ?>: <?= e($dr['origin']) ?> &rarr; <?= e($dr['destination']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <?php if (empty($requests)): ?>
    <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center">
      <div class="w-16 h-16 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-4">
        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6 6 0 10-12 0v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
        </svg>
      </div>
      <h3 class="text-lg font-bold text-gray-900 mb-1">No requests found</h3>
      <p class="text-sm text-gray-500">There are no passenger requests matching this view.</p>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($requests as $req): ?>
        <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-sm hover:border-gray-300 transition-colors">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">

            <!-- Passenger and Trip Details -->
            <div class="space-y-3 flex-1">
              <div class="flex items-center gap-3 flex-wrap">
                <span class="font-bold text-base text-gray-900"><?= e($req['passenger_name']) ?></span>
                <span class="text-xs text-gray-400">requested</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-blue-100 text-blue-800">
                  <?= (int)$req['seats_requested'] ?> <?= (int)$req['seats_requested'] === 1 ? 'seat' : 'seats' ?>
                </span>
                <?= render_badge($req['status']) ?>
              </div>

              <!-- Route info -->
              <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs sm:text-sm text-gray-600">
                <div class="font-medium text-gray-900">
                  <?= e($req['origin']) ?> &rarr; <?= e($req['destination']) ?>
                </div>
                <div><?= date('D, M j, Y · g:i A', strtotime($req['departure_at'])) ?></div>
                <div class="text-gray-500">
                  Remaining capacity on ride: <strong><?= (int)$req['available_seats'] ?></strong> seats
                </div>
              </div>

              <!-- Message note -->
              <?php if (!empty($req['message'])): ?>
                <div class="text-xs text-gray-600 bg-gray-50 p-3 rounded-xl border border-gray-100">
                  <span class="font-bold text-gray-700">Passenger message:</span>
                  <p class="mt-0.5 italic">"<?= e($req['message']) ?>"</p>
                </div>
              <?php endif; ?>

              <!-- Contact if confirmed -->
              <?php if ($req['status'] === 'confirmed'): ?>
                <div class="flex items-center gap-4 text-xs font-semibold text-green-700 bg-green-50 p-2.5 rounded-xl border border-green-100">
                  <span>✉ Email: <?= e($req['passenger_email']) ?></span>
                  <?php if ($req['passenger_phone']): ?>
                    <span>📞 Phone: <?= e($req['passenger_phone']) ?></span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Total Price & Actions -->
            <div class="flex items-center justify-between lg:justify-end gap-6 pt-3 lg:pt-0 border-t lg:border-t-0 border-gray-100 shrink-0">
              <div class="text-left lg:text-right">
                <span class="text-xs text-gray-500 block">Total Fare</span>
                <span class="text-xl font-extrabold text-gray-900"><?= format_currency($req['total_price']) ?></span>
                <span class="text-xs text-gray-400 block"><?= format_currency($req['price_per_seat_snapshot']) ?>/seat</span>
              </div>

              <?php if ($req['status'] === 'pending'): ?>
                <div class="flex items-center gap-2">
                  <!-- Accept Form -->
                  <form action="/ride-requests.php" method="POST" onsubmit="return confirm('Accept this passenger and reserve <?= (int)$req['seats_requested'] ?> seat(s)?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $req['id'] ?>">
                    <input type="hidden" name="action" value="accept">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-green-600 hover:bg-green-700 text-white text-xs font-bold transition shadow-sm">
                      Accept &amp; Reserve
                    </button>
                  </form>

                  <!-- Reject Form -->
                  <form action="/ride-requests.php" method="POST" onsubmit="return confirm('Reject this booking request?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="booking_id" value="<?= $req['id'] ?>">
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold transition border border-red-200">
                      Reject
                    </button>
                  </form>
                </div>
              <?php endif; ?>

            </div>

          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
