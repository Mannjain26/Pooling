<?php
/**
 * Authentication and authorisation helpers.
 * Always include after session_start() (or after csrf.php which starts it).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ---------- Identity helpers ----------

/** Return true if a user is logged in. */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

/** Return the current user's ID, or null. */
function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/** Return the current user's role string, or null. */
function current_role(): ?string {
    return $_SESSION['user_role'] ?? null;
}

/** Return true if the current user has the given role. */
function has_role(string $role): bool {
    return ($_SESSION['user_role'] ?? '') === $role;
}

function is_passenger(): bool { return has_role('passenger'); }
function is_driver():    bool { return has_role('driver');    }
function is_admin():     bool { return has_role('admin');     }

// ---------- Enforcement helpers ----------

/**
 * Redirect to login if the user is not authenticated.
 * Optionally require a specific role; returns 403 on role mismatch.
 */
function require_login(string $required_role = ''): void {
    if (!is_logged_in()) {
        header('Location: /login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
        exit;
    }
    if ($required_role !== '' && !has_role($required_role)) {
        http_response_code(403);
        include __DIR__ . '/../includes/header.php';
        echo '<main class="min-h-screen flex items-center justify-center">
                <div class="text-center">
                  <h1 class="text-3xl font-bold text-red-600 mb-2">403 — Forbidden</h1>
                  <p class="text-gray-600">You do not have permission to access this page.</p>
                  <a href="/dashboard.php" class="mt-4 inline-block text-blue-600 hover:underline">Return to dashboard</a>
                </div>
              </main>';
        include __DIR__ . '/../includes/footer.php';
        exit;
    }
}

/** Alias: require admin role. */
function require_admin(): void {
    require_login('admin');
}

/** Redirect to dashboard if already logged in (use on login/register pages). */
function redirect_if_logged_in(): void {
    if (is_logged_in()) {
        header('Location: /dashboard.php');
        exit;
    }
}

// ---------- Session management ----------

/**
 * Log a user in: store identity in session and regenerate session ID.
 */
function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']    = (int)$user['id'];
    $_SESSION['user_name']  = $user['name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];
}

/** Destroy the session completely. */
function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
