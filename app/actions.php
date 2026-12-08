<?php
declare(strict_types=1);
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
verify_csrf();
$userId = (int)current_user()['id'];
$action = (string)($_POST['action'] ?? '');

try {
    switch ($action) {
        case 'save_transaction': {
            $id = (int)($_POST['id'] ?? 0);
            $type = (string)($_POST['type'] ?? '');
            if (!in_array($type, ['income', 'expense'], true)) throw new InvalidArgumentException('Jenis transaksi tidak valid.');
            $category = trim((string)($_POST['category'] ?? ''));
            if ($category === '' || mb_strlen($category) > 100) throw new InvalidArgumentException('Kategori wajib diisi (maksimal 100 karakter).');
            $amount = valid_amount($_POST['amount'] ?? 0);
            $date = valid_date((string)($_POST['transaction_date'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ($id > 0) {
                $exists = $pdo->prepare("SELECT id FROM transactions WHERE id=? AND user_id=? AND source_type='manual'");
                $exists->execute([$id, $userId]);
                if (!$exists->fetchColumn()) throw new RuntimeException('Transaksi tidak ditemukan atau dikelola oleh fitur lain.');
                $stmt = $pdo->prepare("UPDATE transactions SET type=?, category=?, amount=?, transaction_date=?, notes=? WHERE id=? AND user_id=? AND source_type='manual'");
                $stmt->execute([$type, $category, $amount, $date, $notes, $id, $userId]);
                flash('success', 'Transaksi berhasil diperbarui.');
            } else {
                $stmt = $pdo->prepare("INSERT INTO transactions (user_id,type,category,amount,transaction_date,notes,source_type) VALUES (?,?,?,?,?,?,'manual')");
                $stmt->execute([$userId, $type, $category, $amount, $date, $notes]);
                flash('success', 'Transaksi berhasil ditambahkan.');
            }
            redirect('index.php?page=transactions');
        }
        case 'delete_transaction': {
            $stmt = $pdo->prepare("DELETE FROM transactions WHERE id=? AND user_id=? AND source_type='manual'");
            $stmt->execute([(int)($_POST['id'] ?? 0), $userId]);
            flash('success', $stmt->rowCount() ? 'Transaksi dihapus.' : 'Transaksi tidak dapat dihapus.');
            redirect('index.php?page=transactions');
        }
        case 'save_installment': {
            $name = trim((string)($_POST['name'] ?? ''));
            $provider = trim((string)($_POST['provider'] ?? ''));
            $monthly = valid_amount($_POST['monthly_amount'] ?? 0);
            $months = filter_var($_POST['total_months'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>600]]);
            $day = filter_var($_POST['due_day'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>31]]);
            $start = valid_date((string)($_POST['start_date'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ($name === '' || mb_strlen($name) > 160 || !$months || !$day) throw new InvalidArgumentException('Lengkapi nama cicilan, jumlah bulan, dan tanggal jatuh tempo.');
            $stmt = $pdo->prepare("INSERT INTO installments (user_id,name,provider,monthly_amount,total_months,due_day,start_date,notes) VALUES (?,?,?,?,?,?,?,?)");
            $stmt->execute([$userId,$name,$provider,$monthly,$months,$day,$start,$notes]);
            flash('success','Cicilan berhasil ditambahkan.'); redirect('index.php?page=installments');
        }
        case 'pay_installment': {
            $id = (int)($_POST['id'] ?? 0);
            $period = (string)($_POST['period_month'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) throw new InvalidArgumentException('Periode pembayaran tidak valid.');
            $paidAt = valid_date((string)($_POST['paid_at'] ?? date('Y-m-d')));
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT * FROM installments WHERE id=? AND user_id=? FOR UPDATE");
            $stmt->execute([$id,$userId]); $installment = $stmt->fetch();
            if (!$installment || $installment['status'] !== 'active') throw new RuntimeException('Cicilan tidak ditemukan atau sudah selesai.');
            if ((int)$installment['paid_months'] >= (int)$installment['total_months']) throw new RuntimeException('Semua cicilan sudah lunas.');
            $check = $pdo->prepare('SELECT id FROM installment_payments WHERE installment_id=? AND period_month=?');
            $check->execute([$id,$period]); if ($check->fetch()) throw new RuntimeException('Pembayaran untuk periode ini sudah dicatat.');
            $amount = (float)$installment['monthly_amount'];
            $note = 'Pembayaran ' . $installment['name'] . ' · ' . month_label($period);
            $tx = $pdo->prepare("INSERT INTO transactions (user_id,type,category,amount,transaction_date,notes,source_type,source_id) VALUES (?,'expense','Cicilan',?,?,?,'installment_payment',?)");
            $tx->execute([$userId,$amount,$paidAt,$note,$id]); $transactionId = (int)$pdo->lastInsertId();
            $pay = $pdo->prepare('INSERT INTO installment_payments (installment_id,user_id,period_month,amount,paid_at,transaction_id) VALUES (?,?,?,?,?,?)');
            $pay->execute([$id,$userId,$period,$amount,$paidAt,$transactionId]);
            $newPaid = (int)$installment['paid_months'] + 1;
            $status = $newPaid >= (int)$installment['total_months'] ? 'completed' : 'active';
            $upd = $pdo->prepare('UPDATE installments SET paid_months=?, status=? WHERE id=? AND user_id=?');
            $upd->execute([$newPaid,$status,$id,$userId]);
            $pdo->commit(); flash('success','Pembayaran cicilan dicatat dan otomatis masuk ke pengeluaran.'); redirect('index.php?page=installments');
        }
        case 'save_goal': {
            $name = trim((string)($_POST['name'] ?? ''));
            $target = valid_amount($_POST['target_amount'] ?? 0);
            $targetDate = trim((string)($_POST['target_date'] ?? ''));
            $targetDate = $targetDate === '' ? null : valid_date($targetDate);
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ($name === '' || mb_strlen($name) > 160) throw new InvalidArgumentException('Nama target tabungan wajib diisi.');
            $stmt = $pdo->prepare('INSERT INTO savings_goals (user_id,name,target_amount,target_date,notes) VALUES (?,?,?,?,?)');
            $stmt->execute([$userId,$name,$target,$targetDate,$notes]);
            flash('success','Target tabungan berhasil dibuat.'); redirect('index.php?page=savings');
        }
        case 'contribute_goal': {
            $id = (int)($_POST['id'] ?? 0); $amount = valid_amount($_POST['amount'] ?? 0);
            $date = valid_date((string)($_POST['contributed_at'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? ''));
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM savings_goals WHERE id=? AND user_id=? FOR UPDATE');
            $stmt->execute([$id,$userId]); $goal = $stmt->fetch();
            if (!$goal || $goal['status'] !== 'active') throw new RuntimeException('Target tabungan tidak ditemukan atau sudah tercapai.');
            $txNote = 'Setoran tabungan: ' . $goal['name'] . ($note ? ' · '.$note : '');
            $tx = $pdo->prepare("INSERT INTO transactions (user_id,type,category,amount,transaction_date,notes,source_type,source_id) VALUES (?,'saving','Tabungan',?,?,?,'savings_contribution',?)");
            $tx->execute([$userId,$amount,$date,$txNote,$id]); $transactionId = (int)$pdo->lastInsertId();
            $con = $pdo->prepare('INSERT INTO savings_contributions (goal_id,user_id,amount,contributed_at,note,transaction_id) VALUES (?,?,?,?,?,?)');
            $con->execute([$id,$userId,$amount,$date,$note,$transactionId]);
            $sum = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM savings_contributions WHERE goal_id=?');
            $sum->execute([$id]); $saved = (float)$sum->fetchColumn();
            if ($saved >= (float)$goal['target_amount']) { $done = $pdo->prepare("UPDATE savings_goals SET status='completed' WHERE id=? AND user_id=?"); $done->execute([$id,$userId]); }
            $pdo->commit(); flash('success','Setoran tabungan dicatat dan saldo tabungan diperbarui.'); redirect('index.php?page=savings');
        }
        case 'save_journal': {
            $id = (int)($_POST['id'] ?? 0); $date = valid_date((string)($_POST['entry_date'] ?? date('Y-m-d')));
            $title = trim((string)($_POST['title'] ?? '')); $mood = trim((string)($_POST['mood'] ?? ''));
            $content = trim((string)($_POST['content'] ?? ''));
            if ($title === '' || mb_strlen($title) > 180 || $content === '') throw new InvalidArgumentException('Judul dan isi jurnal wajib diisi.');
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE journal_entries SET entry_date=?,title=?,mood=?,content=? WHERE id=? AND user_id=?');
                $stmt->execute([$date,$title,$mood,$content,$id,$userId]);
                flash('success','Catatan jurnal diperbarui.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO journal_entries (user_id,entry_date,title,mood,content) VALUES (?,?,?,?,?)');
                $stmt->execute([$userId,$date,$title,$mood,$content]); flash('success','Catatan jurnal disimpan.');
            }
            redirect('index.php?page=journal');
        }
        case 'delete_journal': {
            $stmt = $pdo->prepare('DELETE FROM journal_entries WHERE id=? AND user_id=?');
            $stmt->execute([(int)($_POST['id'] ?? 0),$userId]); flash('success','Catatan jurnal dihapus.'); redirect('index.php?page=journal');
        }
        case 'save_settings': {
            $name = trim((string)($_POST['name'] ?? ''));
            $opening = (float)($_POST['opening_balance'] ?? 0);
            if ($name === '' || mb_strlen($name) > 120 || !is_finite($opening) || $opening < 0 || $opening > 9999999999999) throw new InvalidArgumentException('Nama atau saldo awal tidak valid.');
            $stmt = $pdo->prepare('UPDATE users SET name=?, opening_balance=? WHERE id=?'); $stmt->execute([$name,$opening,$userId]);
            $_SESSION['user']['name'] = $name; flash('success','Pengaturan berhasil disimpan.'); redirect('index.php?page=settings');
        }
        default: throw new InvalidArgumentException('Permintaan tidak dikenali.');
    }
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('RuangArus action error: ' . $exception->getMessage());
    flash('error', $exception instanceof PDOException && $exception->getCode() === '23000' ? 'Data untuk periode tersebut sudah tercatat.' : $exception->getMessage());
    $back = (string)($_POST['_back'] ?? 'index.php');
    if (!preg_match('/^index\.php(?:\?[a-zA-Z0-9_=&%-]*)?$/', $back)) $back = 'index.php';
    redirect($back);
}
