<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count > 0) redirect('login.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $password = (string)($_POST['password'] ?? '');
        $opening = (float)($_POST['opening_balance'] ?? 0);
        if ($name === '' || mb_strlen($name) > 120 || !$email) throw new InvalidArgumentException('Nama dan email harus diisi dengan benar.');
        if (strlen($password) < 12) throw new InvalidArgumentException('Gunakan password minimal 12 karakter.');
        if (!is_finite($opening) || $opening < 0 || $opening > 9999999999999) throw new InvalidArgumentException('Saldo awal tidak valid.');
        $stmt = $pdo->prepare('INSERT INTO users (name,email,password_hash,opening_balance) VALUES (?,?,?,?)');
        $stmt->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),$opening]);
        flash('success','Akun berhasil dibuat. Silakan masuk.'); redirect('login.php');
    } catch (Throwable $ex) { $error = $ex->getMessage(); }
}
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pengaturan Awal · RuangArus</title><link rel="stylesheet" href="assets/app.css"></head><body class="auth-page"><main class="auth-card"><div class="brand-mark">R<span>A</span></div><p class="eyebrow">PERSONAL FINANCE</p><h1>Mulai ruang keuanganmu.</h1><p class="muted">Buat akun pemilik untuk mengamankan catatan keuangan pribadi.</p><?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?><form method="post" class="stack-form"><?=csrf_field()?><label>Nama<input name="name" maxlength="120" required autocomplete="name"></label><label>Email<input type="email" name="email" maxlength="190" required autocomplete="email"></label><label>Password <small>Minimal 12 karakter</small><input type="password" name="password" minlength="12" required autocomplete="new-password"></label><label>Saldo awal saat mulai mencatat <small>Boleh dikosongkan dengan nilai 0</small><input type="number" name="opening_balance" min="0" step="1" value="0"></label><button class="btn primary full" type="submit">Buat akun</button></form><p class="tiny muted">Halaman ini otomatis terkunci setelah akun pertama dibuat.</p></main></body></html>
