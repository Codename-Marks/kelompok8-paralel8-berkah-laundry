<?php
require 'koneksi.php';

$tab = $_GET['tab'] ?? 'pesan';
if (!in_array($tab, ['pesan', 'proses', 'bayar', 'customer', 'rekap'], true)) $tab = 'pesan';
$pemasukan = $pdo->query('SELECT COALESCE(SUM(jumlahbayar),0) FROM pembayaran WHERE is_rekap = FALSE')->fetchColumn();

function fmtQty($v, $jenis) {
    return $jenis === 'Satuan' ? (string)(int)$v : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
}
function fieldLayanan($tarif, $e = null) { ?>
  <div><label>Nama Layanan</label>
    <select name="layanan"><?php foreach (['Kiloan', 'Satuan'] as $j): ?>
      <option <?= ($e['nama_layanan'] ?? '') === $j ? 'selected' : '' ?>><?= $j ?></option><?php endforeach; ?>
    </select></div>
  <div><label>Kecepatan</label>
    <select name="kecepatan"><?php foreach ($tarif as $k => $h): ?>
      <option value="<?= e($k) ?>" data-harga="<?= (int)$h ?>" <?= ($e['kategori_kecepatan'] ?? '') === $k ? 'selected' : '' ?>><?= e($k) ?> - <?= rp($h) ?></option><?php endforeach; ?>
    </select></div>
  <div><label class="lbl-qty">Berat (kg)</label>
    <input type="number" name="jumlah" min="0.1" step="0.1" required value="<?= e($e ? fmtQty($e['berat_atau_jumlah'], $e['nama_layanan']) : 1) ?>"></div>
<?php }

$kolom = "o.orderid AS order_id, COALESCE(c.nama, p.nama) AS nama, COALESCE(c.no_wa, p.nowa) AS no_wa,
          COALESCE('CUST-' || lpad(c.customer_id::text, 3, '0'), '-') AS kode_customer,
          l.namalayanan AS nama_layanan, l.kategorikecepatan AS kategori_kecepatan, i.berat AS berat_atau_jumlah,
          o.alamattantar AS alamat_antar, o.totalharga AS total_harga, o.statusorder AS status_order";
$dari  = "FROM orders o
          LEFT JOIN customer c ON c.customer_id = o.customer_id
          LEFT JOIN pelanggan p ON p.pelangganid = o.pelangganid
          JOIN item_cucian i ON i.orderid = o.orderid AND i.nourutitem = 1
          JOIN layanan l ON l.layananid = i.layananid ";

$tarif = $pdo->query("SELECT kategorikecepatan, MIN(harga) FROM layanan WHERE namalayanan IN ('Kiloan','Satuan')
                      GROUP BY kategorikecepatan ORDER BY 1")->fetchAll(PDO::FETCH_KEY_PAIR);
$statusProses = ['Belum Diproses', 'Dicuci', 'Disetrika', 'Selesai'];
$edit = $editC = null; $daftar = $customers = $riwayat = []; $minTgl = date('Y-m-d');

if ($tab === 'pesan') {
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare("SELECT $kolom $dari WHERE o.orderid = ?");
        $st->execute([$_GET['edit']]);
        $edit = $st->fetch() ?: null;
    }
    $daftar = $pdo->query("SELECT $kolom $dari ORDER BY o.orderid DESC")->fetchAll();
    $customers = $pdo->query('SELECT customer_id, nama, no_wa FROM customer ORDER BY nama')->fetchAll();
} elseif ($tab === 'proses') {
    $daftar = $pdo->query("SELECT $kolom $dari ORDER BY o.orderid DESC")->fetchAll();
} elseif ($tab === 'bayar') {
    $daftar = $pdo->query("SELECT o.orderid AS order_id, COALESCE(c.nama, p.nama) AS nama, o.alamattantar AS alamat_antar,
            o.totalharga AS jumlah_bayar, pb.is_rekap, pb.metodebayar,
            CASE WHEN pb.pembayaranid IS NULL THEN 'Belum Dibayar' ELSE 'Sudah Terbayar' END AS status_bayar
        FROM orders o LEFT JOIN customer c ON c.customer_id = o.customer_id
        LEFT JOIN pelanggan p ON p.pelangganid = o.pelangganid
        LEFT JOIN pembayaran pb ON pb.orderid = o.orderid
        WHERE o.statusorder = 'Selesai'
        ORDER BY (pb.pembayaranid IS NOT NULL), o.orderid DESC")->fetchAll();
} elseif ($tab === 'customer') {
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM customer WHERE customer_id = ?');
        $st->execute([(int)$_GET['edit']]);
        $editC = $st->fetch() ?: null;
    }
    $customers = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.customer_id) AS jml
                              FROM customer c ORDER BY c.customer_id')->fetchAll();
} else {
    $riwayat = $pdo->query('SELECT * FROM akumulasi_pemasukan ORDER BY rekap_id DESC')->fetchAll();
    $minTgl = $pdo->query('SELECT MIN(tanggalbayar)::date FROM pembayaran WHERE is_rekap = FALSE')->fetchColumn() ?: date('Y-m-d');
}
function tgl($d) { return date('d/m/Y', strtotime($d)); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Berkah Laundry</title>
<style>
  :root { --biru:#2563EB; --biru-tua:#1D4ED8; --pink:#EC4899; --pink-muda:#FCE7F3; --bg:#F8FAFC; --garis:#E2E8F0; --teks:#0F172A; --abu:#64748B; }
  * { box-sizing:border-box; }
  body { margin:0; font-family:'Segoe UI',system-ui,sans-serif; background:var(--bg); color:var(--teks); }
  header { background:#fff; border-bottom:3px solid var(--biru); padding:16px 28px; display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap; }
  header h1 { margin:0; font-size:24px; color:var(--biru); }
  header small { color:var(--abu); }
  a.pemasukan { background:var(--biru); color:#fff; border-radius:12px; padding:10px 20px; text-align:right; text-decoration:none; border:2px solid transparent; }
  a.pemasukan:hover { background:var(--biru-tua); border-color:var(--pink); }
  .pemasukan span { display:block; font-size:12px; opacity:.85; }
  .pemasukan b { font-size:22px; }
  nav { display:flex; gap:6px; padding:16px 28px 0; border-bottom:1px solid var(--garis); background:#fff; flex-wrap:wrap; }
  nav a { padding:10px 20px; text-decoration:none; color:var(--abu); font-weight:600; border-bottom:3px solid transparent; }
  nav a.aktif { color:var(--biru); border-bottom-color:var(--pink); }
  main { max-width:1150px; margin:24px auto; padding:0 20px; }
  .kartu { background:#fff; border:1px solid var(--garis); border-radius:12px; padding:20px; margin-bottom:24px; }
  .kartu h2 { margin:0 0 14px; font-size:17px; color:var(--biru); }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; }
  label { display:block; font-size:13px; font-weight:600; margin-bottom:4px; color:var(--abu); }
  input, select, textarea { width:100%; padding:9px 10px; border:1px solid var(--garis); border-radius:8px; font:inherit; background:#fff; }
  input[readonly] { background:var(--bg); color:var(--abu); }
  input:focus, select:focus, textarea:focus { outline:2px solid var(--biru); border-color:var(--biru); }
  .btn { display:inline-block; border:0; border-radius:8px; padding:9px 18px; font:inherit; font-weight:600; cursor:pointer; text-decoration:none; background:var(--biru); color:#fff; }
  .btn:hover { background:var(--biru-tua); }
  .btn.pink { background:var(--pink); } .btn.pink:hover { background:#DB2777; }
  .btn.garis { background:#fff; color:var(--biru); border:1px solid var(--biru); }
  .btn.kecil { padding:5px 12px; font-size:13px; }
  .mode { display:flex; gap:8px; margin-bottom:16px; }
  .mode button { flex:1; padding:10px; border:1px solid var(--garis); background:#fff; border-radius:8px; font:inherit; font-weight:600; color:var(--abu); cursor:pointer; }
  .mode button.aktif { background:var(--pink-muda); border-color:var(--pink); color:#BE185D; }
  .total { margin-top:14px; font-weight:700; color:var(--biru); }
  table { width:100%; border-collapse:collapse; font-size:14px; }
  th { text-align:left; background:var(--bg); color:var(--abu); font-size:12px; text-transform:uppercase; padding:10px; }
  td { padding:10px; border-top:1px solid var(--garis); vertical-align:middle; }
  .badge { background:var(--pink-muda); color:#BE185D; padding:3px 10px; border-radius:99px; font-size:12px; font-weight:700; white-space:nowrap; }
  .badge.biru { background:#DBEAFE; color:var(--biru-tua); }
  .aksi { display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
  .aksi form { margin:0; display:flex; gap:6px; }
  .aksi select { width:auto; padding:5px 8px; }
  .notif { padding:12px 16px; border-radius:8px; margin-bottom:18px; background:#DBEAFE; color:var(--biru-tua); }
  .notif.err { background:var(--pink-muda); color:#BE185D; }
  .kosong { text-align:center; color:var(--abu); padding:24px; }
  .scroll { overflow-x:auto; }
  .info { color:var(--abu); font-size:13px; margin:0 0 12px; }
</style>
</head>
<body>
<header>
  <div>
    <h1>Berkah Laundry</h1>
    <small>Manajemen pesanan, cucian &amp; pembayaran</small>
  </div>
  <a class="pemasukan" href="?tab=rekap" title="Klik untuk rekap pemasukan">
    <span>Total Pemasukan Berjalan</span><b><?= rp($pemasukan) ?></b>
  </a>
</header>

<nav>
  <a href="?tab=pesan"    class="<?= $tab==='pesan'    ? 'aktif' : '' ?>">Pemesanan</a>
  <a href="?tab=proses"   class="<?= $tab==='proses'   ? 'aktif' : '' ?>">Proses Cucian</a>
  <a href="?tab=bayar"    class="<?= $tab==='bayar'    ? 'aktif' : '' ?>">Konfirmasi Pembayaran</a>
  <a href="?tab=customer" class="<?= $tab==='customer' ? 'aktif' : '' ?>">Data Customer</a>
</nav>

<main>
<?php if (!empty($_GET['msg'])): ?><div class="notif"><?= e($_GET['msg']) ?></div><?php endif; ?>
<?php if (!empty($_GET['err'])): ?><div class="notif err"><?= e($_GET['err']) ?></div><?php endif; ?>

<?php if ($tab === 'pesan'): ?>
  <div class="kartu">
  <?php if ($edit): ?>
    <h2>Edit Pesanan <?= e($edit['order_id']) ?></h2>
    <p class="info">Nama &amp; No. WA dikunci. Ubah data pelanggan lewat tab Data Customer.</p>
    <form method="post" action="proses.php" class="fpesan">
      <input type="hidden" name="aksi" value="ubah"><input type="hidden" name="tab" value="pesan">
      <input type="hidden" name="order_id" value="<?= e($edit['order_id']) ?>">
      <div class="grid">
        <div><label>Customer</label><input readonly value="<?= e($edit['kode_customer'] . ' · ' . $edit['nama'] . ' · ' . $edit['no_wa']) ?>"></div>
        <?php fieldLayanan($tarif, $edit); ?>
        <div><label>Alamat Antar</label><textarea name="alamat" rows="2" required><?= e($edit['alamat_antar']) ?></textarea></div>
      </div>
      <div class="total">Total harga: <span class="total-val">Rp 0</span></div>
      <div class="aksi" style="margin-top:14px">
        <button class="btn" type="submit">Simpan Perubahan</button><a class="btn garis" href="?tab=pesan">Batal</a>
      </div>
    </form>
  <?php else: ?>
    <h2>Pesanan Baru</h2>
    <div class="mode">
      <button type="button" class="aktif" data-form="form-baru">Pelanggan Baru</button>
      <button type="button" data-form="form-langganan">Pelanggan Langganan</button>
    </div>

    <form method="post" action="proses.php" class="fpesan" id="form-baru">
      <input type="hidden" name="aksi" value="tambah_baru"><input type="hidden" name="tab" value="pesan">
      <div class="grid">
        <div><label>Nama Pemesan</label><input name="nama" required maxlength="100"></div>
        <div><label>Nomor WhatsApp</label><input name="no_wa" required inputmode="numeric" pattern="[0-9+ \-]{9,20}" placeholder="08123456789"></div>
        <?php fieldLayanan($tarif); ?>
        <div><label>Alamat</label><textarea name="alamat" rows="2" required></textarea></div>
      </div>
      <div class="total">Total harga: <span class="total-val">Rp 0</span></div>
      <div style="margin-top:14px"><button class="btn" type="submit">Simpan Pesanan</button></div>
    </form>

    <form method="post" action="proses.php" class="fpesan" id="form-langganan" style="display:none">
      <input type="hidden" name="aksi" value="tambah_langganan"><input type="hidden" name="tab" value="pesan">
      <div class="grid">
        <div><label>Customer (ketik nama atau CUST-xxx)</label>
          <input name="customer" list="dl-customer" required autocomplete="off" placeholder="mis. CUST-001 atau nama">
          <datalist id="dl-customer"><?php foreach ($customers as $c): ?>
            <option value="<?= e(kodeC($c['customer_id']) . ' — ' . $c['nama'] . ' (' . $c['no_wa'] . ')') ?>"></option><?php endforeach; ?>
          </datalist></div>
        <?php fieldLayanan($tarif); ?>
      </div>
      <p class="info" style="margin-top:12px">Nama, No. WA, dan alamat diambil otomatis dari data customer.</p>
      <div class="total">Total harga: <span class="total-val">Rp 0</span></div>
      <div style="margin-top:14px"><button class="btn" type="submit">Simpan Pesanan</button></div>
    </form>
  <?php endif; ?>
  </div>

  <div class="kartu">
    <h2>Tabel Pemesanan</h2>
    <div class="scroll"><table>
      <tr><th>ID Pesanan</th><th>Customer</th><th>No. WA</th><th>Layanan &amp; Kecepatan</th><th>Berat/Jumlah</th><th>Alamat</th><th>Total Harga</th><th>Aksi</th></tr>
      <?php foreach ($daftar as $r): ?>
      <tr>
        <td><b><?= e($r['order_id']) ?></b></td>
        <td><small><?= e($r['kode_customer']) ?></small><br><?= e($r['nama']) ?></td>
        <td><?= e($r['no_wa']) ?></td>
        <td><?= e($r['nama_layanan']) ?> · <?= e($r['kategori_kecepatan']) ?></td>
        <td><?= fmtQty($r['berat_atau_jumlah'], $r['nama_layanan']) ?> <?= $r['nama_layanan']==='Kiloan' ? 'kg' : 'pcs' ?></td>
        <td><?= e($r['alamat_antar']) ?></td>
        <td><?= rp($r['total_harga']) ?></td>
        <td><div class="aksi">
          <a class="btn garis kecil" href="?tab=pesan&edit=<?= e($r['order_id']) ?>">Edit</a>
          <form method="post" action="proses.php" onsubmit="return confirm('Hapus pesanan ini?')">
            <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="tab" value="pesan">
            <input type="hidden" name="order_id" value="<?= e($r['order_id']) ?>">
            <button class="btn pink kecil">Hapus</button>
          </form></div></td>
      </tr>
      <?php endforeach; if (!$daftar): ?><tr><td colspan="8" class="kosong">Belum ada pesanan.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php elseif ($tab === 'proses'): ?>
  <div class="kartu">
    <h2>Proses Cucian</h2>
    <div class="scroll"><table>
      <tr><th>ID Pesanan</th><th>Nama Pemesan</th><th>Detail Layanan</th><th>Status Pengerjaan</th><th>Aksi</th></tr>
      <?php foreach ($daftar as $r): ?>
      <tr>
        <td><b><?= e($r['order_id']) ?></b></td>
        <td><?= e($r['nama']) ?></td>
        <td><?= e($r['nama_layanan']) ?> · <?= e($r['kategori_kecepatan']) ?> · <?= fmtQty($r['berat_atau_jumlah'], $r['nama_layanan']) ?> <?= $r['nama_layanan']==='Kiloan' ? 'kg' : 'pcs' ?></td>
        <td><span class="badge <?= $r['status_order']==='Selesai' ? 'biru' : '' ?>"><?= e($r['status_order']) ?></span></td>
        <td><div class="aksi">
          <form method="post" action="proses.php">
            <input type="hidden" name="aksi" value="set_status"><input type="hidden" name="tab" value="proses">
            <input type="hidden" name="order_id" value="<?= e($r['order_id']) ?>">
            <select name="status" onchange="this.form.submit()">
              <?php foreach ($statusProses as $s): ?><option <?= $s===$r['status_order'] ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
            </select>
          </form>
          <form method="post" action="proses.php" onsubmit="return confirm('Hapus pesanan ini?')">
            <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="tab" value="proses">
            <input type="hidden" name="order_id" value="<?= e($r['order_id']) ?>">
            <button class="btn pink kecil">Hapus</button>
          </form></div></td>
      </tr>
      <?php endforeach; if (!$daftar): ?><tr><td colspan="5" class="kosong">Belum ada cucian yang diproses.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php elseif ($tab === 'bayar'): ?>
  <div class="kartu">
    <h2>Konfirmasi Pembayaran</h2>
    <div class="scroll"><table>
      <tr><th>ID Pesanan</th><th>Nama Pemesan</th><th>Alamat</th><th>Total Harga</th><th>Status Pembayaran</th><th>Aksi</th></tr>
      <?php foreach ($daftar as $r): ?>
      <tr>
        <td><b><?= e($r['order_id']) ?></b></td>
        <td><?= e($r['nama']) ?></td>
        <td><?= e($r['alamat_antar']) ?></td>
        <td><?= rp($r['jumlah_bayar']) ?></td>
        <td><span class="badge <?= $r['status_bayar']==='Sudah Terbayar' ? 'biru' : '' ?>"><?= e($r['status_bayar']) ?></span>
            <?php if ($r['is_rekap']): ?><br><small>sudah direkap</small><?php endif; ?></td>
        <td><div class="aksi">
          <form method="post" action="proses.php">
            <input type="hidden" name="aksi" value="set_bayar"><input type="hidden" name="tab" value="bayar">
            <input type="hidden" name="order_id" value="<?= e($r['order_id']) ?>">
            <?php $sudah = $r['status_bayar'] === 'Sudah Terbayar'; $mb = $r['metodebayar'] ?: 'Tunai'; ?>
            <select name="metode" title="Metode bayar" <?= $sudah ? 'onchange="this.form.submit()"' : '' ?> <?= $r['is_rekap'] ? 'disabled' : '' ?>>
              <?php foreach (['Tunai', 'Transfer'] as $m): ?><option <?= $m === $mb ? 'selected' : '' ?>><?= $m ?></option><?php endforeach; ?>
            </select>
            <select name="status" onchange="this.form.submit()">
              <?php foreach (['Belum Dibayar', 'Sudah Terbayar'] as $s): ?><option <?= $s===$r['status_bayar'] ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
            </select>
          </form>
          <form method="post" action="proses.php" onsubmit="return confirm('Hapus pesanan ini beserta pembayarannya?')">
            <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="tab" value="bayar">
            <input type="hidden" name="order_id" value="<?= e($r['order_id']) ?>">
            <button class="btn pink kecil">Hapus</button>
          </form></div></td>
      </tr>
      <?php endforeach; if (!$daftar): ?><tr><td colspan="6" class="kosong">Belum ada pesanan berstatus Selesai.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php elseif ($tab === 'customer'): ?>
  <div class="kartu">
    <h2><?= $editC ? 'Edit Customer ' . kodeC($editC['customer_id']) : 'Tambah Customer' ?></h2>
    <form method="post" action="proses.php">
      <input type="hidden" name="aksi" value="<?= $editC ? 'customer_ubah' : 'customer_tambah' ?>"><input type="hidden" name="tab" value="customer">
      <?php if ($editC): ?><input type="hidden" name="customer_id" value="<?= (int)$editC['customer_id'] ?>"><?php endif; ?>
      <div class="grid">
        <div><label>Nama</label><input name="nama" required maxlength="100" value="<?= e($editC['nama'] ?? '') ?>"></div>
        <div><label>Nomor WhatsApp</label><input name="no_wa" required inputmode="numeric" pattern="[0-9+ \-]{9,20}" value="<?= e($editC['no_wa'] ?? '') ?>"></div>
        <div><label>Alamat</label><textarea name="alamat" rows="2" required><?= e($editC['alamat'] ?? '') ?></textarea></div>
      </div>
      <div class="aksi" style="margin-top:14px">
        <button class="btn" type="submit"><?= $editC ? 'Simpan Perubahan' : 'Tambah Customer' ?></button>
        <?php if ($editC): ?><a class="btn garis" href="?tab=customer">Batal</a><?php endif; ?>
      </div>
    </form>
  </div>
  <div class="kartu">
    <h2>Data Customer</h2>
    <div class="scroll"><table>
      <tr><th>ID Customer</th><th>Nama</th><th>No. WA</th><th>Alamat</th><th>Jml Pesanan</th><th>Aksi</th></tr>
      <?php foreach ($customers as $c): ?>
      <tr>
        <td><b><?= kodeC($c['customer_id']) ?></b></td><td><?= e($c['nama']) ?></td><td><?= e($c['no_wa']) ?></td>
        <td><?= e($c['alamat']) ?></td><td><?= (int)$c['jml'] ?></td>
        <td><div class="aksi">
          <a class="btn garis kecil" href="?tab=customer&edit=<?= (int)$c['customer_id'] ?>">Edit</a>
          <form method="post" action="proses.php" onsubmit="return confirm('Hapus customer ini?')">
            <input type="hidden" name="aksi" value="customer_hapus"><input type="hidden" name="tab" value="customer">
            <input type="hidden" name="customer_id" value="<?= (int)$c['customer_id'] ?>">
            <button class="btn pink kecil">Hapus</button>
          </form></div></td>
      </tr>
      <?php endforeach; if (!$customers): ?><tr><td colspan="6" class="kosong">Belum ada customer.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php else: ?>
  <div class="kartu">
    <h2>Akumulasi Pemasukan</h2>
    <p class="info">Pemasukan berjalan saat ini: <b><?= rp($pemasukan) ?></b>. Rekap hanya menghitung pembayaran yang belum direkap dan tanggal bayarnya dalam rentang di bawah.</p>
    <form method="post" action="proses.php" onsubmit="return confirm('Simpan rekap dan tandai transaksi pada rentang ini sebagai sudah direkap?')">
      <input type="hidden" name="aksi" value="rekap"><input type="hidden" name="tab" value="rekap">
      <div class="grid">
        <div><label>Dari Tanggal</label><input type="date" name="mulai" required value="<?= e($minTgl) ?>"></div>
        <div><label>Sampai Tanggal</label><input type="date" name="selesai" required value="<?= date('Y-m-d') ?>"></div>
      </div>
      <div style="margin-top:14px"><button class="btn pink" type="submit">Rekap &amp; Reset Pemasukan</button></div>
    </form>
  </div>
  <div class="kartu">
    <h2>Riwayat Akumulasi Pemasukan</h2>
    <div class="scroll"><table>
      <tr><th>ID Rekap</th><th>Periode</th><th>Total Akumulasi</th><th>Waktu Dibuat</th></tr>
      <?php foreach ($riwayat as $r): ?>
      <tr><td><b><?= kodeRek($r['rekap_id']) ?></b></td>
          <td><?= tgl($r['tanggal_mulai']) ?> – <?= tgl($r['tanggal_selesai']) ?></td>
          <td><?= rp($r['total_akumulasi']) ?></td>
          <td><?= date('d/m/Y H:i', strtotime($r['tanggal_rekap'])) ?></td></tr>
      <?php endforeach; if (!$riwayat): ?><tr><td colspan="4" class="kosong">Belum ada rekap.</td></tr><?php endif; ?>
    </table></div>
  </div>
<?php endif; ?>
</main>

<?php if ($tab === 'pesan'): ?>
<script>
  document.querySelectorAll('.mode button').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('.mode button').forEach(x => x.classList.toggle('aktif', x === b));
    document.getElementById('form-baru').style.display = b.dataset.form === 'form-baru' ? '' : 'none';
    document.getElementById('form-langganan').style.display = b.dataset.form === 'form-langganan' ? '' : 'none';
  }));
  document.querySelectorAll('form.fpesan').forEach(f => {
    const lay = f.elements['layanan'], kec = f.elements['kecepatan'], qty = f.elements['jumlah'],
          out = f.querySelector('.total-val'), lbl = f.querySelector('.lbl-qty');
    const nilai = () => parseFloat(String(qty.value).replace(',', '.'));
    function hitung() {
      const harga = parseInt(kec.selectedOptions[0].dataset.harga, 10) || 0, n = nilai();
      out.textContent = 'Rp ' + (n > 0 ? Math.round(harga * n) : 0).toLocaleString('id-ID');
    }
    function atur() {
      const kg = lay.value === 'Kiloan';
      qty.min = kg ? '0.1' : '1'; qty.step = kg ? '0.1' : '1';
      lbl.textContent = kg ? 'Berat (kg)' : 'Jumlah (pcs)';
      hitung();
    }
    qty.addEventListener('keydown', ev => { if (['-', '+', 'e', 'E'].includes(ev.key)) ev.preventDefault(); });
    qty.addEventListener('paste', ev => {
      const t = (ev.clipboardData || window.clipboardData).getData('text').trim();
      if (!/^\d+([.,]\d{1,2})?$/.test(t)) ev.preventDefault();
    });
    lay.addEventListener('change', atur);
    [kec, qty].forEach(el => el.addEventListener('input', hitung));
    f.addEventListener('submit', ev => {
      const v = nilai();
      if (!(v > 0)) { ev.preventDefault(); alert('Berat/jumlah harus lebih dari 0 (tidak boleh nol atau negatif).'); qty.focus(); return; }
      if (lay.value === 'Satuan' && !Number.isInteger(v)) { ev.preventDefault(); alert('Jumlah item (pcs) harus bilangan bulat.'); qty.focus(); return; }
      const c = f.elements['customer'];
      if (c && !/CUST-\d+/i.test(c.value)) { ev.preventDefault(); alert('Pilih customer dari daftar yang muncul.'); c.focus(); }
    });
    atur();
  });
</script>
<?php endif; ?>
</body>
</html>