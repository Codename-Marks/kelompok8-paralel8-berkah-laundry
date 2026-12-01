<?php
require 'koneksi.php';

function kembali($tab, $msg, $err = false) {
    header('Location: index.php?tab=' . $tab . '&' . ($err ? 'err' : 'msg') . '=' . urlencode($msg));
    exit;
}
function ada($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return (bool)$s->fetch(); }
function sudahBayar($pdo, $id) { return ada($pdo, 'SELECT 1 FROM pembayaran WHERE orderid = ?', [$id]); }
function sudahRekap($pdo, $id) { return ada($pdo, 'SELECT 1 FROM pembayaran WHERE orderid = ? AND is_rekap', [$id]); }
function cekQty($raw, $jenis) {
    $raw = trim(str_replace(',', '.', (string)$raw));
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $raw))
        kembali('pesan', 'Berat/jumlah harus berupa angka positif (tidak boleh negatif atau berisi huruf).', true);
    $q = (float)$raw;
    if ($q <= 0)   kembali('pesan', 'Berat/jumlah harus lebih dari 0.', true);
    if ($q > 1000) kembali('pesan', 'Berat/jumlah terlalu besar (maks 1000).', true);
    if ($jenis === 'Satuan' && floor($q) != $q) kembali('pesan', 'Jumlah item (pcs) harus bilangan bulat.', true);
    return $q;
}
function cariLayanan($pdo, $jenis, $cepat) {
    $st = $pdo->prepare('SELECT layananid, harga, estimasiwaktu FROM layanan WHERE namalayanan = ? AND kategorikecepatan = ?');
    $st->execute([$jenis, $cepat]);
    $l = $st->fetch();
    if (!$l) kembali('pesan', 'Layanan/kecepatan tidak ditemukan.', true);
    return $l;
}
function buatOrder($pdo, $cid, $alamat, $lay, $qty) {
    global $CABANG_ID;
    $total = round($lay['harga'] * $qty);
    $st = $pdo->prepare("INSERT INTO orders (tanggalmasuk, tanggaltarget, statusorder, metodepengambilan, alamattantar, totalharga, customer_id, cabangid)
        VALUES (CURRENT_DATE, CURRENT_DATE + CAST(? AS INTEGER), 'Belum Diproses', 'Antar-Jemput', ?, ?, ?, ?) RETURNING orderid");
    $st->execute([$lay['estimasiwaktu'], $alamat, $total, $cid, $CABANG_ID]);
    $id = $st->fetchColumn();
    $pdo->prepare('INSERT INTO item_cucian (orderid, nourutitem, layananid, berat, hargaitem) VALUES (?, 1, ?, ?, ?)')
        ->execute([$id, $lay['layananid'], $qty, $total]);
    return $id;
}
function dataCustomer() {
    $nama = trim($_POST['nama'] ?? '');
    $wa = preg_replace('/\D/', '', $_POST['no_wa'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    return [$nama, $wa, $alamat];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') kembali('pesan', 'Permintaan tidak valid.', true);

$aksi = $_POST['aksi'] ?? '';
$tab  = in_array($_POST['tab'] ?? '', ['pesan', 'proses', 'bayar', 'customer', 'rekap'], true) ? $_POST['tab'] : 'pesan';

try {
    if ($aksi === 'tambah_baru') {
        [$nama, $wa, $alamat] = dataCustomer();
        if ($nama === '' || mb_strlen($nama) > 100 || strlen($wa) < 9 || strlen($wa) > 20 || $alamat === '')
            kembali('pesan', 'Nama, No. WA (9-20 digit), dan alamat wajib diisi dengan benar.', true);
        $jenis = $_POST['layanan'] ?? '';
        $qty = cekQty($_POST['jumlah'] ?? '', $jenis);
        $lay = cariLayanan($pdo, $jenis, $_POST['kecepatan'] ?? '');

        $pdo->beginTransaction();
        $st = $pdo->prepare('INSERT INTO customer (nama, no_wa, alamat) VALUES (?,?,?) ON CONFLICT (no_wa) DO NOTHING RETURNING customer_id');
        $st->execute([$nama, $wa, $alamat]);
        $cid = $st->fetchColumn();
        if (!$cid) {
            $pdo->rollBack();
            $x = $pdo->prepare('SELECT customer_id FROM customer WHERE no_wa = ?');
            $x->execute([$wa]);
            kembali('pesan', 'No. WA sudah terdaftar sebagai ' . kodeC($x->fetchColumn()) . '. Gunakan mode Pelanggan Langganan.', true);
        }
        $id = buatOrder($pdo, $cid, $alamat, $lay, $qty);
        $pdo->commit();
        kembali('pesan', "Pesanan $id dibuat untuk customer baru " . kodeC($cid) . '.');
    }
    if ($aksi === 'tambah_langganan') {
        if (!preg_match('/CUST-(\d+)/i', $_POST['customer'] ?? '', $m)) kembali('pesan', 'Pilih customer dari daftar.', true);
        $st = $pdo->prepare('SELECT customer_id, alamat FROM customer WHERE customer_id = ?');
        $st->execute([(int)$m[1]]);
        $c = $st->fetch();
        if (!$c) kembali('pesan', 'Customer tidak ditemukan.', true);
        $jenis = $_POST['layanan'] ?? '';
        $qty = cekQty($_POST['jumlah'] ?? '', $jenis);
        $lay = cariLayanan($pdo, $jenis, $_POST['kecepatan'] ?? '');

        $pdo->beginTransaction();
        $id = buatOrder($pdo, $c['customer_id'], $c['alamat'], $lay, $qty);
        $pdo->commit();
        kembali('pesan', "Pesanan $id dibuat untuk " . kodeC($c['customer_id']) . '.');
    }
    if ($aksi === 'ubah') {
        $id = trim($_POST['order_id'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        if ($alamat === '') kembali('pesan', 'Alamat wajib diisi.', true);
        $jenis = $_POST['layanan'] ?? '';
        $qty = cekQty($_POST['jumlah'] ?? '', $jenis);
        $lay = cariLayanan($pdo, $jenis, $_POST['kecepatan'] ?? '');
        if (sudahBayar($pdo, $id)) kembali('pesan', 'Pesanan yang sudah terbayar tidak bisa diedit.', true);
        $total = round($lay['harga'] * $qty);

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE orders SET alamattantar = ?, totalharga = ?, tanggaltarget = tanggalmasuk + CAST(? AS INTEGER) WHERE orderid = ?')
            ->execute([$alamat, $total, $lay['estimasiwaktu'], $id]);
        $pdo->prepare('UPDATE item_cucian SET layananid = ?, berat = ?, hargaitem = ? WHERE orderid = ? AND nourutitem = 1')
            ->execute([$lay['layananid'], $qty, $total, $id]);
        $pdo->commit();
        kembali('pesan', "Pesanan $id diperbarui.");
    }
    if ($aksi === 'hapus') {
        $id = trim($_POST['order_id'] ?? '');
        if (sudahRekap($pdo, $id)) kembali($tab, 'Pesanan ini sudah masuk rekap pemasukan, tidak bisa dihapus.', true);
        $pdo->beginTransaction();
        foreach (['pembayaran', 'penugasan_order', 'item_cucian'] as $t)
            $pdo->prepare("DELETE FROM $t WHERE orderid = ?")->execute([$id]);
        $pdo->prepare('DELETE FROM orders WHERE orderid = ?')->execute([$id]);
        $pdo->commit();
        kembali($tab, "Pesanan $id dihapus.");
    }
    if ($aksi === 'set_status') {
        $id = trim($_POST['order_id'] ?? '');
        $status = $_POST['status'] ?? '';
        if (!in_array($status, ['Belum Diproses', 'Dicuci', 'Disetrika', 'Selesai'], true)) kembali('proses', 'Status tidak valid.', true);
        if ($status !== 'Selesai' && sudahBayar($pdo, $id)) kembali('proses', 'Pesanan sudah terbayar, status tidak bisa dimundurkan.', true);
        $pdo->prepare('UPDATE orders SET statusorder = ? WHERE orderid = ?')->execute([$status, $id]);
        kembali('proses', "$id diubah menjadi \"$status\".");
    }
    if ($aksi === 'set_bayar') {
        $id = trim($_POST['order_id'] ?? '');
        $status = $_POST['status'] ?? '';
        $metode = in_array($_POST['metode'] ?? '', ['Tunai', 'Transfer'], true) ? $_POST['metode'] : 'Tunai';
        if ($status === 'Sudah Terbayar') {
            $pdo->prepare("INSERT INTO pembayaran (orderid, metodebayar, tanggalbayar, jumlahbayar, is_rekap)
                           SELECT orderid, ?, NOW(), totalharga, FALSE FROM orders WHERE orderid = ? AND statusorder = 'Selesai'
                           ON CONFLICT (orderid) DO UPDATE SET metodebayar = EXCLUDED.metodebayar WHERE pembayaran.is_rekap = FALSE")->execute([$metode, $id]);
        } elseif ($status === 'Belum Dibayar') {
            if (sudahRekap($pdo, $id)) kembali('bayar', 'Pembayaran ini sudah masuk rekap, tidak bisa dibatalkan.', true);
            $pdo->prepare('DELETE FROM pembayaran WHERE orderid = ?')->execute([$id]);
        } else kembali('bayar', 'Status tidak valid.', true);
        kembali('bayar', "$id ditandai \"$status\".");
    }
    if ($aksi === 'customer_tambah' || $aksi === 'customer_ubah') {
        [$nama, $wa, $alamat] = dataCustomer();
        if ($nama === '' || mb_strlen($nama) > 100 || strlen($wa) < 9 || strlen($wa) > 20 || $alamat === '')
            kembali('customer', 'Nama, No. WA (9-20 digit), dan alamat wajib diisi dengan benar.', true);
        if ($aksi === 'customer_tambah') {
            $st = $pdo->prepare('INSERT INTO customer (nama, no_wa, alamat) VALUES (?,?,?) RETURNING customer_id');
            $st->execute([$nama, $wa, $alamat]);
            kembali('customer', 'Customer ' . kodeC($st->fetchColumn()) . ' ditambahkan.');
        }
        $cid = (int)($_POST['customer_id'] ?? 0);
        $pdo->prepare('UPDATE customer SET nama = ?, no_wa = ?, alamat = ? WHERE customer_id = ?')->execute([$nama, $wa, $alamat, $cid]);
        kembali('customer', 'Customer ' . kodeC($cid) . ' diperbarui.');
    }
    if ($aksi === 'customer_hapus') {
        $cid = (int)($_POST['customer_id'] ?? 0);
        if (ada($pdo, 'SELECT 1 FROM orders WHERE customer_id = ?', [$cid]))
            kembali('customer', 'Customer masih memiliki pesanan, tidak bisa dihapus.', true);
        $pdo->prepare('DELETE FROM customer WHERE customer_id = ?')->execute([$cid]);
        kembali('customer', 'Customer ' . kodeC($cid) . ' dihapus.');
    }
    if ($aksi === 'rekap') {
        $m = $_POST['mulai'] ?? ''; $s = $_POST['selesai'] ?? '';
        $dm = DateTime::createFromFormat('Y-m-d', $m); $ds = DateTime::createFromFormat('Y-m-d', $s);
        if (!$dm || $dm->format('Y-m-d') !== $m || !$ds || $ds->format('Y-m-d') !== $s) kembali('rekap', 'Tanggal tidak valid.', true);
        if ($s < $m) kembali('rekap', 'Tanggal "Sampai" tidak boleh lebih awal dari "Dari".', true);

        $pdo->beginTransaction();
        $st = $pdo->prepare('UPDATE pembayaran SET is_rekap = TRUE
                             WHERE is_rekap = FALSE AND tanggalbayar::date BETWEEN CAST(? AS DATE) AND CAST(? AS DATE)
                             RETURNING jumlahbayar');
        $st->execute([$m, $s]);
        $rows = $st->fetchAll(PDO::FETCH_COLUMN);
        if (!$rows) { $pdo->rollBack(); kembali('rekap', 'Tidak ada pemasukan yang belum direkap pada rentang tanggal itu.', true); }
        $total = array_sum($rows);
        $pdo->prepare('INSERT INTO akumulasi_pemasukan (tanggal_mulai, tanggal_selesai, total_akumulasi) VALUES (?,?,?)')->execute([$m, $s, $total]);
        $pdo->commit();
        kembali('rekap', 'Rekap tersimpan: ' . rp($total) . ' dari ' . count($rows) . ' transaksi.');
    }

    kembali('pesan', 'Aksi tidak dikenal.', true);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $c = $ex instanceof PDOException ? $ex->getCode() : '';
    if ($c === '23505') $pesan = 'No. WA sudah dipakai customer lain.';
    elseif ($c === '23514') $pesan = 'Data melanggar aturan database (nilai harus positif).';
    else $pesan = 'Terjadi kesalahan: ' . $ex->getMessage();
    kembali($tab, $pesan, true);
}