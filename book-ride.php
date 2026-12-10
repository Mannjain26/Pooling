<?php
/**
 * book-ride.php — Request seats on a published ride
 * Requires passenger authentication.
 * Transactional row-locking via SELECT ... FOR UPDATE prevents race conditions.
 * Styled with Pine & Cream design tokens and clear UPI/cash disclaimers.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('passenger');

$pdo = db();
$passenger_id = current_user_id();

$ride_id = (int)($_GET['ride_id'] ?? $_POST['ride_id'] ?? 0);

if ($ride_id <= 0) {
    flash_set('error', 'Invalid ride request.');
    redirect('/find-rides.php');
}

// Fetch ride details
$stmt = $pdo->prepare("
    SELECT r.*, 
           u.id AS driver_id, u.name AS driver_name, u.phone AS driver_phone,
           v.make_model AS vehicle_name
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE r.id = :id
");
$stmt->execute([':id' => $ride_id]);
$ride = $stmt->fetch();

if (!$ride) {
    flash_set('error', 'The requested ride could not be found.');
    redirect('/find-rides.php');
}

// Cannot book own ride
if ((int)$ride['driver_id'] === $passenger_id) {
    flash_set('error', 'You cannot book seats on a ride you are driving.');
    redirect('/ride-details.php?id=' . $ride_id);
}

// Check ride status
if ($ride['status'] !== 'published') {
    flash_set('error', 'This ride is no longer accepting bookings.');
    redirect('/ride-details.php?id=' . $ride_id);
}

// Check departure time
if (strtotime($ride['departure_at']) <= time()) {
    flash_set('error', 'This ride has already departed.');
    redirect('/ride-details.php?id=' . $ride_id);
}

// Check if passenger already has a pending or confirmed booking
$existing = $pdo->prepare("
    SELECT id, status FROM bookings 
    WHERE ride_id = :rid AND passenger_id = :pid AND status IN ('pending', 'confirmed')
    LIMIT 1
");
$existing->execute([':rid' => $ride_id, ':pid' => $passenger_id]);
if ($existing->fetch()) {
    flash_set('warning', 'You already have an active booking request for this ride.');
    redirect('/my-bookings.php');
}

$errors = [];
$seats_requested = 1;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $seats_requested = (int)($_POST['seats_requested'] ?? 1);
    $message = trim($_POST['message'] ?? '');

    if ($seats_requested < 1) {
        $errors['seats_requested'] = 'Please request at least 1 seat.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Pessimistic lock row to avoid concurrency races
            $lockStmt = $pdo->prepare("
                SELECT id, available_seats, price_per_seat, status, departure_at 
                FROM rides 
                WHERE id = :id 
                FOR UPDATE
            ");
            $lockStmt->execute([':id' => $ride_id]);
            $lockedRide = $lockStmt->fetch();

            if (!$lockedRide || $lockedRide['status'] !== 'published' || strtotime($lockedRide['departure_at']) <= time()) {
                $pdo->rollBack();
                $errors['general'] = 'This ride is no longer available for booking.';
            } elseif ($seats_requested > (int)$lockedRide['available_seats']) {
                $pdo->rollBack();
                $errors['seats_requested'] = 'Only ' . (int)$lockedRide['available_seats'] . ' seat(s) currently available.';
            } else {
                $price_per_seat = (float)$lockedRide['price_per_seat'];
                $total_price = $price_per_seat * $seats_requested;

                $insStmt = $pdo->prepare("
                    INSERT INTO bookings (ride_id, passenger_id, seats_requested, price_per_seat_snapshot, total_price, status, created_at)
                    VALUES (:rid, :pid, :seats, :pps, :total, 'pending', NOW())
                ");
                $insStmt->execute([
                    ':rid'   => $ride_id,
                    ':pid'   => $passenger_id,
                    ':seats' => $seats_requested,
                    ':pps'   => $price_per_seat,
                    ':total' => $total_price,
                ]);

                $pdo->commit();

                flash_set('success', 'Your seat request has been sent to ' . $ride['driver_name'] . '. Once confirmed, you can settle payment at boarding.');
                redirect('/my-bookings.php');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Booking] Error: ' . $e->getMessage());
            $errors['general'] = 'A temporary database error occurred. Please try again.';
        }
    }
}

$page_title = 'Request Seats — ' . e($ride['origin']) . ' to ' . e($ride['destination']);
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
  
  <!-- Back link -->
  <div class="mb-6">
    <a href="/ride-details.php?id=<?= $ride_id ?>" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] transition-colors">
      &larr; Back to Trip Details
    </a>
  </div>

  <div class="mb-8">
    <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora']">Seat Reservation</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Request Commute Seats</h1>
    <p class="text-sm text-[#4A5A54] mt-1">Review trip terms and submit your booking request to the host driver.</p>
  </div>

  <?php if (isset($errors['general'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-sm">
      <?= e($errors['general']) ?>
    </div>
  <?php endif; ?>

  <!-- Ride Summary Header Card -->
  <div class="bg-[#FAF6EE] rounded-2xl p-6 border border-[#E5DFD1] mb-6 space-y-3">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora']">Corridor Summary</span>
      <span class="text-xs font-semibold text-[#4A5A54]"><?= date('D, M j, Y · g:i A', strtotime($ride['departure_at'])) ?></span>
    </div>

    <div class="flex items-center gap-3 text-lg font-bold font-['Sora'] text-[#0B2E25]">
      <span><?= e($ride['origin']) ?></span>
      <span class="text-[#FF6B4A]">&rarr;</span>
      <span><?= e($ride['destination']) ?></span>
    </div>

    <div class="pt-3 border-t border-[#E5DFD1] flex flex-wrap items-center justify-between text-xs text-[#4A5A54] gap-2">
      <div>Driver: <strong class="text-[#0B2E25]"><?= e($ride['driver_name']) ?></strong></div>
      <div>Rate: <strong class="text-[#0B2E25] font-['Sora']"><?= format_currency($ride['price_per_seat']) ?></strong> / seat</div>
      <div>Available: <strong class="text-[#15803D] font-bold"><?= (int)$ride['available_seats'] ?></strong></div>
    </div>
  </div>

  <!-- Booking Form -->
  <form action="/book-ride.php" method="POST" class="card p-6 sm:p-8 space-y-6">
    <?= csrf_field() ?>
    <input type="hidden" name="ride_id" value="<?= $ride_id ?>">

    <!-- Seats Selector -->
    <div>
      <label for="seats_requested" class="form-label">
        Number of Seats to Reserve *
      </label>
      <select id="seats_requested" name="seats_requested" onchange="calculateTotal(this.value)"
              class="form-input sm:w-1/2 font-bold font-['Sora']">
        <?php for ($i = 1; $i <= (int)$ride['available_seats']; $i++): ?>
          <option value="<?= $i ?>" <?= $seats_requested === $i ? 'selected' : '' ?>>
            <?= $i ?> <?= $i === 1 ? 'Seat' : 'Seats' ?>
          </option>
        <?php endfor; ?>
      </select>
      <?php if (isset($errors['seats_requested'])): ?>
        <p class="form-error"><?= e($errors['seats_requested']) ?></p>
      <?php endif; ?>
    </div>

    <!-- Note to Driver -->
    <div>
      <label for="message" class="form-label">
        Pickup Landmark Note (Optional)
      </label>
      <textarea id="message" name="message" rows="3" placeholder="e.g. Near Vijay Nagar Square, carrying one backpack"
                class="form-input"><?= e($message) ?></textarea>
    </div>

    <!-- Live Calculation Breakdown Card -->
    <div class="p-5 rounded-2xl bg-[#FAF6EE] border border-[#E5DFD1] space-y-2 text-sm">
      <div class="flex justify-between text-[#4A5A54]">
        <span>Contribution per seat:</span>
        <span class="font-bold text-[#0B2E25] font-['Sora']"><?= format_currency($ride['price_per_seat']) ?></span>
      </div>
      <div class="flex justify-between text-[#4A5A54]">
        <span>Seats selected:</span>
        <span id="seatCountDisplay" class="font-bold text-[#0B2E25] font-['Sora']"><?= $seats_requested ?></span>
      </div>
      <div class="pt-2 border-t border-[#E5DFD1] flex justify-between text-base font-extrabold text-[#0B2E25] font-['Sora']">
        <span>Estimated Fuel Contribution:</span>
        <span id="totalPriceDisplay" class="text-[#FF6B4A]">
          <?= format_currency((float)$ride['price_per_seat'] * $seats_requested) ?>
        </span>
      </div>
      <div class="pt-2 text-xs text-[#7A8D86] flex items-center gap-1.5">
        <span>💡</span>
        <span>No advance payment. Pay directly via Google Pay / PhonePe / Cash when you board.</span>
      </div>
    </div>

    <!-- Actions -->
    <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E5DFD1]">
      <a href="/ride-details.php?id=<?= $ride_id ?>" class="btn-secondary py-2.5 px-5 text-xs font-semibold">
        Cancel
      </a>
      <button type="submit" class="btn-primary py-3 px-6 text-xs uppercase tracking-wider">
        Confirm &amp; Request Booking
      </button>
    </div>
  </form>
</div>

<script>
const ratePerSeat = <?= (float)$ride['price_per_seat'] ?>;
function calculateTotal(seats) {
  document.getElementById('seatCountDisplay').innerText = seats;
  const total = (seats * ratePerSeat).toFixed(2);
  document.getElementById('totalPriceDisplay').innerText = '₹ ' + total;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
