<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
if (current_user()) redirect('index.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $password = (string)($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT id,name,email,password_hash FROM users WHERE email=? LIMIT 1');
    $stmt->execute([$email ?: '']); $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id'=>(int)$user['id'],'name'=>$user['name'],'email'=>$user['email']];
        redirect('index.php');
    }
    $error = 'Email atau password tidak sesuai.';
}
$success = flash('success');
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Masuk · RuangArus</title><link rel="stylesheet" href="assets/app.css"></head><body class="auth-page"><main class="auth-card"><div class="brand-mark">R<span>A</span></div><p class="eyebrow">PERSONAL FINANCE</p><h1>Selamat datang kembali.</h1><p class="muted">Masuk untuk melihat perjalanan keuanganmu.</p><?php if ($success): ?><div class="alert success"><?=e($success)?></div><?php endif; ?><?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?><form method="post" class="stack-form"><?=csrf_field()?><label>Email<input type="email" name="email" required autocomplete="username"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><button class="btn primary full" type="submit">Masuk ke RuangArus</button></form></main></body></html>
