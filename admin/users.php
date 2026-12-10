<?php
/**
 * admin/users.php — Manage system users
 * Strict role check: admin only.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login('admin');

$pdo = db();
$admin_id = current_user_id();

// Handle status toggles (active <-> suspended)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_or_die();

    $target_uid = (int)($_POST['user_id'] ?? 0);
    $action     = $_POST['action'] ?? '';

    if ($target_uid > 0 && in_array($action, ['suspend', 'activate'])) {
        // Prevent admin from suspending themselves
        if ($target_uid === $admin_id) {
            flash_set('error', 'You cannot suspend your own admin account.');
        } else {
            $new_status = ($action === 'suspend') ? 'suspended' : 'active';
            $upd = $pdo->prepare("UPDATE users SET status = :st WHERE id = :id");
            $upd->execute([':st' => $new_status, ':id' => $target_uid]);

            flash_set('success', 'User #' . $target_uid . ' has been updated to ' . $new_status . '.');
        }
    }
    redirect('/admin/users.php');
}

// Search & Role filter
$q    = trim($_GET['q'] ?? '');
$role = $_GET['role'] ?? 'all';

$conditions = ['1=1'];
$params = [];

if (!empty($q)) {
    $conditions[] = "(name LIKE :q OR email LIKE :q OR phone LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($role !== 'all' && in_array($role, ['passenger', 'driver', 'admin'])) {
    $conditions[] = "role = :role";
    $params[':role'] = $role;
}

$where = implode(' AND ', $conditions);
$stmt = $pdo->prepare("
    SELECT u.*, 
           (SELECT COUNT(*) FROM rides r WHERE r.driver_id = u.id) AS rides_offered,
           (SELECT COUNT(*) FROM bookings b WHERE b.passenger_id = u.id) AS bookings_count
    FROM users u
    WHERE $where
    ORDER BY u.id DESC
");
$stmt->execute($params);
$users = $stmt->fetchAll();

$page_title = 'Manage Users — Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-container">
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
    <div>
      <div class="flex items-center gap-2 mb-1">
        <a href="/admin/index.php" class="text-xs font-semibold text-blue-600 hover:underline">&larr; Admin Overview</a>
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">User Management</h1>
      <p class="text-gray-600 text-sm mt-1">Search, monitor and manage all platform accounts.</p>
    </div>
  </div>

  <?= render_flash() ?>

  <!-- Filter Controls -->
  <div class="bg-white rounded-2xl p-4 sm:p-5 border border-gray-200 shadow-sm mb-6 flex flex-col sm:flex-row gap-4 items-center justify-between">
    <form action="/admin/users.php" method="GET" class="flex flex-1 items-center gap-3 w-full sm:w-auto">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by name, email, or phone..."
             class="px-4 py-2 rounded-xl border border-gray-300 text-sm w-full sm:w-80 focus:ring-blue-500 focus:outline-none focus:ring-2">
      <select name="role" class="px-3 py-2 rounded-xl border border-gray-300 text-sm text-gray-700 focus:outline-none">
        <option value="all" <?= $role === 'all' ? 'selected' : '' ?>>All Roles</option>
        <option value="passenger" <?= $role === 'passenger' ? 'selected' : '' ?>>Passengers</option>
        <option value="driver" <?= $role === 'driver' ? 'selected' : '' ?>>Drivers</option>
        <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admins</option>
      </select>
      <button type="submit" class="btn-primary py-2 px-4 text-xs font-bold">Filter</button>
      <?php if (!empty($q) || $role !== 'all'): ?>
        <a href="/admin/users.php" class="text-xs text-gray-500 hover:underline">Clear</a>
      <?php endif; ?>
    </form>
    <div class="text-xs font-semibold text-gray-500">
      Total: <?= count($users) ?> accounts
    </div>
  </div>

  <!-- Users Table -->
  <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-sm">
        <thead class="bg-gray-50 border-b border-gray-200 text-xs uppercase font-semibold text-gray-500 tracking-wider">
          <tr>
            <th class="px-6 py-3.5">User</th>
            <th class="px-6 py-3.5">Role</th>
            <th class="px-6 py-3.5">Activity</th>
            <th class="px-6 py-3.5">Status</th>
            <th class="px-6 py-3.5">Joined</th>
            <th class="px-6 py-3.5 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($users as $u): ?>
            <tr class="hover:bg-gray-50/70 transition-colors">
              <td class="px-6 py-4">
                <div class="font-bold text-gray-900"><?= e($u['name']) ?></div>
                <div class="text-xs text-gray-500"><?= e($u['email']) ?></div>
                <?php if ($u['phone']): ?>
                  <div class="text-xs text-gray-400">📞 <?= e($u['phone']) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($u['role']) ?>
              </td>
              <td class="px-6 py-4 text-xs text-gray-600">
                <?php if ($u['role'] === 'driver'): ?>
                  <span><?= (int)$u['rides_offered'] ?> rides offered</span>
                <?php elseif ($u['role'] === 'passenger'): ?>
                  <span><?= (int)$u['bookings_count'] ?> bookings requested</span>
                <?php else: ?>
                  <span class="text-gray-400">System admin</span>
                <?php endif; ?>
              </td>
              <td class="px-6 py-4">
                <?= render_badge($u['status']) ?>
              </td>
              <td class="px-6 py-4 text-xs text-gray-500">
                <?= date('M j, Y', strtotime($u['created_at'])) ?>
              </td>
              <td class="px-6 py-4 text-right">
                <?php if ((int)$u['id'] !== $admin_id): ?>
                  <form action="/admin/users.php" method="POST" class="inline" onsubmit="return confirm('Are you sure you want to change this user status?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <?php if ($u['status'] === 'active'): ?>
                      <input type="hidden" name="action" value="suspend">
                      <button type="submit" class="text-xs text-red-600 hover:text-red-800 font-semibold px-2 py-1 rounded hover:bg-red-50">
                        Suspend
                      </button>
                    <?php else: ?>
                      <input type="hidden" name="action" value="activate">
                      <button type="submit" class="text-xs text-green-600 hover:text-green-800 font-semibold px-2 py-1 rounded hover:bg-green-50">
                        Activate
                      </button>
                    <?php endif; ?>
                  </form>
                <?php else: ?>
                  <span class="text-xs text-gray-400 italic">Self</span>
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
