<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// =========================================
// 1. FILTER PERIODE (format YYYY-MM, kosong = semua waktu)
// =========================================
$periode = $_GET['periode'] ?? '';
if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
    $periode = '';
}
// Kondisi filter yang dipakai di semua query. Parameternya: [$periode, $periode]
$filter = "(? = '' OR TO_CHAR(ps.tgl_masuk, 'YYYY-MM') = ?)";
$param  = [$periode, $periode];
 
$nama_bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
function label_bulan($ym, $nama_bulan)
{
    [$y, $m] = explode('-', $ym);
    return $nama_bulan[(int) $m] . ' ' . $y;
}
 
// =========================================
// 2. AMBIL DATA LAPORAN (semua hanya SELECT)
// =========================================
try {
    // Daftar bulan yang punya pesanan (untuk pilihan filter)
    $daftar_bulan = $pdo->query("SELECT DISTINCT TO_CHAR(tgl_masuk, 'YYYY-MM') AS ym FROM pesanan ORDER BY ym DESC")->fetchAll(PDO::FETCH_COLUMN);
 
    // Ringkasan
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS jumlah, COALESCE(SUM(ps.total_biaya), 0) AS tagihan, COALESCE(SUM(b.jumlah_dibayar), 0) AS masuk
        FROM pesanan ps LEFT JOIN pembayaran b ON b.id_pesanan = ps.id_pesanan
        WHERE $filter
    ");
    $stmt->execute($param);
    $ringkas = $stmt->fetch();
 
    // Laporan 1: pendapatan per bulan
    $stmt = $pdo->prepare("
        SELECT TO_CHAR(ps.tgl_masuk, 'YYYY-MM') AS ym, COUNT(*) AS jumlah,
               SUM(ps.total_biaya) AS tagihan, COALESCE(SUM(b.jumlah_dibayar), 0) AS masuk
        FROM pesanan ps LEFT JOIN pembayaran b ON b.id_pesanan = ps.id_pesanan
        WHERE $filter
        GROUP BY ym ORDER BY ym DESC
    ");
    $stmt->execute($param);
    $per_bulan = $stmt->fetchAll();
 
    // Laporan 2: pesanan per layanan
    $stmt = $pdo->prepare("
        SELECT l.id_layanan, l.nama_layanan, (lk.id_layanan IS NOT NULL) AS kiloan,
               COUNT(DISTINCT d.id_pesanan) AS jumlah_pesanan,
               SUM(d.jumlah_atau_berat) AS total_qty, SUM(d.subtotal) AS pendapatan
        FROM detail_pesanan d
        JOIN pesanan ps ON ps.id_pesanan = d.id_pesanan
        JOIN layanan l  ON l.id_layanan  = d.id_layanan
        LEFT JOIN layanan_kiloan lk ON lk.id_layanan = l.id_layanan
        WHERE $filter
        GROUP BY l.id_layanan, l.nama_layanan, lk.id_layanan
        ORDER BY pendapatan DESC
    ");
    $stmt->execute($param);
    $per_layanan = $stmt->fetchAll();
    $max_layanan = $per_layanan ? max(array_column($per_layanan, 'pendapatan')) : 0;
 
    // Laporan 3: kinerja karyawan (filter ditaruh di JOIN supaya karyawan tanpa pesanan tetap muncul)
    $stmt = $pdo->prepare("
        SELECT k.id_karyawan, k.nama, k.jabatan,
               COUNT(ps.id_pesanan) AS jumlah_pesanan, COALESCE(SUM(ps.total_biaya), 0) AS nilai
        FROM karyawan k
        LEFT JOIN pesanan ps ON ps.id_karyawan = k.id_karyawan AND $filter
        GROUP BY k.id_karyawan, k.nama, k.jabatan
        ORDER BY jumlah_pesanan DESC, nilai DESC, k.id_karyawan
    ");
    $stmt->execute($param);
    $per_karyawan = $stmt->fetchAll();
 
    // Laporan 4: pelanggan tetap (10 teratas)
    $stmt = $pdo->prepare("
        SELECT pl.id_pelanggan, pl.nama, pl.no_hp,
               COUNT(ps.id_pesanan) AS jumlah_pesanan, SUM(ps.total_biaya) AS total_belanja,
               MAX(ps.tgl_masuk) AS terakhir
        FROM pelanggan pl
        JOIN pesanan ps ON ps.id_pelanggan = pl.id_pelanggan
        WHERE $filter
        GROUP BY pl.id_pelanggan, pl.nama, pl.no_hp
        ORDER BY jumlah_pesanan DESC, total_belanja DESC
        LIMIT 10
    ");
    $stmt->execute($param);
    $per_pelanggan = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Laporan: ' . $e->getMessage());
    die('Maaf, laporan belum bisa dimuat.');
}
 
$judul      = 'Laporan';
$subjudul   = 'Empat laporan sesuai kebutuhan Fase 1. ' . ($periode ? 'Periode ' . label_bulan($periode, $nama_bulan) . '.' : 'Semua waktu.');
$menu_aktif = 'laporan';
require '../layouts/header.php';
?>
 
<style>
/* Saat dicetak (Ctrl+P), sidebar & tombol disembunyikan */
@media print {
    .sidebar, .no-print, .admin-chip { display: none !important; }
    .main { padding: 0 !important; }
    .panel { break-inside: avoid; border: 1px solid #ccc; }
}
</style>
 
<div class="d-flex flex-wrap gap-2 align-items-end mb-3 no-print">
    <form method="get" class="d-flex gap-2 align-items-end">
        <div>
            <label class="form-label small fw-semibold" for="periode">Periode</label>
            <select name="periode" id="periode" class="form-select" onchange="this.form.submit()">
                <option value="">Semua waktu</option>
                <?php foreach ($daftar_bulan as $ym): ?>
                    <option value="<?= e($ym) ?>" <?= $ym === $periode ? 'selected' : '' ?>><?= e(label_bulan($ym, $nama_bulan)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
    <button class="btn btn-outline-secondary ms-auto" onclick="window.print()"><i class="bi bi-printer"></i> Cetak laporan</button>
</div>
 
<!-- Ringkasan -->
<section class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><div class="stat-card"><div><p class="stat-label">Jumlah pesanan</p><h3 class="stat-value"><?= (int) $ringkas['jumlah'] ?></h3></div></div></div>
    <div class="col-6 col-xl-3"><div class="stat-card"><div><p class="stat-label">Total tagihan</p><h3 class="stat-value" style="font-size: 22px"><?= rupiah($ringkas['tagihan']) ?></h3></div></div></div>
    <div class="col-6 col-xl-3"><div class="stat-card"><div><p class="stat-label">Uang masuk</p><h3 class="stat-value text-success" style="font-size: 22px"><?= rupiah($ringkas['masuk']) ?></h3></div></div></div>
    <div class="col-6 col-xl-3"><div class="stat-card"><div><p class="stat-label">Piutang</p><h3 class="stat-value teks-merah" style="font-size: 22px"><?= rupiah($ringkas['tagihan'] - $ringkas['masuk']) ?></h3></div></div></div>
</section>
 
<!-- 1. Pendapatan per bulan -->
<section class="panel h-auto mb-3">
    <h5 class="panel-title">1. Pendapatan per bulan</h5>
    <p class="small text-muted">Dikelompokkan dari tanggal masuk pesanan. Uang masuk diambil dari tabel pembayaran.</p>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Bulan</th><th>Pesanan</th><th>Total tagihan</th><th>Uang masuk</th><th>Piutang</th></tr></thead>
            <tbody>
                <?php if (!$per_bulan): ?><tr><td colspan="5" class="text-muted text-center">Belum ada data.</td></tr><?php endif; ?>
                <?php foreach ($per_bulan as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= e(label_bulan($r['ym'], $nama_bulan)) ?></td>
                        <td><?= (int) $r['jumlah'] ?></td>
                        <td><?= rupiah($r['tagihan']) ?></td>
                        <td class="text-success fw-semibold"><?= rupiah($r['masuk']) ?></td>
                        <td class="teks-merah"><?= rupiah($r['tagihan'] - $r['masuk']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
 
<div class="row g-3 mb-3">
    <!-- 2. Pesanan per layanan -->
    <div class="col-xl-6">
        <section class="panel">
            <h5 class="panel-title">2. Pesanan per layanan</h5>
            <p class="small text-muted">Dari detail_pesanan, dikelompokkan per layanan.</p>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Layanan</th><th>Pesanan</th><th>Total qty</th><th>Pendapatan</th></tr></thead>
                    <tbody>
                        <?php if (!$per_layanan): ?><tr><td colspan="4" class="text-muted text-center">Belum ada data.</td></tr><?php endif; ?>
                        <?php foreach ($per_layanan as $r): $persen = $max_layanan > 0 ? round($r['pendapatan'] / $max_layanan * 100) : 0; ?>
                            <tr>
                                <td><div class="fw-semibold"><?= e($r['nama_layanan']) ?></div><div class="small text-muted"><?= $r['kiloan'] ? 'kiloan' : 'satuan' ?></div></td>
                                <td><?= (int) $r['jumlah_pesanan'] ?></td>
                                <td><?= e($r['total_qty'] + 0) ?> <?= $r['kiloan'] ? 'kg' : 'item' ?></td>
                                <td style="min-width: 160px">
                                    <div class="fw-semibold"><?= rupiah($r['pendapatan']) ?></div>
                                    <div class="bar-wrap mt-1"><div class="bar-fill" style="width: <?= $persen ?>%; background: var(--primary)"></div></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
 
    <!-- 3. Kinerja karyawan -->
    <div class="col-xl-6">
        <section class="panel">
            <h5 class="panel-title">3. Kinerja karyawan</h5>
            <p class="small text-muted">Jumlah pesanan yang ditangani tiap karyawan dan nilainya.</p>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Karyawan</th><th>Jabatan</th><th>Pesanan</th><th>Nilai pesanan</th></tr></thead>
                    <tbody>
                        <?php foreach ($per_karyawan as $r): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($r['nama']) ?><div class="small text-muted"><?= e($r['id_karyawan']) ?></div></td>
                                <td><?= e($r['jabatan']) ?></td>
                                <td><?= (int) $r['jumlah_pesanan'] ?></td>
                                <td class="fw-semibold"><?= rupiah($r['nilai']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
 
<!-- 4. Pelanggan tetap -->
<section class="panel h-auto">
    <h5 class="panel-title">4. Pelanggan tetap</h5>
    <p class="small text-muted">10 pelanggan dengan pesanan terbanyak, lalu total belanja terbesar.</p>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>Peringkat</th><th>Pelanggan</th><th>No HP</th><th>Jumlah pesanan</th><th>Total belanja</th><th>Pesanan terakhir</th></tr></thead>
            <tbody>
                <?php if (!$per_pelanggan): ?><tr><td colspan="6" class="text-muted text-center">Belum ada data.</td></tr><?php endif; ?>
                <?php foreach ($per_pelanggan as $i => $r): ?>
                    <tr>
                        <td>#<?= $i + 1 ?></td>
                        <td class="fw-semibold"><?= e($r['nama']) ?></td>
                        <td><?= e($r['no_hp']) ?></td>
                        <td><?= (int) $r['jumlah_pesanan'] ?></td>
                        <td class="fw-semibold"><?= rupiah($r['total_belanja']) ?></td>
                        <td><?= tanggal($r['terakhir']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
 
<?php require '../layouts/footer.php'; ?>
 