<?php
/**
 * ride-details.php — Full details of a ride listing
 * Allows authenticated passengers to proceed to booking, or driver to see ride details.
 * Styled with Pine & Cream design system, vehicle plate visual, and cash/UPI badges.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$ride_id = (int)($_GET['id'] ?? 0);

if ($ride_id <= 0) {
    flash_set('error', 'Invalid ride request.');
    redirect('/find-rides.php');
}

// Fetch ride with driver and vehicle information
$stmt = $pdo->prepare("
    SELECT r.*,
           u.id AS driver_id,
           u.name AS driver_name,
           u.email AS driver_email,
           u.phone AS driver_phone,
           u.created_at AS driver_joined_at,
           v.make_model AS vehicle_name,
           v.registration_number,
           v.color AS vehicle_color,
           v.seat_capacity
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

$current_uid = current_user_id();
$user_role   = current_role();
$is_own_ride = ($current_uid !== null && $current_uid === (int)$ride['driver_id']);

// Check if logged-in user already has an active booking on this ride
$existing_booking = null;
if ($current_uid && !$is_own_ride) {
    $b_check = $pdo->prepare("
        SELECT id, seats_requested, total_price, status, created_at
        FROM bookings
        WHERE ride_id = :rid AND passenger_id = :pid AND status NOT IN ('cancelled', 'rejected')
        ORDER BY id DESC LIMIT 1
    ");
    $b_check->execute([':rid' => $ride_id, ':pid' => $current_uid]);
    $existing_booking = $b_check->fetch();
}

$page_title = e($ride['origin']) . ' to ' . e($ride['destination']) . ' — Ride Details';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <!-- Back Link -->
  <div class="mb-6">
    <a href="/find-rides.php" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] transition-colors">
      &larr; Back to all rides
    </a>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
    
    <!-- Main Ride Overview (2 cols) -->
    <div class="lg:col-span-2 space-y-6">
      
      <!-- Route Timeline Card -->
      <div class="card p-6 sm:p-8">
        <div class="flex items-center justify-between gap-4 mb-8 pb-4 border-b border-[#E5DFD1]">
          <div class="flex items-center gap-2.5">
            <span class="badge badge-published">
              ● Published Trip
            </span>
            <?php if (strtotime($ride['departure_at']) <= time() && $ride['status'] === 'published'): ?>
              <span class="badge badge-completed">Departed</span>
            <?php endif; ?>
          </div>
          <span class="text-xs font-mono text-[#7A8D86]">TRIP #<?= (int)$ride['id'] ?></span>
        </div>

        <!-- Vertical Route Milestones -->
        <div class="relative pl-8 space-y-8 before:absolute before:left-3 before:top-3 before:bottom-3 before:w-0.5 before:bg-[#E5DFD1]">
          
          <!-- Origin -->
          <div class="relative">
            <span class="absolute -left-8 top-1 w-6 h-6 rounded-full bg-[#0F3D2E] text-white flex items-center justify-center ring-4 ring-[#E8F5E9] shadow">
              <span class="w-2 h-2 rounded-full bg-white"></span>
            </span>
            <span class="text-[11px] font-bold uppercase tracking-wider text-[#0F3D2E] block font-['Sora']">Pickup Point</span>
            <h2 class="text-2xl font-extrabold text-[#0B2E25] font-['Sora'] mt-0.5"><?= e($ride['origin']) ?></h2>
            <p class="text-xs font-semibold text-[#4A5A54] mt-1 flex items-center gap-1.5">
              <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
              <?= date('l, F j, Y · g:i A', strtotime($ride['departure_at'])) ?>
            </p>
          </div>

          <!-- Destination -->
          <div class="relative">
            <span class="absolute -left-8 top-1 w-6 h-6 rounded-full bg-[#FF6B4A] text-white flex items-center justify-center ring-4 ring-[#FEE2E2] shadow">
              <span class="w-2 h-2 rounded-full bg-white"></span>
            </span>
            <span class="text-[11px] font-bold uppercase tracking-wider text-[#FF6B4A] block font-['Sora']">Drop-off Destination</span>
            <h2 class="text-2xl font-extrabold text-[#0B2E25] font-['Sora'] mt-0.5"><?= e($ride['destination']) ?></h2>
            <p class="text-xs text-[#7A8D86] mt-1">Intercity Highway Corridor</p>
          </div>
        </div>

        <?php if (!empty($ride['notes'])): ?>
          <div class="mt-8 pt-6 border-t border-[#E5DFD1]">
            <h3 class="text-xs font-bold uppercase text-[#4A5A54] tracking-wider mb-2 font-['Sora']">Driver Trip Notes</h3>
            <p class="text-sm text-[#1A2421] bg-[#FAF6EE] p-4 rounded-xl border border-[#E5DFD1] leading-relaxed">
              <?= nl2br(e($ride['notes'])) ?>
            </p>
          </div>
        <?php endif; ?>
      </div>

      <!-- Driver & Vehicle Profile Card -->
      <div class="card p-6 sm:p-8 space-y-6">
        <div>
          <h3 class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora'] mb-4">Driver Profile</h3>
          <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-[#0F3D2E] text-[#FAF6EE] font-bold text-xl flex items-center justify-center font-['Sora'] shadow-sm">
              <?= mb_substr($ride['driver_name'], 0, 1) ?>
            </div>
            <div>
              <h4 class="font-bold text-lg text-[#0B2E25] font-['Sora']"><?= e($ride['driver_name']) ?></h4>
              <p class="text-xs text-[#4A5A54] mt-0.5">
                Verified community driver • Joined <?= date('M Y', strtotime($ride['driver_joined_at'])) ?>
              </p>
              <?php if ($is_own_ride || ($existing_booking && $existing_booking['status'] === 'confirmed')): ?>
                <div class="mt-2 text-xs text-[#0F3D2E] font-semibold flex items-center gap-2">
                  <span>📞 <?= e($ride['driver_phone'] ?: 'No phone provided') ?></span>
                  <span>•</span>
                  <span>✉️ <?= e($ride['driver_email']) ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <?php if ($ride['vehicle_name']): ?>
          <div class="pt-6 border-t border-[#E5DFD1]">
            <h3 class="text-xs font-bold uppercase tracking-wider text-[#0F3D2E] font-['Sora'] mb-3">Vehicle Specifications</h3>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm">
              <div class="bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1]">
                <span class="text-[10px] uppercase font-bold text-[#7A8D86] block">Model</span>
                <span class="font-bold text-[#0B2E25] text-xs"><?= e($ride['vehicle_name']) ?></span>
              </div>
              <?php if ($ride['vehicle_color']): ?>
                <div class="bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1]">
                  <span class="text-[10px] uppercase font-bold text-[#7A8D86] block">Color</span>
                  <span class="font-bold text-[#0B2E25] text-xs"><?= e($ride['vehicle_color']) ?></span>
                </div>
              <?php endif; ?>
              <?php if ($ride['registration_number'] && ($is_own_ride || ($existing_booking && $existing_booking['status'] === 'confirmed'))): ?>
                <div class="bg-[#FAF6EE] p-3 rounded-xl border border-[#E5DFD1]">
                  <span class="text-[10px] uppercase font-bold text-[#7A8D86] block">Number Plate</span>
                  <span class="license-plate mt-0.5">
                    <span class="license-plate-ind">IND</span>
                    <span><?= e($ride['registration_number']) ?></span>
                  </span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

    </div>

    <!-- Booking Sidebar (1 col) -->
    <div class="space-y-6 sticky top-24">
      <div class="card p-6 shadow-md border-[#E5DFD1]">
        
        <!-- Pricing & Seat Count -->
        <div class="border-b border-[#E5DFD1] pb-5 mb-5">
          <span class="text-[11px] font-bold text-[#7A8D86] uppercase tracking-wider block font-['Sora']">Fuel Contribution</span>
          <div class="flex items-baseline gap-1.5 mt-1">
            <span class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] tabular-nums"><?= format_currency($ride['price_per_seat']) ?></span>
            <span class="text-xs text-[#7A8D86] font-medium">/ per seat</span>
          </div>
          
          <div class="mt-3 flex items-center justify-between text-xs bg-[#FAF6EE] p-2.5 rounded-xl border border-[#E5DFD1]">
            <span class="font-semibold text-[#0B2E25] flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full <?= (int)$ride['available_seats'] > 0 ? 'bg-[#15803D]' : 'bg-[#B91C1C]' ?>"></span>
              <?= (int)$ride['available_seats'] ?> <?= (int)$ride['available_seats'] === 1 ? 'seat' : 'seats' ?> open
            </span>
            <span class="text-[#7A8D86] font-medium">Capacity: <?= (int)$ride['total_seats'] ?></span>
          </div>

          <div class="mt-3">
            <span class="badge-payment-cash w-full justify-center text-xs">
              💵 Direct Cash / UPI at Boarding
            </span>
          </div>
        </div>

        <!-- Conditional Booking Action Buttons -->
        <?php if ($is_own_ride): ?>
          <div class="p-4 rounded-xl bg-[#FFF6DB] border border-[#FFE699] text-[#9A6700] text-xs leading-relaxed">
            <p class="font-bold">You are the host driver of this ride.</p>
            <p class="mt-1">Review incoming booking requests and coordinate passenger seating from your dashboard.</p>
            <a href="/ride-requests.php" class="mt-3 inline-block font-bold text-[#0F3D2E] underline">View Incoming Requests &rarr;</a>
          </div>

        <?php elseif ($existing_booking): ?>
          <div class="p-4 rounded-xl bg-[#E8F5E9] border border-[#C8E6C9] text-[#1B5E20] text-xs leading-relaxed">
            <p class="font-bold">You have booked on this ride.</p>
            <p class="mt-1">
              Status: <span class="uppercase font-bold"><?= e($existing_booking['status']) ?></span> 
              (<?= (int)$existing_booking['seats_requested'] ?> seat(s) reserved)
            </p>
            <a href="/my-bookings.php" class="mt-3 inline-block font-bold text-[#0F3D2E] underline">Manage in My Bookings &rarr;</a>
          </div>

        <?php elseif ($ride['status'] !== 'published'): ?>
          <div class="p-4 rounded-xl bg-[#F2EDE0] border border-[#E5DFD1] text-[#4A5A54] text-xs">
            This trip is currently <strong class="capitalize"><?= e($ride['status']) ?></strong> and cannot accept new bookings.
          </div>

        <?php elseif (strtotime($ride['departure_at']) <= time()): ?>
          <div class="p-4 rounded-xl bg-[#F2EDE0] border border-[#E5DFD1] text-[#4A5A54] text-xs">
            This trip has already departed.
          </div>

        <?php elseif ((int)$ride['available_seats'] <= 0): ?>
          <div class="p-4 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-xs font-bold text-center">
            All seats on this ride are fully reserved.
          </div>

        <?php elseif (!is_logged_in()): ?>
          <div class="space-y-3">
            <a href="/login.php?next=<?= urlencode('/ride-details.php?id=' . $ride['id']) ?>" 
               class="w-full btn-primary py-3 px-4 text-xs uppercase tracking-wider justify-center">
              Sign In to Request Seats
            </a>
            <p class="text-xs text-[#7A8D86] text-center">
              New here? <a href="/register.php" class="text-[#0F3D2E] font-bold underline">Create account</a>
            </p>
          </div>

        <?php elseif ($user_role === 'driver'): ?>
          <div class="p-4 rounded-xl bg-[#FAF6EE] border border-[#E5DFD1] text-[#4A5A54] text-xs">
            Driver profiles cannot book seats. Please sign in with a passenger profile to request a seat.
          </div>

        <?php else: ?>
          <!-- Passenger can book seats -->
          <div class="space-y-3">
            <a href="/book-ride.php?ride_id=<?= $ride['id'] ?>" class="w-full btn-primary py-3.5 px-4 text-xs uppercase tracking-wider justify-center">
              Request Seat(s) &rarr;
            </a>
            <p class="text-[11px] text-[#7A8D86] text-center">
              Driver will confirm. Atomic row-locking prevents double-booking.
            </p>
          </div>
        <?php endif; ?>

      </div>
    </div>

  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
