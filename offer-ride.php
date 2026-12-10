<?php
/**
 * offer-ride.php — Create and publish a ride listing (Driver only)
 * Styled with Pine & Cream design tokens, quick corridor price prompts, and vehicle plate badge support.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login('driver');

$pdo = db();
$driver_id = current_user_id();

$errors = [];
$origin          = '';
$destination     = '';
$departure_at    = '';
$total_seats     = 3;
$price_per_seat  = '';
$vehicle_id      = '';
$notes           = '';

// Check if driver has registered vehicles
$vehicles_stmt = $pdo->prepare("SELECT id, make_model, registration_number, seat_capacity FROM vehicles WHERE driver_id = :did ORDER BY id DESC");
$vehicles_stmt->execute([':did' => $driver_id]);
$driver_vehicles = $vehicles_stmt->fetchAll();

// Optional new vehicle inputs
$new_vehicle_make  = '';
$new_vehicle_reg   = '';
$new_vehicle_color = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $origin         = trim($_POST['origin'] ?? '');
    $destination    = trim($_POST['destination'] ?? '');
    $departure_at   = trim($_POST['departure_at'] ?? '');
    $total_seats    = (int)($_POST['total_seats'] ?? 0);
    $price_per_seat = trim($_POST['price_per_seat'] ?? '');
    $vehicle_id     = trim($_POST['vehicle_id'] ?? '');
    $notes          = trim($_POST['notes'] ?? '');

    $new_vehicle_make  = trim($_POST['new_vehicle_make'] ?? '');
    $new_vehicle_reg   = trim($_POST['new_vehicle_reg'] ?? '');
    $new_vehicle_color = trim($_POST['new_vehicle_color'] ?? '');

    // Validation
    if (empty($origin)) {
        $errors['origin'] = 'Please enter origin / pickup location.';
    } elseif (mb_strlen($origin) > 255) {
        $errors['origin'] = 'Origin must not exceed 255 characters.';
    }

    if (empty($destination)) {
        $errors['destination'] = 'Please enter destination.';
    } elseif (mb_strlen($destination) > 255) {
        $errors['destination'] = 'Destination must not exceed 255 characters.';
    } elseif (strcasecmp($origin, $destination) === 0) {
        $errors['destination'] = 'Origin and destination cannot be identical.';
    }

    if (empty($departure_at)) {
        $errors['departure_at'] = 'Please specify departure date and time.';
    } else {
        $dep_timestamp = strtotime($departure_at);
        if (!$dep_timestamp || $dep_timestamp <= time()) {
            $errors['departure_at'] = 'Departure date and time must be set in the future.';
        }
    }

    if ($total_seats < 1 || $total_seats > 20) {
        $errors['total_seats'] = 'Available seats must be between 1 and 20.';
    }

    if ($price_per_seat === '' || !is_numeric($price_per_seat) || (float)$price_per_seat < 0) {
        $errors['price_per_seat'] = 'Please enter a valid price per seat (0 or greater).';
    } elseif ((float)$price_per_seat > 100000) {
        $errors['price_per_seat'] = 'Price per seat exceeds allowed maximum.';
    }

    // Handle new vehicle creation inline
    $final_vehicle_id = null;
    if ($vehicle_id === 'new') {
        if (empty($new_vehicle_make)) {
            $errors['new_vehicle_make'] = 'Please specify vehicle make & model.';
        } else {
            $v_stmt = $pdo->prepare("
                INSERT INTO vehicles (driver_id, make_model, registration_number, color, seat_capacity, created_at)
                VALUES (:did, :mm, :rn, :col, :cap, NOW())
            ");
            $v_stmt->execute([
                ':did' => $driver_id,
                ':mm'  => $new_vehicle_make,
                ':rn'  => !empty($new_vehicle_reg) ? $new_vehicle_reg : null,
                ':col' => !empty($new_vehicle_color) ? $new_vehicle_color : null,
                ':cap' => $total_seats + 1
            ]);
            $final_vehicle_id = (int)$pdo->lastInsertId();
        }
    } elseif (!empty($vehicle_id) && is_numeric($vehicle_id)) {
        // Confirm ownership
        $v_chk = $pdo->prepare("SELECT id FROM vehicles WHERE id = :vid AND driver_id = :did");
        $v_chk->execute([':vid' => (int)$vehicle_id, ':did' => $driver_id]);
        if ($v_chk->fetch()) {
            $final_vehicle_id = (int)$vehicle_id;
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO rides (driver_id, vehicle_id, origin, destination, departure_at, total_seats, available_seats, price_per_seat, notes, status, created_at)
                VALUES (:did, :vid, :org, :dest, :dep, :tot, :avail, :pps, :not, 'published', NOW())
            ");
            $stmt->execute([
                ':did'   => $driver_id,
                ':vid'   => $final_vehicle_id,
                ':org'   => $origin,
                ':dest'  => $destination,
                ':dep'   => date('Y-m-d H:i:s', strtotime($departure_at)),
                ':tot'   => $total_seats,
                ':avail' => $total_seats,
                ':pps'   => (float)$price_per_seat,
                ':not'   => !empty($notes) ? $notes : null
            ]);

            $ride_id = (int)$pdo->lastInsertId();
            $pdo->commit();

            flash_set('success', 'Your ride from ' . $origin . ' to ' . $destination . ' has been published successfully!');
            redirect('/my-rides.php');
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors['general'] = 'Failed to create ride listing. Please try again.';
        }
    }
}

$page_title = 'Offer a Ride — Publish Trip';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <!-- Breadcrumbs & Header -->
  <div class="mb-8">
    <a href="/my-rides.php" class="text-xs uppercase font-bold tracking-wider text-[#0F3D2E] hover:text-[#FF6B4A] inline-flex items-center gap-1.5 font-['Sora'] transition-colors mb-2">
      &larr; Back to My Rides
    </a>
    <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] block font-['Sora']">Driver Portal</span>
    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-0.5">Offer an Intercity Ride</h1>
    <p class="text-sm text-[#4A5A54] mt-1">Share empty seats in your car, offset highway fuel expenses, and travel with verified commuters.</p>
  </div>

  <?php if (isset($errors['general'])): ?>
    <div class="mb-6 p-4 rounded-xl bg-[#FEE2E2] border border-[#FECACA] text-[#991B1B] text-sm">
      <?= e($errors['general']) ?>
    </div>
  <?php endif; ?>

  <form action="/offer-ride.php" method="POST" novalidate class="card p-6 sm:p-8 space-y-6">
    <?= csrf_field() ?>

    <!-- Route Details -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
      <div>
        <label for="origin" class="form-label">Pickup Origin *</label>
        <input type="text" id="origin" name="origin" value="<?= e($origin) ?>" placeholder="e.g. Indore (Vijay Nagar)"
               class="form-input" required>
        <?php if (isset($errors['origin'])): ?>
          <p class="form-error"><?= e($errors['origin']) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="destination" class="form-label">Drop-off Destination *</label>
        <input type="text" id="destination" name="destination" value="<?= e($destination) ?>" placeholder="e.g. Bhopal (ISBT)"
               class="form-input" required>
        <?php if (isset($errors['destination'])): ?>
          <p class="form-error"><?= e($errors['destination']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Quick Route Price Suggestion Chips -->
    <div class="p-3.5 rounded-xl bg-[#FAF6EE] border border-[#E5DFD1]">
      <p class="text-[11px] font-bold uppercase tracking-wider text-[#7A8D86] font-['Sora'] mb-1.5">Common Corridor Suggestions:</p>
      <div class="flex flex-wrap gap-2 text-xs">
        <button type="button" onclick="setRoute('Indore', 'Bhopal', 250)" class="px-2.5 py-1 rounded-lg bg-white border border-[#E5DFD1] hover:border-[#0F3D2E] font-semibold text-[#0B2E25]">
          Indore ➔ Bhopal (₹250)
        </button>
        <button type="button" onclick="setRoute('Mumbai', 'Pune', 350)" class="px-2.5 py-1 rounded-lg bg-white border border-[#E5DFD1] hover:border-[#0F3D2E] font-semibold text-[#0B2E25]">
          Mumbai ➔ Pune (₹350)
        </button>
        <button type="button" onclick="setRoute('Ahmedabad', 'Vadodara', 200)" class="px-2.5 py-1 rounded-lg bg-white border border-[#E5DFD1] hover:border-[#0F3D2E] font-semibold text-[#0B2E25]">
          Ahmedabad ➔ Vadodara (₹200)
        </button>
      </div>
    </div>

    <!-- Departure Date & Time -->
    <div>
      <label for="departure_at" class="form-label">Departure Date &amp; Time *</label>
      <input type="datetime-local" id="departure_at" name="departure_at" value="<?= e($departure_at) ?>"
             min="<?= date('Y-m-d\TH:i') ?>"
             class="form-input sm:w-1/2" required>
      <p class="text-xs text-[#7A8D86] mt-1">Must be set to a future departure date &amp; time in India Standard Time.</p>
      <?php if (isset($errors['departure_at'])): ?>
        <p class="form-error"><?= e($errors['departure_at']) ?></p>
      <?php endif; ?>
    </div>

    <!-- Capacity & Pricing -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 pt-4 border-t border-[#E5DFD1]">
      <div>
        <label for="total_seats" class="form-label">Available Passenger Seats *</label>
        <input type="number" id="total_seats" name="total_seats" min="1" max="20" value="<?= e((string)$total_seats) ?>"
               class="form-input font-bold font-['Sora']" required>
        <p class="text-xs text-[#7A8D86] mt-1">Number of seats you are offering (excluding driver).</p>
        <?php if (isset($errors['total_seats'])): ?>
          <p class="form-error"><?= e($errors['total_seats']) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="price_per_seat" class="form-label">Fuel Contribution per Seat (₹) *</label>
        <div class="relative">
          <span class="absolute left-3.5 top-2.5 text-[#0F3D2E] text-sm font-bold font-['Sora']">₹</span>
          <input type="number" step="0.50" min="0" id="price_per_seat" name="price_per_seat" value="<?= e($price_per_seat) ?>" placeholder="250.00"
                 class="form-input pl-8 font-bold font-['Sora'] tabular-nums" required>
        </div>
        <p class="text-xs text-[#7A8D86] mt-1">No platform markup. Settle with passengers directly.</p>
        <?php if (isset($errors['price_per_seat'])): ?>
          <p class="form-error"><?= e($errors['price_per_seat']) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Vehicle Selection -->
    <div class="pt-4 border-t border-[#E5DFD1]">
      <label for="vehicle_id" class="form-label">Assigned Vehicle</label>
      <select id="vehicle_id" name="vehicle_id" class="form-input sm:w-2/3 bg-white" onchange="toggleVehicleFields(this.value)">
        <option value="">-- Select a registered vehicle (Optional) --</option>
        <?php foreach ($driver_vehicles as $v): ?>
          <option value="<?= $v['id'] ?>" <?= $vehicle_id == $v['id'] ? 'selected' : '' ?>>
            <?= e($v['make_model']) ?> <?= $v['registration_number'] ? '(' . e($v['registration_number']) . ')' : '' ?>
          </option>
        <?php endforeach; ?>
        <option value="new" <?= $vehicle_id === 'new' ? 'selected' : '' ?>>+ Add a new vehicle now</option>
      </select>

      <!-- New Vehicle Inline Fields -->
      <div id="newVehicleSection" class="<?= $vehicle_id === 'new' ? '' : 'hidden' ?> mt-4 p-4 rounded-2xl bg-[#FAF6EE] border border-[#E5DFD1] space-y-3">
        <h4 class="text-xs font-bold text-[#0F3D2E] uppercase tracking-wider font-['Sora']">New Vehicle Specs</h4>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label class="form-label">Make / Model *</label>
            <input type="text" name="new_vehicle_make" value="<?= e($new_vehicle_make) ?>" placeholder="e.g. Honda City"
                   class="form-input text-xs">
            <?php if (isset($errors['new_vehicle_make'])): ?>
              <p class="form-error"><?= e($errors['new_vehicle_make']) ?></p>
            <?php endif; ?>
          </div>
          <div>
            <label class="form-label">Number Plate (Optional)</label>
            <input type="text" name="new_vehicle_reg" value="<?= e($new_vehicle_reg) ?>" placeholder="MH 12 AB 1234"
                   class="form-input text-xs">
          </div>
          <div>
            <label class="form-label">Color (Optional)</label>
            <input type="text" name="new_vehicle_color" value="<?= e($new_vehicle_color) ?>" placeholder="White / Silver"
                   class="form-input text-xs">
          </div>
        </div>
      </div>
    </div>

    <!-- Additional Notes -->
    <div class="pt-4 border-t border-[#E5DFD1]">
      <label for="notes" class="form-label">Trip Notes &amp; Pickup Landmark (Optional)</label>
      <textarea id="notes" name="notes" rows="3" placeholder="AC availability, luggage size allowance, or exact boarding spot..."
                class="form-input"><?= e($notes) ?></textarea>
    </div>

    <!-- Submit Button Strip -->
    <div class="pt-4 flex items-center justify-end gap-3 border-t border-[#E5DFD1]">
      <a href="/my-rides.php" class="btn-secondary py-2.5 px-5 text-xs font-semibold">
        Cancel
      </a>
      <button type="submit" class="btn-primary py-3 px-7 text-xs uppercase tracking-wider">
        Publish Trip Listing
      </button>
    </div>
  </form>
</div>

<script>
function toggleVehicleFields(val) {
  const section = document.getElementById('newVehicleSection');
  if (val === 'new') {
    section.classList.remove('hidden');
  } else {
    section.classList.add('hidden');
  }
}

function setRoute(org, dest, price) {
  document.getElementById('origin').value = org;
  document.getElementById('destination').value = dest;
  document.getElementById('price_per_seat').value = price;
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
