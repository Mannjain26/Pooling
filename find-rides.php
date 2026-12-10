<?php
/**
 * find-rides.php — Search & browse published rides
 * Filterable by origin, destination, date, and minimum available seats.
 * Enhanced with Pine & Cream aesthetics, route timeline milestones, and Indian license plate styling.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();

// Filter parameters from query string
$origin      = trim($_GET['origin'] ?? '');
$destination = trim($_GET['destination'] ?? '');
$travel_date = trim($_GET['date'] ?? '');
$seats_req   = max(1, (int)($_GET['seats'] ?? 1));
$sort        = $_GET['sort'] ?? 'time_asc';

// Build search query with prepared statements
$conditions = [
    "r.status = 'published'",
    "r.available_seats >= :seats_req",
    "r.departure_at > NOW()"
];
$params = [
    ':seats_req' => $seats_req
];

if (!empty($origin)) {
    $conditions[] = "r.origin LIKE :origin";
    $params[':origin'] = '%' . $origin . '%';
}

if (!empty($destination)) {
    $conditions[] = "r.destination LIKE :dest";
    $params[':dest'] = '%' . $destination . '%';
}

if (!empty($travel_date)) {
    $conditions[] = "DATE(r.departure_at) = :tdate";
    $params[':tdate'] = $travel_date;
}

$where_clause = implode(' AND ', $conditions);

// Sorting
$order_by = match ($sort) {
    'price_asc'  => 'r.price_per_seat ASC, r.departure_at ASC',
    'price_desc' => 'r.price_per_seat DESC, r.departure_at ASC',
    'seats_desc' => 'r.available_seats DESC',
    default      => 'r.departure_at ASC'
};

$sql = "
    SELECT r.*,
           u.name AS driver_name,
           u.email AS driver_email,
           v.make_model AS vehicle_name,
           v.color AS vehicle_color,
           v.registration_number AS vehicle_plate
    FROM rides r
    JOIN users u ON r.driver_id = u.id
    LEFT JOIN vehicles v ON r.vehicle_id = v.id
    WHERE $where_clause
    ORDER BY $order_by
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rides = $stmt->fetchAll();

$page_title = 'Find Rides — Discover Shared Trips';
$page_description = 'Search available carpool rides by route and date. Travel sustainably and save on commute costs.';
require_once __DIR__ . '/includes/header.php';
?>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">

  <!-- Header Banner -->
  <div class="mb-8">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-[#FF6B4A] font-['Sora']">Live Ride Catalog</span>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0B2E25] font-['Sora'] mt-1">Available Intercity Trips</h1>
        <p class="text-sm text-[#4A5A54] mt-1">Connect with verified drivers. Settle fuel contributions directly at boarding via cash or UPI.</p>
      </div>

      <!-- Quick Corridor Short-Pills -->
      <div class="flex items-center gap-2">
        <a href="/find-rides.php?origin=Indore&destination=Bhopal" class="px-3 py-1.5 rounded-lg bg-[#FFFFFF] border border-[#E5DFD1] hover:border-[#0F3D2E] text-xs font-semibold text-[#0F3D2E] transition-all">
          Indore ➔ Bhopal
        </a>
        <a href="/find-rides.php?origin=Mumbai&destination=Pune" class="px-3 py-1.5 rounded-lg bg-[#FFFFFF] border border-[#E5DFD1] hover:border-[#0F3D2E] text-xs font-semibold text-[#0F3D2E] transition-all">
          Mumbai ➔ Pune
        </a>
      </div>
    </div>
  </div>

  <!-- Search Filter Panel -->
  <div class="bg-white rounded-2xl p-6 border border-[#E5DFD1] shadow-sm mb-8">
    <form action="/find-rides.php" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <div>
        <label for="origin" class="form-label">Leaving From</label>
        <div class="relative">
          <input type="text" id="origin" name="origin" value="<?= e($origin) ?>" placeholder="e.g. Indore, Mumbai"
                 class="form-input">
        </div>
      </div>

      <div>
        <label for="destination" class="form-label">Heading To</label>
        <input type="text" id="destination" name="destination" value="<?= e($destination) ?>" placeholder="e.g. Bhopal, Pune"
               class="form-input">
      </div>

      <div>
        <label for="date" class="form-label">Travel Date</label>
        <input type="date" id="date" name="date" value="<?= e($travel_date) ?>" min="<?= date('Y-m-d') ?>"
               class="form-input">
      </div>

      <div>
        <label for="seats" class="form-label">Seats Needed</label>
        <select id="seats" name="seats" class="form-input bg-white">
          <?php for ($i = 1; $i <= 6; $i++): ?>
            <option value="<?= $i ?>" <?= $seats_req === $i ? 'selected' : '' ?>><?= $i ?> <?= $i === 1 ? 'Seat' : 'Seats' ?></option>
          <?php endfor; ?>
        </select>
      </div>

      <div class="flex items-end gap-2">
        <button type="submit" class="w-full btn-primary py-2.5 px-4 text-xs uppercase tracking-wider justify-center">
          Filter Rides
        </button>
        <?php if (!empty($origin) || !empty($destination) || !empty($travel_date) || $seats_req > 1): ?>
          <a href="/find-rides.php" class="px-3.5 py-2 rounded-xl border border-[#E5DFD1] text-[#4A5A54] hover:bg-[#FAF6EE] text-sm font-semibold transition" title="Clear Filters">
            ✕
          </a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Results Count & Sorting Controls -->
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <p class="text-sm text-[#4A5A54]">
      Showing <strong class="text-[#0B2E25] font-['Sora']"><?= count($rides) ?></strong> 
      <?= count($rides) === 1 ? 'ride' : 'rides' ?> available
      <?php if (!empty($origin) || !empty($destination)): ?>
        matching <span class="font-semibold text-[#0F3D2E]">"<?= e($origin) ?> ➔ <?= e($destination) ?>"</span>
      <?php endif; ?>
    </p>

    <!-- Sort Dropdown -->
    <div class="flex items-center gap-2">
      <span class="text-xs text-[#7A8D86] font-semibold uppercase tracking-wider font-['Sora']">Sort By:</span>
      <select onchange="window.location.href = updateQueryParam('sort', this.value);" 
              class="px-3 py-1.5 rounded-xl border border-[#E5DFD1] text-xs font-semibold text-[#1A2421] bg-white focus:outline-none focus:border-[#0F3D2E]">
        <option value="time_asc" <?= $sort === 'time_asc' ? 'selected' : '' ?>>Earliest Departure</option>
        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Lowest Price</option>
        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Highest Price</option>
        <option value="seats_desc" <?= $sort === 'seats_desc' ? 'selected' : '' ?>>Most Seats Available</option>
      </select>
    </div>
  </div>

  <!-- Rides Listing Cards -->
  <?php if (empty($rides)): ?>
    <div class="bg-white rounded-3xl border border-[#E5DFD1] p-12 text-center max-w-2xl mx-auto my-6">
      <div class="w-16 h-16 rounded-2xl bg-[#FFF6DB] text-[#FF6B4A] flex items-center justify-center mx-auto mb-4 border border-[#FFE699]">
        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
        </svg>
      </div>
      <h3 class="text-xl font-bold text-[#0B2E25] font-['Sora'] mb-1">No Matching Trips Found</h3>
      <p class="text-sm text-[#4A5A54] leading-relaxed mb-6">
        We could not find any active trips for your chosen route or travel date. Try clearing your filters or check back shortly as commuters post rides throughout the day!
      </p>
      <div class="flex items-center justify-center gap-3">
        <a href="/find-rides.php" class="btn-secondary py-2.5 px-5 text-xs font-semibold">
          Reset Filters
        </a>
        <?php if (is_driver()): ?>
          <a href="/offer-ride.php" class="btn-primary py-2.5 px-5 text-xs uppercase tracking-wider">
            + Offer This Ride
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($rides as $r): ?>
        <div class="card p-6 border-[#E5DFD1] hover:border-[#0F3D2E] transition-all group">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">

            <!-- Route Visual Timeline & Trip Specs -->
            <div class="flex-1 space-y-4">
              
              <!-- Route Milestones -->
              <div class="flex items-center gap-3 sm:gap-4 flex-wrap">
                <div class="flex items-center gap-2">
                  <span class="w-3.5 h-3.5 rounded-full bg-[#0F3D2E] ring-4 ring-[#E8F5E9] inline-block shrink-0"></span>
                  <span class="text-xl font-bold font-['Sora'] text-[#0B2E25]"><?= e($r['origin']) ?></span>
                </div>
                
                <!-- Timeline Connector -->
                <div class="flex items-center gap-1 text-[#7A8D86] px-1">
                  <span class="h-0.5 w-6 sm:w-12 bg-[#E5DFD1]"></span>
                  <svg class="w-4 h-4 text-[#FF6B4A]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </div>

                <div class="flex items-center gap-2">
                  <span class="w-3.5 h-3.5 rounded-full bg-[#FF6B4A] ring-4 ring-[#FEE2E2] inline-block shrink-0"></span>
                  <span class="text-xl font-bold font-['Sora'] text-[#0B2E25]"><?= e($r['destination']) ?></span>
                </div>

                <span class="badge-payment-cash ml-auto lg:ml-2">
                  💵 Direct Cash / UPI
                </span>
              </div>

              <!-- Metadata Strip -->
              <div class="flex flex-wrap items-center gap-y-2 gap-x-6 text-xs text-[#4A5A54]">
                <!-- Departure Timestamp -->
                <div class="flex items-center gap-1.5 font-semibold text-[#0B2E25] bg-[#FAF6EE] px-2.5 py-1 rounded-lg border border-[#E5DFD1]">
                  <svg class="w-4 h-4 text-[#0F3D2E]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                  </svg>
                  <span><?= date('D, M j, Y · g:i A', strtotime($r['departure_at'])) ?></span>
                </div>

                <!-- Driver Info -->
                <div class="flex items-center gap-1.5">
                  <span class="w-5 h-5 rounded-full bg-[#0F3D2E] text-white flex items-center justify-center font-bold text-[10px]">
                    <?= mb_substr($r['driver_name'], 0, 1) ?>
                  </span>
                  <span>Driver: <strong class="text-[#0B2E25]"><?= e($r['driver_name']) ?></strong></span>
                </div>

                <!-- Vehicle Info & Plate -->
                <?php if ($r['vehicle_name']): ?>
                  <div class="flex items-center gap-2">
                    <span class="text-[#7A8D86]">Vehicle:</span>
                    <strong class="text-[#0B2E25]"><?= e($r['vehicle_name']) ?></strong>
                    <?php if (!empty($r['vehicle_plate'])): ?>
                      <span class="license-plate">
                        <span class="license-plate-ind">IND</span>
                        <span><?= e($r['vehicle_plate']) ?></span>
                      </span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>

              <?php if (!empty($r['notes'])): ?>
                <p class="text-xs text-[#4A5A54] italic bg-[#FAF6EE] px-3.5 py-2 rounded-xl border border-[#E5DFD1] max-w-2xl">
                  "<?= e($r['notes']) ?>"
                </p>
              <?php endif; ?>
            </div>

            <!-- Price Column & Action Button -->
            <div class="flex lg:flex-col items-center lg:items-end justify-between gap-4 pt-4 lg:pt-0 border-t lg:border-t-0 border-[#E5DFD1] shrink-0">
              <div class="text-left lg:text-right">
                <span class="text-[11px] font-semibold text-[#7A8D86] uppercase tracking-wider block">Price per Seat</span>
                <span class="text-3xl font-extrabold text-[#0B2E25] font-['Sora'] tabular-nums">
                  <?= format_currency($r['price_per_seat']) ?>
                </span>
                <span class="text-xs font-bold text-[#1B5E20] block mt-0.5">
                  <?= (int)$r['available_seats'] ?> <?= (int)$r['available_seats'] === 1 ? 'seat' : 'seats' ?> available
                </span>
              </div>

              <div class="flex items-center gap-2">
                <a href="/ride-details.php?id=<?= $r['id'] ?>" class="btn-primary py-2.5 px-6 text-xs uppercase tracking-wider">
                  View &amp; Reserve ➔
                </a>
              </div>
            </div>

          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script>
function updateQueryParam(key, value) {
  const url = new URL(window.location.href);
  url.searchParams.set(key, value);
  return url.toString();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
