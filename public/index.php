<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') require dirname(__DIR__) . '/app/actions.php';

$user = current_user();
$userId = (int)$user['id'];
$page = (string)($_GET['page'] ?? 'dashboard');
$pages = ['dashboard','transactions','installments','savings','journal','settings'];
if (!in_array($page, $pages, true)) $page = 'dashboard';
$today = date('Y-m-d');
$month = date('Y-m');
$success = flash('success');
$error = flash('error');

function ra_one(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: [];
}
function ra_all(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

$transactions = $installments = $goals = $journal = $categories = $monthly = [];
$editTransaction = $editJournal = null;
$settings = [];

if ($page === 'dashboard') {
    $totals = ra_one($pdo, "SELECT
        COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE 0 END),0) income,
        COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) expense,
        COALESCE(SUM(CASE WHEN type='saving' THEN amount ELSE 0 END),0) saving
        FROM transactions WHERE user_id=?", [$userId]);
    $monthStats = ra_one($pdo, "SELECT
        COALESCE(SUM(CASE WHEN type='income' THEN amount ELSE 0 END),0) income,
        COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) expense,
        COALESCE(SUM(CASE WHEN type='saving' THEN amount ELSE 0 END),0) saving
        FROM transactions WHERE user_id=? AND DATE_FORMAT(transaction_date,'%Y-%m')=?", [$userId,$month]);
    $opening = (float)$pdo->query('SELECT opening_balance FROM users WHERE id=' . $userId)->fetchColumn();
    $balance = $opening + (float)$totals['income'] - (float)$totals['expense'] - (float)$totals['saving'];
    $monthly = ra_all($pdo, "SELECT DATE_FORMAT(transaction_date,'%Y-%m') month,
        SUM(CASE WHEN type='income' THEN amount ELSE 0 END) income,
        SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) expense,
        SUM(CASE WHEN type='saving' THEN amount ELSE 0 END) saving
        FROM transactions WHERE user_id=? AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
        GROUP BY DATE_FORMAT(transaction_date,'%Y-%m') ORDER BY month", [$userId]);
    $categories = ra_all($pdo, "SELECT category,SUM(amount) amount FROM transactions
        WHERE user_id=? AND type='expense' AND DATE_FORMAT(transaction_date,'%Y-%m')=?
        GROUP BY category ORDER BY amount DESC LIMIT 5", [$userId,$month]);
    $transactions = ra_all($pdo, 'SELECT * FROM transactions WHERE user_id=? ORDER BY transaction_date DESC,id DESC LIMIT 8', [$userId]);
    $installments = ra_all($pdo, "SELECT i.*,(SELECT COUNT(*) FROM installment_payments p WHERE p.installment_id=i.id AND p.period_month=?) current_paid
        FROM installments i WHERE i.user_id=? AND i.status='active' ORDER BY i.due_day LIMIT 4", [$month,$userId]);
    $goals = ra_all($pdo, "SELECT g.*,COALESCE(SUM(c.amount),0) saved FROM savings_goals g
        LEFT JOIN savings_contributions c ON c.goal_id=g.id WHERE g.user_id=? GROUP BY g.id
        ORDER BY g.status='active' DESC,g.created_at DESC LIMIT 3", [$userId]);
} elseif ($page === 'transactions') {
    $editId = (int)($_GET['edit'] ?? 0);
    if ($editId) $editTransaction = ra_one($pdo, "SELECT * FROM transactions WHERE id=? AND user_id=? AND source_type='manual'", [$editId,$userId]);
    $transactions = ra_all($pdo, 'SELECT * FROM transactions WHERE user_id=? ORDER BY transaction_date DESC,id DESC LIMIT 100', [$userId]);
} elseif ($page === 'installments') {
    $installments = ra_all($pdo, "SELECT i.*,(SELECT COUNT(*) FROM installment_payments p WHERE p.installment_id=i.id AND p.period_month=?) current_paid
        FROM installments i WHERE i.user_id=? ORDER BY i.status='active' DESC,i.due_day,i.created_at DESC", [$month,$userId]);
} elseif ($page === 'savings') {
    $goals = ra_all($pdo, "SELECT g.*,COALESCE(SUM(c.amount),0) saved FROM savings_goals g
        LEFT JOIN savings_contributions c ON c.goal_id=g.id WHERE g.user_id=? GROUP BY g.id
        ORDER BY g.status='active' DESC,g.created_at DESC", [$userId]);
} elseif ($page === 'journal') {
    $editId = (int)($_GET['edit'] ?? 0);
    if ($editId) $editJournal = ra_one($pdo, 'SELECT * FROM journal_entries WHERE id=? AND user_id=?', [$editId,$userId]);
    $journal = ra_all($pdo, 'SELECT * FROM journal_entries WHERE user_id=? ORDER BY entry_date DESC,id DESC LIMIT 60', [$userId]);
} elseif ($page === 'settings') {
    $settings = ra_one($pdo, 'SELECT name,email,opening_balance FROM users WHERE id=?', [$userId]);
}
$totals = $totals ?? ['income'=>0,'expense'=>0,'saving'=>0];
$monthStats = $monthStats ?? ['income'=>0,'expense'=>0,'saving'=>0];
$balance = $balance ?? 0;
$pageTitles = ['dashboard'=>'Dashboard','transactions'=>'Transaksi','installments'=>'Cicilan bulanan','savings'=>'Rencana tabungan','journal'=>'Jurnal harian','settings'=>'Pengaturan'];
$chartMonths = [];
$chartMax = 1.0;
$byMonth = [];
foreach ($monthly as $row) $byMonth[$row['month']] = $row;
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("first day of -$i month"));
    $row = $byMonth[$key] ?? ['income' => 0, 'expense' => 0, 'saving' => 0];
    $chartMonths[] = [
        'label' => date('M', strtotime($key . '-01')),
        'income' => (float)$row['income'],
        'out' => (float)$row['expense'] + (float)$row['saving'],
    ];
    $chartMax = max($chartMax, (float)$row['income'], (float)$row['expense'] + (float)$row['saving']);
}
$incomeCoordinates = [];
$outCoordinates = [];
$incomeDots = [];
$outDots = [];
foreach ($chartMonths as $index => $row) {
    $x = 55 + ($index * 130);
    $incomeY = 202 - (($row['income'] / $chartMax) * 154);
    $outY = 202 - (($row['out'] / $chartMax) * 154);
    $incomeCoordinates[] = number_format($x, 1, '.', '') . ' ' . number_format($incomeY, 1, '.', '');
    $outCoordinates[] = number_format($x, 1, '.', '') . ' ' . number_format($outY, 1, '.', '');
    $incomeDots[] = '<circle class="income-point" cx="' . $x . '" cy="' . number_format($incomeY, 1, '.', '') . '" r="5"><title>Pemasukan: ' . e(rupiah($row['income'])) . '</title></circle>';
    $outDots[] = '<circle class="out-point" cx="' . $x . '" cy="' . number_format($outY, 1, '.', '') . '" r="5"><title>Pengeluaran + tabungan: ' . e(rupiah($row['out'])) . '</title></circle>';
}
$incomeLine = 'M ' . implode(' L ', $incomeCoordinates);
$outLine = 'M ' . implode(' L ', $outCoordinates);
$incomeArea = $incomeLine . ' L 705 202 L 55 202 Z';
$outArea = $outLine . ' L 705 202 L 55 202 Z';
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#f9f6ef">
<title><?=e($pageTitles[$page])?> · RuangArus</title><link rel="icon" href="assets/ruangarus-mark.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/app.css?v=2">
</head>
<body>
<div class="app">
<aside class="sidebar">
  <a class="brand" href="index.php"><img class="brand-symbol" src="assets/ruangarus-mark.svg" alt="Logo RuangArus"><span><b>RuangArus</b><small>PERSONAL FINANCE</small></span></a>
  <p class="nav-caption">MENU UTAMA</p>
  <nav>
    <a class="<?= $page==='dashboard'?'active':'' ?>" href="index.php"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9"/><path d="M9 20v-6h6v6"/></svg></span>Dashboard</a>
    <a class="<?= $page==='transactions'?'active':'' ?>" href="index.php?page=transactions"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h15"/><path d="m16 4 3 3-3 3"/><path d="M20 17H5"/><path d="m8 14-3 3 3 3"/></svg></span>Transaksi</a>
    <a class="<?= $page==='installments'?'active':'' ?>" href="index.php?page=installments"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/><path d="M8 14h3M8 17h7"/></svg></span>Cicilan</a>
    <a class="<?= $page==='savings'?'active':'' ?>" href="index.php?page=savings"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3"/><path d="M5 8a8 8 0 1 0 14 0"/><path d="M8.5 12h.01M15.5 12h.01"/><path d="M9 16c1.7 1 4.3 1 6 0"/></svg></span>Tabungan</a>
    <a class="<?= $page==='journal'?'active':'' ?>" href="index.php?page=journal"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4.5A2.5 2.5 0 0 1 7.5 2H20v18H7.5A2.5 2.5 0 0 1 5 17.5z"/><path d="M5 5h15M9 8h7M9 12h7M9 16h5"/></svg></span>Jurnal harian</a>
    <a class="mobile-only <?= $page==='settings'?'active':'' ?>" href="index.php?page=settings"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2" fill="var(--paper)"/><circle cx="15" cy="12" r="2" fill="var(--paper)"/><circle cx="8" cy="18" r="2" fill="var(--paper)"/></svg></span>Pengaturan</a>
  </nav>
  <div class="side-bottom">
    <p class="nav-caption">AKUN</p>
    <a class="<?= $page==='settings'?'active':'' ?>" href="index.php?page=settings"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2" fill="var(--paper)"/><circle cx="15" cy="12" r="2" fill="var(--paper)"/><circle cx="8" cy="18" r="2" fill="var(--paper)"/></svg></span>Pengaturan</a>
    <div class="private-note"><i></i><span>Ruang pribadi<small>Data keuanganmu</small></span></div>
    <a class="logout" href="logout.php">Keluar akun ↗</a>
  </div>
</aside>
<main class="main">
  <header class="topbar">
    <div><p class="eyebrow">RUANG KEUANGAN PRIBADI</p><h1><?=e($pageTitles[$page])?></h1></div>
    <div class="user-chip"><button class="theme-toggle" type="button" data-theme-toggle aria-label="Aktifkan mode gelap" title="Aktifkan mode gelap">
<svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 14.2A8.5 8.5 0 0 1 9.8 3.5 8.5 8.5 0 1 0 20.5 14.2Z"/></svg>
<svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"/></svg>
</button><span class="avatar"><?=e(mb_strtoupper(mb_substr($user['name'],0,1)))?></span><span><b><?=e($user['name'])?></b><small><?=date_id($today)?></small></span></div>
  </header>
  <?php if ($success): ?><div class="notice success"><?=e($success)?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?=e($error)?></div><?php endif; ?>

  <?php if ($page==='dashboard'): ?>
    <section class="welcome"><div><h2>Halo, <?=e(explode(' ',$user['name'])[0])?> 👋</h2><p>Ini gambaran perjalanan keuanganmu bulan ini.</p></div><a class="button primary" href="index.php?page=transactions">＋ Catat transaksi</a></section>
    <section class="stats">
      <article class="stat balance"><span>Saldo tersedia</span><strong><?=rupiah($balance)?></strong><small>Termasuk saldo awal</small></article>
      <article class="stat"><span>Pemasukan bulan ini</span><strong class="green"><?=rupiah($monthStats['income'])?></strong><small>Total uang masuk</small></article>
      <article class="stat"><span>Pengeluaran bulan ini</span><strong class="red"><?=rupiah($monthStats['expense'])?></strong><small>Termasuk cicilan</small></article>
      <article class="stat"><span>Setoran tabungan</span><strong class="blue"><?=rupiah($monthStats['saving'])?></strong><small>Uang yang dialokasikan</small></article>
    </section>
    <section class="grid two">
      <article class="panel"><div class="panel-head"><div><h3>Arus kas</h3><p>Pemasukan dan alokasi keluar · 6 bulan terakhir</p></div><span class="tag">6 BULAN</span></div>
        <div class="legend"><span><i class="dot green-bg"></i>Pemasukan</span><span><i class="dot red-bg"></i>Pengeluaran + tabungan</span></div>
        <div class="chart-wrap">
        <svg class="cashflow-chart" viewBox="0 0 760 232" role="img" aria-label="Grafik garis pemasukan dan alokasi keluar enam bulan terakhir">
          <defs>
            <linearGradient id="incomeFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#5c43ed" stop-opacity=".22"/><stop offset="100%" stop-color="#5c43ed" stop-opacity="0"/></linearGradient>
            <linearGradient id="outFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#ff776c" stop-opacity=".19"/><stop offset="100%" stop-color="#ff776c" stop-opacity="0"/></linearGradient>
          </defs>
          <path class="gridline" d="M45 42H730 M45 88H730 M45 134H730 M45 180H730"/>
          <path class="income-area" d="<?=e($incomeArea)?>"/>
          <path class="out-area" d="<?=e($outArea)?>"/>
          <path class="income-line" d="<?=e($incomeLine)?>"/>
          <path class="out-line" d="<?=e($outLine)?>"/>
          <?=implode('', $incomeDots)?>
          <?=implode('', $outDots)?>
        </svg>
        <div class="chart-months"><?php foreach ($chartMonths as $row): ?><span><?=e($row['label'])?></span><?php endforeach; ?></div>
        </div>
        <div class="panel-foot"><span>Saldo berjalan</span><b><?=rupiah($balance)?></b></div>
      </article>
      <article class="panel"><div class="panel-head"><div><h3>Ringkasan bulan ini</h3><p>Ke mana uangmu dialokasikan</p></div></div>
        <?php $net=(float)$monthStats['income']-(float)$monthStats['expense']-(float)$monthStats['saving']; ?>
        <div class="net-box"><span>Sisa arus kas bulan ini</span><b class="<?=$net>=0?'green':'red'?>"><?=rupiah($net)?></b></div>
        <div class="category-list"><?php if(!$categories): ?><p class="muted">Belum ada pengeluaran bulan ini.</p><?php else: foreach($categories as $i=>$cat): ?><div class="category"><span><?=str_pad((string)($i+1),2,'0',STR_PAD_LEFT)?></span><b><?=e($cat['category'])?></b><strong><?=rupiah($cat['amount'],true)?></strong></div><?php endforeach; endif; ?></div>
      </article>
    </section>
    <section class="grid two">
      <article class="panel"><div class="panel-head"><div><h3>Transaksi terbaru</h3><p>Aktivitas keuangan terakhirmu</p></div><a class="inline-link" href="index.php?page=transactions">Lihat semua ↗</a></div>
        <?php if(!$transactions): ?><div class="empty"><b>Belum ada transaksi</b><p>Catat pemasukan atau pengeluaran pertamamu.</p><a class="button secondary" href="index.php?page=transactions">Mulai mencatat</a></div><?php else: ?><div class="activity"><?php foreach($transactions as $tx): ?><div class="activity-row"><span class="activity-icon <?=$tx['type']?>"><?=$tx['type']==='income'?'↗':($tx['type']==='expense'?'↘':'◎')?></span><span class="activity-main"><b><?=e($tx['category'])?></b><small><?=e($tx['notes']?:type_label($tx['type']))?> · <?=date_id($tx['transaction_date'])?></small></span><strong class="<?=$tx['type']==='income'?'green':($tx['type']==='expense'?'red':'blue')?>"><?=$tx['type']==='income'?'+':'−'?><?=rupiah($tx['amount'])?></strong></div><?php endforeach; ?></div><?php endif; ?>
      </article>
      <article class="panel"><div class="panel-head"><div><h3>Yang perlu diperhatikan</h3><p>Cicilan dan tujuan tabunganmu</p></div></div>
        <?php if(!$installments&&!$goals): ?><p class="muted">Belum ada cicilan atau target tabungan.</p><?php endif; ?>
        <?php foreach($installments as $ins): ?><div class="attention"><span>▦</span><div><b><?=e($ins['name'])?></b><small>Jatuh tempo tanggal <?=e($ins['due_day'])?> · <?=rupiah($ins['monthly_amount'])?>/bulan</small></div><em><?=((int)$ins['current_paid']>0)?'Dibayar':'Aktif'?></em></div><?php endforeach; ?>
        <?php foreach($goals as $goal): $p=min(100,((float)$goal['saved']/(float)$goal['target_amount'])*100); ?><div class="goal-mini"><div><b><?=e($goal['name'])?></b><span><?=number_format($p,0)?>%</span></div><div class="progress"><i style="width:<?=$p?>%"></i></div><small><?=rupiah($goal['saved'])?> dari <?=rupiah($goal['target_amount'])?></small></div><?php endforeach; ?>
        <div class="quick"><a href="index.php?page=installments">Kelola cicilan ↗</a><a href="index.php?page=savings">Kelola tabungan ↗</a></div>
      </article>
    </section>

  <?php elseif($page==='transactions'): ?>
    <section class="page-intro"><h2>Semua pergerakan uangmu.</h2><p>Catat dengan rutin agar gambaran keuangan tetap jelas.</p></section>
    <section class="grid form-layout">
      <article class="panel form-panel"><div class="panel-head"><div><h3><?=$editTransaction?'Ubah transaksi':'Tambah transaksi'?></h3><p>Isi detail transaksi di bawah ini.</p></div></div>
        <form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="save_transaction"><input type="hidden" name="id" value="<?=e($editTransaction['id']??'')?>"><input type="hidden" name="_back" value="index.php?page=transactions">
          <label>Jenis transaksi<select name="type" required><option value="income" <?=($editTransaction['type']??'')==='income'?'selected':''?>>Pemasukan</option><option value="expense" <?=($editTransaction['type']??'')==='expense'?'selected':''?>>Pengeluaran</option></select></label>
          <label>Kategori<input name="category" maxlength="100" value="<?=e($editTransaction['category']??'')?>" placeholder="Contoh: Gaji, Makan, Transportasi" required></label>
          <div class="form-two"><label>Nominal (Rp)<input type="number" name="amount" min="1" step="1" value="<?=e($editTransaction['amount']??'')?>" required></label><label>Tanggal<input type="date" name="transaction_date" value="<?=e($editTransaction['transaction_date']??$today)?>" required></label></div>
          <label>Catatan <small>Opsional</small><textarea name="notes" rows="3"><?=e($editTransaction['notes']??'')?></textarea></label>
          <button class="button primary full">Simpan transaksi</button>
          <?php if($editTransaction): ?><a class="button secondary full" href="index.php?page=transactions">Batal mengubah</a><?php endif; ?>
        </form>
      </article>
      <article class="panel"><div class="panel-head"><div><h3>Riwayat transaksi</h3><p>Maksimal 100 transaksi terbaru</p></div><span class="tag"><?=count($transactions)?> CATATAN</span></div>
        <?php if(!$transactions): ?><div class="empty"><b>Belum ada catatan</b><p>Transaksi yang kamu tambahkan akan muncul di sini.</p></div><?php else: ?><div class="table-scroll"><table><thead><tr><th>Tanggal</th><th>Detail</th><th>Nominal</th><th></th></tr></thead><tbody>
        <?php foreach($transactions as $tx): ?><tr><td><?=date_id($tx['transaction_date'])?></td><td><b><?=e($tx['category'])?></b><small><?=e($tx['notes']?:type_label($tx['type']))?></small></td><td class="amount <?=$tx['type']?>"><?=$tx['type']==='income'?'+':'−'?><?=rupiah($tx['amount'])?></td><td class="actions"><?php if($tx['source_type']==='manual'): ?><a href="index.php?page=transactions&edit=<?=$tx['id']?>" title="Ubah">✎</a><form method="post" onsubmit="return confirm('Hapus transaksi ini?')"><?=csrf_field()?><input type="hidden" name="action" value="delete_transaction"><input type="hidden" name="id" value="<?=$tx['id']?>"><input type="hidden" name="_back" value="index.php?page=transactions"><button title="Hapus">×</button></form><?php else: ?><span title="Dikelola dari fitur cicilan/tabungan">🔒</span><?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
      </article>
    </section>

  <?php elseif($page==='installments'): ?>
    <section class="page-intro"><h2>Jangan sampai lupa kewajiban bulanan.</h2><p>Setiap pembayaran yang dicatat otomatis masuk ke pengeluaran.</p></section>
    <section class="grid form-layout">
      <article class="panel form-panel"><div class="panel-head"><div><h3>Tambah cicilan</h3><p>Masukkan detail kewajibanmu.</p></div></div>
        <form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="save_installment"><input type="hidden" name="_back" value="index.php?page=installments">
          <label>Nama cicilan<input name="name" maxlength="160" placeholder="Contoh: Kredit motor" required></label><label>Penyedia / keterangan<input name="provider" maxlength="160" placeholder="Contoh: Leasing, bank, toko"></label>
          <label>Nominal per bulan (Rp)<input type="number" name="monthly_amount" min="1" step="1" required></label>
          <div class="form-two"><label>Total tenor (bulan)<input type="number" name="total_months" min="1" max="600" required></label><label>Jatuh tempo tanggal<input type="number" name="due_day" min="1" max="31" value="10" required></label></div>
          <label>Tanggal mulai<input type="date" name="start_date" value="<?=$today?>" required></label><label>Catatan <small>Opsional</small><textarea name="notes" rows="2"></textarea></label>
          <button class="button primary full">Simpan cicilan</button>
        </form>
      </article>
      <article class="panel"><div class="panel-head"><div><h3>Daftar cicilan</h3><p>Status pembayaran dan tenor</p></div></div>
      <?php if(!$installments): ?><div class="empty"><b>Belum ada cicilan</b><p>Cicilan yang kamu tambahkan akan tersusun di sini.</p></div><?php else: ?><div class="cards-list">
      <?php foreach($installments as $ins): $progress=min(100,((int)$ins['paid_months']/(int)$ins['total_months'])*100); ?>
        <div class="item-card"><div class="item-head"><div><small><?=e($ins['provider']?:'CICILAN PRIBADI')?></small><h4><?=e($ins['name'])?></h4></div><span class="status <?=$ins['status']?>"><?=$ins['status']==='completed'?'Lunas':'Berjalan'?></span></div>
          <strong class="large-amount"><?=rupiah($ins['monthly_amount'])}<small>/bulan</small></strong><div class="progress"><i style="width:<?=$progress?>%"></i></div><div class="progress-meta"><span><?=e($ins['paid_months'])?> dari <?=e($ins['total_months'])?> bulan</span><b><?=number_format($progress,0)?>%</b></div><p class="subline">Jatuh tempo tanggal <?=e($ins['due_day'])?> · Sisa <?=max(0,(int)$ins['total_months']-(int)$ins['paid_months'])?> bulan</p>
          <?php if($ins['status']==='active'): ?><form method="post" class="inline-form" onsubmit="return confirm('Catat pembayaran cicilan periode ini?')"><?=csrf_field()?><input type="hidden" name="action" value="pay_installment"><input type="hidden" name="id" value="<?=$ins['id']?>"><input type="hidden" name="_back" value="index.php?page=installments"><input type="month" name="period_month" value="<?=$month?>" required><input type="date" name="paid_at" value="<?=$today?>" required><button class="button secondary">＋ Catat pembayaran</button></form><?php endif; ?>
        </div>
      <?php endforeach; ?></div><?php endif; ?>
      </article>
    </section>

  <?php elseif($page==='savings'): ?>
    <section class="page-intro"><h2>Setiap tujuan dimulai dari satu setoran.</h2><p>Buat target, tentukan tenggat, lalu pantau progresnya.</p></section>
    <section class="grid form-layout">
      <article class="panel form-panel"><div class="panel-head"><div><h3>Buat target tabungan</h3><p>Apa yang ingin kamu capai?</p></div></div>
        <form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="save_goal"><input type="hidden" name="_back" value="index.php?page=savings">
          <label>Nama target<input name="name" maxlength="160" placeholder="Contoh: Dana darurat" required></label><label>Target nominal (Rp)<input type="number" name="target_amount" min="1" step="1" required></label><label>Target tanggal <small>Opsional</small><input type="date" name="target_date" min="<?=$today?>"></label><label>Catatan <small>Opsional</small><textarea name="notes" rows="3"></textarea></label><button class="button primary full">Buat target tabungan</button>
        </form>
      </article>
      <article class="panel"><div class="panel-head"><div><h3>Target tabunganmu</h3><p>Progres dan setoran terkumpul</p></div></div>
      <?php if(!$goals): ?><div class="empty"><b>Belum ada target tabungan</b><p>Buat target pertamamu untuk mulai membangun kebiasaan menabung.</p></div><?php else: ?><div class="cards-list">
      <?php foreach($goals as $goal): $pct=min(100,((float)$goal['saved']/(float)$goal['target_amount'])*100); ?>
        <div class="item-card"><div class="item-head"><div><small>TARGET TABUNGAN</small><h4><?=e($goal['name'])?></h4></div><span class="status <?=$goal['status']?>"><?=$goal['status']==='completed'?'Tercapai':'Aktif'?></span></div>
          <div class="goal-numbers"><strong><?=rupiah($goal['saved'])?></strong><span>dari <?=rupiah($goal['target_amount'])?></span></div><div class="progress"><i style="width:<?=$pct?>%"></i></div><div class="progress-meta"><span><?=number_format($pct,1)?>% terkumpul</span><b><?=rupiah(max(0,(float)$goal['target_amount']-(float)$goal['saved']))?> lagi</b></div>
          <?php if($goal['target_date']): ?><p class="subline">Target: <?=date_id($goal['target_date'])?></p><?php endif; ?>
          <?php if($goal['status']==='active'): ?><form method="post" class="inline-form"><?=csrf_field()?><input type="hidden" name="action" value="contribute_goal"><input type="hidden" name="id" value="<?=$goal['id']?>"><input type="hidden" name="_back" value="index.php?page=savings"><input type="number" name="amount" min="1" step="1" placeholder="Nominal setoran (Rp)" required><input type="date" name="contributed_at" value="<?=$today?>" required><input name="note" maxlength="255" placeholder="Catatan (opsional)"><button class="button secondary">＋ Setor</button></form><?php endif; ?>
        </div>
      <?php endforeach; ?></div><?php endif; ?>
      </article>
    </section>

  <?php elseif($page==='journal'): ?>
    <section class="page-intro"><h2>Catat cerita di balik angka.</h2><p>Tulis keputusan, kebiasaan, hal yang disyukuri, dan pelajaran tentang uang.</p></section>
    <section class="grid form-layout">
      <article class="panel form-panel"><div class="panel-head"><div><h3><?=$editJournal?'Ubah catatan':'Tulis jurnal hari ini'?></h3><p>Tidak harus panjang. Yang penting jujur.</p></div></div>
        <form method="post" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="save_journal"><input type="hidden" name="id" value="<?=e($editJournal['id']??'')?>"><input type="hidden" name="_back" value="index.php?page=journal">
          <label>Tanggal<input type="date" name="entry_date" value="<?=e($editJournal['entry_date']??$today)?>" required></label><label>Judul catatan<input name="title" maxlength="180" value="<?=e($editJournal['title']??'')?>" placeholder="Contoh: Belajar lebih sadar saat belanja" required></label>
          <label>Suasana hati <small>Opsional</small><select name="mood"><option value="">Pilih suasana</option><?php foreach(['Tenang','Bersyukur','Termotivasi','Cemas','Menyesal','Bangga','Biasa saja'] as $mood): ?><option <?=($editJournal['mood']??'')===$mood?'selected':''?>><?=e($mood)?></option><?php endforeach; ?></select></label>
          <label>Ceritakan harimu<textarea name="content" rows="8" placeholder="Apa yang terjadi dengan keuanganmu hari ini?" required><?=e($editJournal['content']??'')?></textarea></label><button class="button primary full">Simpan jurnal</button><?php if($editJournal): ?><a class="button secondary full" href="index.php?page=journal">Batal mengubah</a><?php endif; ?>
        </form>
      </article>
      <article class="panel"><div class="panel-head"><div><h3>Catatan perjalananmu</h3><p><?=count($journal)?> entri terakhir</p></div></div>
        <?php if(!$journal): ?><div class="empty"><b>Halaman pertama masih kosong</b><p>Jurnalmu akan menjadi rekam jejak perjalanan keuangan.</p></div><?php else: ?><div class="journal-list"><?php foreach($journal as $entry): ?><article class="journal-entry"><div class="journal-date"><?=date('d',strtotime($entry['entry_date']))?><small><?=date('M Y',strtotime($entry['entry_date']))?></small></div><div class="journal-text"><div class="journal-title"><b><?=e($entry['title'])?></b><span><a href="index.php?page=journal&edit=<?=$entry['id']?>">Ubah</a><form method="post" onsubmit="return confirm('Hapus catatan ini?')"><?=csrf_field()?><input type="hidden" name="action" value="delete_journal"><input type="hidden" name="id" value="<?=$entry['id']?>"><input type="hidden" name="_back" value="index.php?page=journal"><button>Hapus</button></form></span></div><?php if($entry['mood']): ?><small class="mood"><?=e($entry['mood'])?></small><?php endif; ?><p><?=nl2br(e($entry['content']))?></p></div></article><?php endforeach; ?></div><?php endif; ?>
      </article>
    </section>

  <?php elseif($page==='settings'): ?>
    <section class="page-intro"><h2>Atur titik awal perjalananmu.</h2><p>Saldo awal akan dihitung sebagai dasar saldo berjalan.</p></section>
    <article class="panel settings-panel"><div class="panel-head"><div><h3>Profil & saldo awal</h3><p>Data ini hanya digunakan di akun RuangArus.</p></div></div>
      <form method="post" class="form-stack narrow"><?=csrf_field()?><input type="hidden" name="action" value="save_settings"><input type="hidden" name="_back" value="index.php?page=settings">
        <label>Nama tampilan<input name="name" maxlength="120" value="<?=e($settings['name'])?>" required></label><label>Email akun<input value="<?=e($settings['email'])?>" disabled><small>Email login belum dapat diubah dari aplikasi.</small></label><label>Saldo awal (Rp)<input type="number" name="opening_balance" min="0" step="1" value="<?=e($settings['opening_balance'])?>" required><small>Masukkan total saldo yang sudah kamu miliki sebelum mulai mencatat transaksi.</small></label><button class="button primary">Simpan pengaturan</button>
      </form>
      <div class="security-note"><b>🔒 Jaga keamanan akunmu</b><p>Gunakan password unik, aktifkan HTTPS, dan lakukan backup database berkala. Jangan simpan kredensial atau data transaksi asli di GitHub.</p></div>
    </article>
  <?php endif; ?>
  <footer class="footer"><span>RuangArus · Catat dengan sadar, rencanakan dengan tenang.</span><span>Zona waktu Asia/Jakarta</span></footer>
</main>
</div>
<script src="assets/app.js?v=2" defer></script>
</body></html>
