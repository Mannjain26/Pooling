<?php
/**
 * profile.php — View and update user profile, password, and vehicles (for drivers)
 * Requires authentication.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$pdo = db();
$user_id = current_user_id();

// Fetch current user details
$stmt = $pdo->prepare("SELECT id, name, email, phone, role, status, created_at FROM users WHERE id = :id");
$stmt->execute([':id' => $user_id]);
$user = $stmt->fetch();

if (!$user) {
    flash_set('error', 'User account not found.');
    redirect('/logout.php');
}

$profile_errors = [];
$pw_errors = [];
$vehicle_errors = [];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();
    $form_action = $_POST['form_action'] ?? '';

    // 1. Update Profile Info
    if ($form_action === 'update_profile') {
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (empty($name)) {
            $profile_errors['name'] = 'Name cannot be empty.';
        } elseif (mb_strlen($name) > 120) {
            $profile_errors['name'] = 'Name cannot exceed 120 characters.';
        }

        if (!empty($phone) && mb_strlen($phone) > 30) {
            $profile_errors['phone'] = 'Phone number cannot exceed 30 characters.';
        }

        if (empty($profile_errors)) {
            $upd = $pdo->prepare("UPDATE users SET name = :name, phone = :phone WHERE id = :id");
            $upd->execute([
                ':name'  => $name,
                ':phone' => $phone ?: null,
                ':id'    => $user_id,
            ]);

            $_SESSION['user_name'] = $name;
            flash_set('success', 'Your profile details have been updated.');
            redirect('/profile.php');
        }
    }

    // 2. Change Password
    elseif ($form_action === 'change_password') {
        $current_pw = $_POST['current_password'] ?? '';
        $new_pw     = $_POST['new_password'] ?? '';
        $confirm_pw = $_POST['confirm_password'] ?? '';

        // Fetch password hash
        $hash_stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = :id");
        $hash_stmt->execute([':id' => $user_id]);
        $curr_hash = $hash_stmt->fetchColumn();

        if (empty($current_pw)) {
            $pw_errors['current_password'] = 'Please enter your current password.';
        } elseif (!password_verify($current_pw, $curr_hash)) {
            $pw_errors['current_password'] = 'Current password is incorrect.';
        }

        if (mb_strlen($new_pw) < 8) {
            $pw_errors['new_password'] = 'New password must be at least 8 characters.';
        } elseif ($new_pw !== $confirm_pw) {
            $pw_errors['confirm_password'] = 'New passwords do not match.';
        }

        if (empty($pw_errors)) {
            $new_hash = password_hash($new_pw, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
            $upd->execute([':hash' => $new_hash, ':id' => $user_id]);

            flash_set('success', 'Your password has been changed successfully.');
            redirect('/profile.php');
        }
    }

    // 3. Add Vehicle (Drivers only)
    elseif ($form_action === 'add_vehicle' && $user['role'] === 'driver') {
        $make_model = trim($_POST['make_model'] ?? '');
        $reg_num    = trim($_POST['registration_number'] ?? '');
        $color      = trim($_POST['color'] ?? '');
        $capacity   = (int)($_POST['seat_capacity'] ?? 4);

        if (empty($make_model)) {
            $vehicle_errors['make_model'] = 'Vehicle make and model is required.';
        }
        if ($capacity < 1 || $capacity > 20) {
            $vehicle_errors['seat_capacity'] = 'Capacity must be between 1 and 20.';
        }

        if (empty($vehicle_errors)) {
            try {
                $v_ins = $pdo->prepare("
                    INSERT INTO vehicles (driver_id, make_model, registration_number, color, seat_capacity, created_at)
                    VALUES (:did, :mm, :rn, :cl, :sc, NOW())
                ");
                $v_ins->execute([
                    ':did' => $user_id,
                    ':mm'  => $make_model,
                    ':rn'  => $reg_num ?: null,
                    ':cl'  => $color ?: null,
                    ':sc'  => $capacity,
                ]);

                flash_set('success', 'Vehicle added to your account.');
                redirect('/profile.php');
            } catch (PDOException $e) {
                $vehicle_errors['general'] = 'Registration number might already be registered in the system.';
            }
        }
    }

    // 4. Delete Vehicle (Drivers only)
    elseif ($form_action === 'delete_vehicle' && $user['role'] === 'driver') {
        $vid = (int)($_POST['vehicle_id'] ?? 0);
        if ($vid > 0) {
            $v_del = $pdo->prepare("DELETE FROM vehicles WHERE id = :vid AND driver_id = :did");
            $v_del->execute([':vid' => $vid, ':did' => $user_id]);
            flash_set('success', 'Vehicle removed from your account.');
            redirect('/profile.php');
        }
    }
}

// Fetch driver's vehicles if role is driver
$vehicles = [];
if ($user['role'] === 'driver') {
    $v_stmt = $pdo->prepare("SELECT * FROM vehicles WHERE driver_id = :did ORDER BY id DESC");
    $v_stmt->execute([':did' => $user_id]);
    $vehicles = $v_stmt->fetchAll();
}

$page_title = 'My Profile';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-container max-w-4xl">
  <div class="mb-8">
    <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Account Profile</h1>
    <p class="text-gray-600 text-sm mt-1">Manage your personal information, security credentials, and vehicles.</p>
  </div>

  <?= render_flash() ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    
    <!-- User Quick Card (1 col) -->
    <div>
      <div class="bg-white rounded-2xl p-6 border border-gray-200 shadow-sm text-center">
        <div class="w-20 h-20 rounded-full bg-blue-100 text-blue-600 font-extrabold text-2xl flex items-center justify-center mx-auto mb-4">
          <?= strtoupper(substr($user['name'], 0, 1)) ?>
        </div>
        <h2 class="font-bold text-lg text-gray-900"><?= e($user['name']) ?></h2>
        <p class="text-sm text-gray-500 mb-3"><?= e($user['email']) ?></p>
        
        <div class="inline-flex items-center gap-1.5 mb-4">
          <?= render_badge($user['role']) ?>
          <?= render_badge($user['status']) ?>
        </div>

        <div class="pt-4 border-t border-gray-100 text-xs text-gray-500 text-left space-y-2">
          <p><strong>Member since:</strong> <?= date('F j, Y', strtotime($user['created_at'])) ?></p>
          <p><strong>User ID:</strong> #<?= (int)$user['id'] ?></p>
        </div>
      </div>
    </div>

    <!-- Forms Section (2 cols) -->
    <div class="lg:col-span-2 space-y-8">
      
      <!-- 1. Edit Profile Information -->
      <div class="bg-white rounded-2xl p-6 sm:p-8 border border-gray-200 shadow-sm">
        <h3 class="text-lg font-bold text-gray-900 mb-4">Personal Details</h3>
        
        <form action="/profile.php" method="POST" class="space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="form_action" value="update_profile">

          <div>
            <label for="name" class="block text-sm font-semibold text-gray-700 mb-1">Full Name *</label>
            <input type="text" id="name" name="name" value="<?= e($user['name']) ?>" required
                   class="w-full px-4 py-2.5 rounded-xl border <?= isset($profile_errors['name']) ? 'border-red-400' : 'border-gray-300' ?> focus:ring-blue-500 focus:outline-none focus:ring-2 text-sm text-gray-900">
            <?php if (isset($profile_errors['name'])): ?>
              <p class="mt-1 text-xs text-red-600"><?= e($profile_errors['name']) ?></p>
            <?php endif; ?>
          </div>

          <div>
            <label for="email_display" class="block text-sm font-semibold text-gray-700 mb-1">Email Address</label>
            <input type="email" id="email_display" value="<?= e($user['email']) ?>" disabled
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-200 bg-gray-50 text-sm text-gray-500 cursor-not-allowed">
            <p class="text-xs text-gray-400 mt-1">Email address is fixed to your account credentials.</p>
          </div>

          <div>
            <label for="phone" class="block text-sm font-semibold text-gray-700 mb-1">Phone Number (Optional)</label>
            <input type="tel" id="phone" name="phone" value="<?= e($user['phone'] ?? '') ?>" placeholder="+91 98765 43210"
                   class="w-full px-4 py-2.5 rounded-xl border border-gray-300 focus:ring-blue-500 focus:outline-none focus:ring-2 text-sm text-gray-900">
            <p class="text-xs text-gray-400 mt-1">Phone is shared only with confirmed co-travelers to coordinate pickup.</p>
            <?php if (isset($profile_errors['phone'])): ?>
              <p class="mt-1 text-xs text-red-600"><?= e($profile_errors['phone']) ?></p>
            <?php endif; ?>
          </div>

          <div class="pt-2 text-right">
            <button type="submit" class="btn-primary py-2 px-5 text-sm font-semibold">
              Save Changes
            </button>
          </div>
        </form>
      </div>

      <!-- 2. Manage Vehicles (Drivers only) -->
      <?php if ($user['role'] === 'driver'): ?>
        <div class="bg-white rounded-2xl p-6 sm:p-8 border border-gray-200 shadow-sm">
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-bold text-gray-900">Registered Vehicles</h3>
            <span class="text-xs font-semibold text-gray-500"><?= count($vehicles) ?> registered</span>
          </div>

          <?php if (isset($vehicle_errors['general'])): ?>
            <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">
              <?= e($vehicle_errors['general']) ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($vehicles)): ?>
            <div class="divide-y divide-gray-100 mb-6">
              <?php foreach ($vehicles as $v): ?>
                <div class="py-3 flex items-center justify-between">
                  <div>
                    <h4 class="font-bold text-gray-900 text-sm"><?= e($v['make_model']) ?></h4>
                    <p class="text-xs text-gray-500">
                      <?= $v['registration_number'] ? e($v['registration_number']) : 'No Reg Number' ?> 
                      <?= $v['color'] ? '· ' . e($v['color']) : '' ?> 
                      · Capacity: <?= (int)$v['seat_capacity'] ?> seats
                    </p>
                  </div>
                  <form action="/profile.php" method="POST" onsubmit="return confirm('Remove this vehicle?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="delete_vehicle">
                    <input type="hidden" name="vehicle_id" value="<?= $v['id'] ?>">
                    <button type="submit" class="text-xs text-red-600 hover:text-red-700 font-semibold p-1">
                      Delete
                    </button>
                  </form>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- Add vehicle inline form -->
          <div class="p-4 rounded-xl bg-gray-50 border border-gray-200">
            <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wide mb-3">+ Register a Vehicle</h4>
            <form action="/profile.php" method="POST" class="space-y-3">
              <?= csrf_field() ?>
              <input type="hidden" name="form_action" value="add_vehicle">

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label class="block text-xs font-medium text-gray-600 mb-1">Make &amp; Model *</label>
                  <input type="text" name="make_model" placeholder="e.g. Hyundai i20" required
                         class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900">
                </div>
                <div>
                  <label class="block text-xs font-medium text-gray-600 mb-1">Registration Plate</label>
                  <input type="text" name="registration_number" placeholder="MH 12 XY 9999"
                         class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900">
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label class="block text-xs font-medium text-gray-600 mb-1">Color</label>
                  <input type="text" name="color" placeholder="White / Red"
                         class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900">
                </div>
                <div>
                  <label class="block text-xs font-medium text-gray-600 mb-1">Seat Capacity</label>
                  <input type="number" name="seat_capacity" min="1" max="20" value="4"
                         class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs text-gray-900">
                </div>
              </div>

              <div class="pt-2 text-right">
                <button type="submit" class="btn-primary py-2 px-4 text-xs font-bold">
                  Add Vehicle
                </button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <!-- 3. Change Password -->
      <div class="bg-white rounded-2xl p-6 sm:p-8 border border-gray-200 shadow-sm">
        <h3 class="text-lg font-bold text-gray-900 mb-4">Security &amp; Password</h3>
        
        <form action="/profile.php" method="POST" class="space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="form_action" value="change_password">

          <div>
            <label for="current_password" class="block text-sm font-semibold text-gray-700 mb-1">Current Password *</label>
            <input type="password" id="current_password" name="current_password" required
                   class="w-full px-4 py-2.5 rounded-xl border <?= isset($pw_errors['current_password']) ? 'border-red-400' : 'border-gray-300' ?> focus:ring-blue-500 focus:outline-none focus:ring-2 text-sm text-gray-900">
            <?php if (isset($pw_errors['current_password'])): ?>
              <p class="mt-1 text-xs text-red-600"><?= e($pw_errors['current_password']) ?></p>
            <?php endif; ?>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label for="new_password" class="block text-sm font-semibold text-gray-700 mb-1">New Password *</label>
              <input type="password" id="new_password" name="new_password" required minlength="8"
                     class="w-full px-4 py-2.5 rounded-xl border <?= isset($pw_errors['new_password']) ? 'border-red-400' : 'border-gray-300' ?> focus:ring-blue-500 focus:outline-none focus:ring-2 text-sm text-gray-900">
              <?php if (isset($pw_errors['new_password'])): ?>
                <p class="mt-1 text-xs text-red-600"><?= e($pw_errors['new_password']) ?></p>
              <?php endif; ?>
            </div>

            <div>
              <label for="confirm_password" class="block text-sm font-semibold text-gray-700 mb-1">Confirm New Password *</label>
              <input type="password" id="confirm_password" name="confirm_password" required minlength="8"
                     class="w-full px-4 py-2.5 rounded-xl border <?= isset($pw_errors['confirm_password']) ? 'border-red-400' : 'border-gray-300' ?> focus:ring-blue-500 focus:outline-none focus:ring-2 text-sm text-gray-900">
              <?php if (isset($pw_errors['confirm_password'])): ?>
                <p class="mt-1 text-xs text-red-600"><?= e($pw_errors['confirm_password']) ?></p>
              <?php endif; ?>
            </div>
          </div>

          <div class="pt-2 text-right">
            <button type="submit" class="btn-primary py-2 px-5 text-sm font-semibold">
              Update Password
            </button>
          </div>
        </form>
      </div>

    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
