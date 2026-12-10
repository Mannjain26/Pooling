<?php
/**
 * General utility functions.
 */

/** Safely escape a value for HTML output. */
function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/** Redirect to a URL and exit. */
function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

/** Format a DATETIME string for display (e.g. "28 Oct 2026, 14:30"). */
function fmt_datetime(string $dt): string {
    try {
        return (new DateTimeImmutable($dt))->format('d M Y, H:i');
    } catch (Exception) {
        return e($dt);
    }
}

/** Format a DATETIME string as date only (e.g. "28 Oct 2026"). */
function fmt_date(string $dt): string {
    try {
        return (new DateTimeImmutable($dt))->format('d M Y');
    } catch (Exception) {
        return e($dt);
    }
}

/** Format money (e.g. "₹ 250.00"). */
function fmt_money(string|float $amount, string $symbol = '₹'): string {
    return $symbol . ' ' . number_format((float)$amount, 2);
}

/** Alias for fmt_money() */
function format_currency(string|float $amount, string $symbol = '₹'): string {
    return fmt_money($amount, $symbol);
}

/**
 * Return a Tailwind badge class for a booking/ride status.
 * Returns an associative array [bg, text] of Tailwind classes.
 */
function status_badge(string $status): array {
    return match ($status) {
        'published'  => ['bg' => 'bg-green-100',  'text' => 'text-green-800'],
        'confirmed'  => ['bg' => 'bg-green-100',  'text' => 'text-green-800'],
        'pending'    => ['bg' => 'bg-amber-100',   'text' => 'text-amber-800'],
        'completed'  => ['bg' => 'bg-blue-100',    'text' => 'text-blue-800'],
        'rejected'   => ['bg' => 'bg-red-100',     'text' => 'text-red-800'],
        'cancelled'  => ['bg' => 'bg-gray-100',    'text' => 'text-gray-600'],
        default      => ['bg' => 'bg-gray-100',    'text' => 'text-gray-600'],
    };
}

/** Render a status badge <span>. */
function render_badge(string $status): string {
    $b = status_badge($status);
    return sprintf(
        '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold %s %s capitalize">%s</span>',
        $b['bg'], $b['text'], e($status)
    );
}

/**
 * Flash message helpers.
 * Store a one-time message in session; retrieve and clear it on next page.
 */
function flash_set(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/** Render the flash message if one exists. */
function render_flash(): void {
    $flash = flash_get();
    if ($flash === null) return;

    $colors = match ($flash['type']) {
        'success' => 'bg-green-50 border-green-400 text-green-800',
        'error'   => 'bg-red-50 border-red-400 text-red-800',
        'warning' => 'bg-amber-50 border-amber-400 text-amber-800',
        default   => 'bg-blue-50 border-blue-400 text-blue-800',
    };

    printf(
        '<div class="border-l-4 p-4 mb-6 rounded %s" role="alert"><p>%s</p></div>',
        $colors,
        e($flash['message'])
    );
}

/**
 * Paginate a list query.
 * Returns ['items' => array, 'total' => int, 'pages' => int, 'page' => int]
 */
function paginate(string $sql, array $params, int $page, int $per_page = 15): array {
    $pdo   = db();
    $count = $pdo->prepare("SELECT COUNT(*) FROM ($sql) AS sub");
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $per_page));
    $page  = max(1, min($page, $pages));
    $offset = ($page - 1) * $per_page;

    $stmt = $pdo->prepare("$sql LIMIT $per_page OFFSET $offset");
    $stmt->execute($params);
    return [
        'items'    => $stmt->fetchAll(),
        'total'    => $total,
        'pages'    => $pages,
        'page'     => $page,
        'per_page' => $per_page,
    ];
}
