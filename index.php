<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
 
// =========================================
// 1. AMBIL DATA DARI DATABASE
// Semua query di sini hanya MEMBACA (SELECT), tidak mengubah data.
// =========================================
try {
    // Kartu statistik
    $total_pelanggan  = $pdo->query("SELECT COUNT(*) FROM pelanggan")->fetchColumn();
    $total_karyawan   = $pdo->query("SELECT COUNT(*) FROM karyawan")->fetchColumn();
    $total_pesanan    = $pdo->query("SELECT COUNT(*) FROM pesanan")->fetchColumn();
    $total_pendapatan = $pdo->query("SELECT COALESCE(SUM(jumlah_dibayar), 0) FROM pembayaran")->fetchColumn();
 
    // Jumlah pesanan per status
    $hitung = $pdo->query("SELECT status_pesanan, COUNT(*) AS jumlah FROM pesanan GROUP BY status_pesanan")
                  ->fetchAll(PDO::FETCH_KEY_PAIR);
 
    // Jumlah pembayaran per status bayar
    $hitung_bayar = $pdo->query("SELECT status_bayar, COUNT(*) AS jumlah FROM pembayaran GROUP BY status_bayar")
                        ->fetchAll(PDO::FETCH_KEY_PAIR);
 
    // Pesanan yang belum lunas + sisa tagihannya
    $belum_lunas = $pdo->query("
        SELECT ps.id_pesanan, pl.nama, b.status_bayar, b.jumlah_dibayar,
               ps.total_biaya - b.jumlah_dibayar AS sisa
        FROM pesanan ps
        JOIN pelanggan pl ON pl.id_pelanggan = ps.id_pelanggan
        JOIN pembayaran b ON b.id_pesanan = ps.id_pesanan
        WHERE b.status_bayar <> 'lunas'
        ORDER BY ps.tgl_masuk DESC
    ")->fetchAll();
 
    // 5 pesanan terbaru
    $terbaru = $pdo->query("
        SELECT ps.id_pesanan, pl.nama, ps.tgl_masuk, ps.tgl_estimasi_selesai,
               ps.status_pesanan, ps.total_biaya
        FROM pesanan ps
        JOIN pelanggan pl ON pl.id_pelanggan = ps.id_pelanggan
        ORDER BY ps.tgl_masuk DESC, ps.id_pesanan DESC
        LIMIT 5
    ")->fetchAll();
} catch (PDOException $e) {
    // Error asli dicatat ke log XAMPP, yang tampil ke pengguna cukup pesan ramah
    error_log('Dashboard error: ' . $e->getMessage());
    die('Maaf, data dashboard belum bisa dimuat. Coba muat ulang halaman.');
}
 
// Urutan status dan warna bar
$urutan_status = [
    'Diterima' => '#2563eb',
    'Diproses' => '#d97706',
    'Selesai'  => '#16a34a',
    'Diambil'  => '#64748b',
];
 
// =========================================
// 2. TAMPILKAN HALAMAN
// =========================================
$judul      = 'Dashboard';
$subjudul   = 'Ringkasan operasional Laundry Sukses. Semua angka diambil langsung dari database.';
$menu_aktif = 'dashboard';
require 'layouts/header.php';
?>
 
<!-- Kartu statistik -->
<section class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue"><i class="bi bi-people-fill"></i></div>
            <div><p class="stat-label">Total Pelanggan</p><h3 class="stat-value"><?= e($total_pelanggan) ?></h3></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon bg-green"><i class="bi bi-person-badge-fill"></i></div>
            <div><p class="stat-label">Total Karyawan</p><h3 class="stat-value"><?= e($total_karyawan) ?></h3></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple"><i class="bi bi-receipt-cutoff"></i></div>
            <div><p class="stat-label">Total Pesanan</p><h3 class="stat-value"><?= e($total_pesanan) ?></h3></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-icon bg-amber"><i class="bi bi-cash-coin"></i></div>
            <div><p class="stat-label">Total Pendapatan</p><h3 class="stat-value" style="font-size: 22px"><?= rupiah($total_pendapatan) ?></h3></div>
        </div>
    </div>
</section>
 
<section class="row g-3 mb-4">
    <!-- Status pesanan -->
    <div class="col-lg-6">
        <div class="panel h-100">
            <h5 class="panel-title"><i class="bi bi-arrow-repeat"></i> Status Pesanan</h5>
            <?php foreach ($urutan_status as $status => $warna):
                $jumlah = (int) ($hitung[$status] ?? 0);
                $persen = $total_pesanan > 0 ? round($jumlah / $total_pesanan * 100) : 0;
            ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1">
                        <strong><?= e($status) ?></strong>
                        <span class="text-muted"><?= $jumlah ?> pesanan</span>
                    </div>
                    <div class="bar-wrap"><div class="bar-fill" style="width: <?= $persen ?>%; background: <?= $warna ?>"></div></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
 
    <!-- Pembayaran belum lunas -->
    <div class="col-lg-6">
        <div class="panel h-100">
            <h5 class="panel-title"><i class="bi bi-cash-coin"></i> Pembayaran Belum Lunas</h5>
            <div class="d-flex gap-2 mb-3 flex-wrap">
                <?php foreach (['lunas', 'uang muka', 'belum dibayar'] as $sb): ?>
                    <div class="border rounded-3 px-3 py-2">
                        <?= badge($sb) ?>
                        <div class="fs-5 fw-bold mt-1"><?= (int) ($hitung_bayar[$sb] ?? 0) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if (empty($belum_lunas)): ?>
                <p class="panel-empty">Semua pesanan sudah lunas.</p>
            <?php endif; ?>
            <?php foreach ($belum_lunas as $b): ?>
                <div class="d-flex justify-content-between align-items-center border-top py-2">
                    <div>
                        <div class="fw-semibold"><?= e($b['id_pesanan']) ?> · <?= e($b['nama']) ?></div>
                        <div class="small text-muted">
                            <?= e($b['status_bayar']) ?><?= $b['jumlah_dibayar'] > 0 ? ' ' . rupiah($b['jumlah_dibayar']) : '' ?>
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">Sisa tagihan</div>
                        <div class="teks-merah"><?= rupiah($b['sisa']) ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
 
<!-- Pesanan terbaru -->
<section class="panel">
    <h5 class="panel-title"><i class="bi bi-clock-history"></i> Pesanan Terbaru</h5>
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID Pesanan</th><th>Pelanggan</th><th>Tgl Masuk</th><th>Estimasi Selesai</th><th>Status</th><th>Total</th></tr>
            </thead>
            <tbody>
                <?php foreach ($terbaru as $p): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($p['id_pesanan']) ?></td>
                        <td><?= e($p['nama']) ?></td>
                        <td><?= tanggal($p['tgl_masuk']) ?></td>
                        <td><?= tanggal($p['tgl_estimasi_selesai']) ?></td>
                        <td><?= badge($p['status_pesanan']) ?></td>
                        <td class="fw-semibold"><?= rupiah($p['total_biaya']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
 
<?php require 'layouts/footer.php'; ?>
 