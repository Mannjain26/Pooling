<?php
/**
 * register.php — New user registration
 * Roles available: passenger, driver (admin is NOT allowed via public form)
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

redirect_if_logged_in();   // Already signed in? Go to dashboard

$errors  = [];
$old     = [];   // Repopulate form on error

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // ── Collect & trim inputs ──────────────────────────────────
    $name     = trim($_POST['name']     ?? '');
    $email    = strtolower(trim($_POST['email']    ?? ''));
    $phone    = trim($_POST['phone']    ?? '');
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';
    $role     = $_POST['role']          ?? '';

    $old = compact('name', 'email', 'phone', 'role');

    // ── Server-side validation ─────────────────────────────────
    if ($name === '')                    $errors['name']     = 'Full name is required.';
    elseif (mb_strlen($name) > 120)      $errors['name']     = 'Name must be 120 characters or fewer.';

    if ($email === '')                   $errors['email']    = 'Email address is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL))
                                         $errors['email']    = 'Please enter a valid email address.';

    if ($phone !== '' && !preg_match('/^\+?[\d\s\-().]{7,20}$/', $phone))
                                         $errors['phone']    = 'Phone number format is invalid.';

    if ($password === '')                $errors['password'] = 'Password is required.';
    elseif (strlen($password) < 8)      $errors['password'] = 'Password must be at least 8 characters.';
    elseif (strlen($password) > 255)    $errors['password'] = 'Password is too long.';

    if ($confirm === '')                 $errors['confirm']  = 'Please confirm your password.';
    elseif ($password !== $confirm)     $errors['confirm']  = 'Passwords do not match.';

    if (!in_array($role, ['passenger', 'driver'], true))
                                         $errors['role']     = 'Please select a valid role.';

    // ── Check for duplicate email ──────────────────────────────
    if (empty($errors)) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetchColumn()) {
            $errors['email'] = 'An account with this email already exists.';
        }
    }

    // ── Insert user ────────────────────────────────────────────
    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $stmt = db()->prepare(
            'INSERT INTO users (name, email, phone, password_hash, role)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $name,
            $email,
            $phone !== '' ? $phone : null,
            $hash,
            $role,
        ]);
        $new_id = (int)db()->lastInsertId();

        // Log in immediately
        login_user([
            'id'    => $new_id,
            'name'  => $name,
            'email' => $email,
            'role'  => $role,
        ]);

        flash_set('success', 'Welcome to RideShare, ' . $name . '! Your account has been created.');
        redirect('/dashboard.php');
    }
}

$page_title       = 'Create Account';
$page_description = 'Register for a free RideShare account as a passenger or driver.';
?>
<?php require_once __DIR__ . '/includes/header.php'; ?>

<div class="min-h-screen bg-gradient-to-br from-blue-50 via-white to-indigo-50 flex items-center justify-center py-12 px-4">
  <div class="w-full max-w-lg">

    <!-- Logo / heading -->
    <div class="text-center mb-8">
      <a href="/index.php" class="inline-flex items-center gap-2 text-blue-600 font-bold text-2xl mb-4">
        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M8 7h12M8 12h12M8 17h12M4 7h.01M4 12h.01M4 17h.01"/>
        </svg>
        RideShare
      </a>
      <h1 class="text-3xl font-bold text-gray-900">Create your account</h1>
      <p class="text-gray-500 mt-2">Join thousands of commuters saving time and money</p>
    </div>

    <!-- Card -->
    <div class="card">

      <?php if (!empty($errors) && !isset($errors['name']) && !isset($errors['email']) && !isset($errors['phone']) && !isset($errors['password']) && !isset($errors['confirm']) && !isset($errors['role'])): ?>
        <div class="bg-red-50 border-l-4 border-red-400 text-red-800 p-4 rounded mb-6" role="alert">
          <p class="font-medium">Please fix the errors below and try again.</p>
        </div>
      <?php endif; ?>

      <form method="POST" action="/register.php" novalidate>
        <?php csrf_field(); ?>

        <!-- Full Name -->
        <div class="form-group">
          <label for="name" class="form-label">Full Name <span class="text-red-500">*</span></label>
          <input type="text" id="name" name="name" class="form-input"
                 value="<?= e($old['name'] ?? '') ?>"
                 placeholder="e.g. Ravi Kumar"
                 autocomplete="name" required maxlength="120">
          <?php if (isset($errors['name'])): ?>
            <p class="form-error"><?= e($errors['name']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Email -->
        <div class="form-group">
          <label for="email" class="form-label">Email Address <span class="text-red-500">*</span></label>
          <input type="email" id="email" name="email" class="form-input"
                 value="<?= e($old['email'] ?? '') ?>"
                 placeholder="you@example.com"
                 autocomplete="email" required maxlength="255">
          <?php if (isset($errors['email'])): ?>
            <p class="form-error"><?= e($errors['email']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Phone -->
        <div class="form-group">
          <label for="phone" class="form-label">
            Phone Number
            <span class="text-gray-400 font-normal text-xs">(optional)</span>
          </label>
          <input type="tel" id="phone" name="phone" class="form-input"
                 value="<?= e($old['phone'] ?? '') ?>"
                 placeholder="+91 98765 43210"
                 autocomplete="tel" maxlength="20">
          <?php if (isset($errors['phone'])): ?>
            <p class="form-error"><?= e($errors['phone']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Password -->
        <div class="form-group">
          <label for="password" class="form-label">Password <span class="text-red-500">*</span></label>
          <div class="relative">
            <input type="password" id="password" name="password" class="form-input pr-10"
                   placeholder="Minimum 8 characters"
                   autocomplete="new-password" required minlength="8">
            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                    data-toggle-password="password" aria-label="Toggle password visibility">
              <svg class="eye-icon w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7
                     -1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
              <svg class="eye-off-icon w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7
                     a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243
                     M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29
                     m7.532 7.532l3.29 3.29M3 3l3.59 3.59
                     m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7
                     a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
              </svg>
            </button>
          </div>
          <?php if (isset($errors['password'])): ?>
            <p class="form-error"><?= e($errors['password']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Confirm Password -->
        <div class="form-group">
          <label for="confirm" class="form-label">Confirm Password <span class="text-red-500">*</span></label>
          <div class="relative">
            <input type="password" id="confirm" name="confirm" class="form-input pr-10"
                   placeholder="Repeat your password"
                   autocomplete="new-password" required>
            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                    data-toggle-password="confirm" aria-label="Toggle confirm password visibility">
              <svg class="eye-icon w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7
                     -1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
              </svg>
              <svg class="eye-off-icon w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7
                     a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243
                     M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29
                     m7.532 7.532l3.29 3.29M3 3l3.59 3.59
                     m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7
                     a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
              </svg>
            </button>
          </div>
          <?php if (isset($errors['confirm'])): ?>
            <p class="form-error"><?= e($errors['confirm']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Role -->
        <div class="form-group">
          <fieldset>
            <legend class="form-label">I want to <span class="text-red-500">*</span></legend>
            <div class="grid grid-cols-2 gap-3 mt-1">
              <!-- Passenger -->
              <label for="role_passenger"
                     class="role-card flex flex-col items-center gap-2 p-4 rounded-xl border-2 cursor-pointer transition-all duration-150
                            <?= (($old['role'] ?? '') === 'passenger') ? 'border-blue-500 bg-blue-50' : 'border-gray-200 hover:border-blue-300 hover:bg-blue-50/50' ?>">
                <input type="radio" id="role_passenger" name="role" value="passenger" class="sr-only"
                       <?= (($old['role'] ?? 'passenger') === 'passenger') ? 'checked' : '' ?>>
                <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>
                <span class="font-semibold text-gray-800 text-sm">Passenger</span>
                <span class="text-xs text-gray-500 text-center">Find &amp; book rides</span>
              </label>
              <!-- Driver -->
              <label for="role_driver"
                     class="role-card flex flex-col items-center gap-2 p-4 rounded-xl border-2 cursor-pointer transition-all duration-150
                            <?= (($old['role'] ?? '') === 'driver') ? 'border-blue-500 bg-blue-50' : 'border-gray-200 hover:border-blue-300 hover:bg-blue-50/50' ?>">
                <input type="radio" id="role_driver" name="role" value="driver" class="sr-only"
                       <?= (($old['role'] ?? '') === 'driver') ? 'checked' : '' ?>>
                <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M3 13l1-4h16l1 4M5 13v5h14v-5M1 17h22M9 17v2m6-2v2"/>
                </svg>
                <span class="font-semibold text-gray-800 text-sm">Driver</span>
                <span class="text-xs text-gray-500 text-center">Offer rides &amp; earn</span>
              </label>
            </div>
          </fieldset>
          <?php if (isset($errors['role'])): ?>
            <p class="form-error mt-2"><?= e($errors['role']) ?></p>
          <?php endif; ?>
        </div>

        <!-- Submit -->
        <button type="submit" id="registerBtn" class="btn-primary w-full mt-2 py-3">
          Create Account
        </button>

        <p class="text-center text-sm text-gray-500 mt-5">
          Already have an account?
          <a href="/login.php" class="text-blue-600 font-medium hover:underline">Sign in</a>
        </p>
      </form>
    </div>

  </div>
</div>

<style>
  /* Role card selection highlight */
  input[type="radio"]:checked + * + * {
    font-weight: 700;
  }
  .role-card:has(input:checked) {
    border-color: #3b82f6;
    background-color: #eff6ff;
  }
</style>

<script>
  // Role card visual toggle
  document.querySelectorAll('.role-card input[type="radio"]').forEach(radio => {
    radio.addEventListener('change', () => {
      document.querySelectorAll('.role-card').forEach(card => {
        const isSelected = card.querySelector('input').checked;
        card.classList.toggle('border-blue-500', isSelected);
        card.classList.toggle('bg-blue-50', isSelected);
        card.classList.toggle('border-gray-200', !isSelected);
      });
    });
  });

  // Client-side confirm password match hint
  const pw  = document.getElementById('password');
  const cpw = document.getElementById('confirm');
  if (pw && cpw) {
    cpw.addEventListener('input', () => {
      cpw.setCustomValidity(cpw.value !== pw.value ? 'Passwords do not match.' : '');
    });
  }
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
