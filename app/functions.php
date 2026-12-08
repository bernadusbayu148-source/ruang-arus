<?php
declare(strict_types=1);

function e(mixed $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function rupiah(mixed $amount, bool $compact = false): string {
    $n = (float)$amount;
    if ($compact && abs($n) >= 1_000_000_000) return 'Rp' . number_format($n / 1_000_000_000, 1, ',', '.') . ' M';
    if ($compact && abs($n) >= 1_000_000) return 'Rp' . number_format($n / 1_000_000, 1, ',', '.') . ' jt';
    if ($compact && abs($n) >= 1_000) return 'Rp' . number_format($n / 1_000, 1, ',', '.') . ' rb';
    return 'Rp' . number_format($n, 0, ',', '.');
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    if (!current_user()) { header('Location: login.php'); exit; }
}
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void {
    $sent = (string)($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419); exit('Sesi formulir tidak valid atau sudah kedaluwarsa. Muat ulang halaman dan coba lagi.');
    }
}
function flash(string $key, ?string $message = null): ?string {
    if ($message !== null) { $_SESSION['flash'][$key] = $message; return null; }
    $value = $_SESSION['flash'][$key] ?? null; unset($_SESSION['flash'][$key]); return $value;
}
function redirect(string $url): never { header('Location: ' . $url); exit; }
function valid_amount(mixed $value): float {
    $amount = filter_var($value, FILTER_VALIDATE_FLOAT);
    if ($amount === false || $amount <= 0 || $amount > 9999999999999) throw new InvalidArgumentException('Nominal harus lebih dari nol dan menggunakan angka yang valid.');
    return round((float)$amount, 2);
}
function valid_date(string $date): string {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) throw new InvalidArgumentException('Tanggal tidak valid.');
    return $date;
}
function month_label(string $month): string {
    $d = DateTime::createFromFormat('Y-m', $month);
    return $d ? $d->format('M Y') : $month;
}
function next_due_date(int $day): string {
    $today = new DateTimeImmutable('today');
    $year = (int)$today->format('Y'); $month = (int)$today->format('m');
    $last = (int)$today->format('t');
    $date = $today->setDate($year, $month, min($day, $last));
    if ($date < $today) {
        $next = $today->modify('first day of next month');
        $date = $next->setDate((int)$next->format('Y'), (int)$next->format('m'), min($day, (int)$next->format('t')));
    }
    return $date->format('Y-m-d');
}
function date_id(string $date): string {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d ? $d->format('d/m/Y') : $date;
}
function type_label(string $type): string {
    return match ($type) { 'income' => 'Pemasukan', 'expense' => 'Pengeluaran', 'saving' => 'Tabungan', default => 'Transaksi' };
}
