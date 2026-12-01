<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// =========================================
// 1. AMBIL DATA PESANAN (bisa difilter per status)
// =========================================
$daftar_status = ['Diterima', 'Diproses', 'Selesai', 'Diambil'];
$filter = $_GET['status'] ?? '';
if (!in_array($filter, $daftar_status, true)) {
    $filter = '';   // nilai aneh dari URL diabaikan
}
 
try {
    $sql = "
        SELECT ps.id_pesanan, pl.nama AS pelanggan, k.nama AS karyawan,
               ps.tgl_masuk, ps.tgl_estimasi_selesai, ps.tgl_diambil,
               ps.status_pesanan, ps.total_biaya, b.status_bayar
        FROM pesanan ps
        JOIN pelanggan pl ON pl.id_pelanggan = ps.id_pelanggan
        JOIN karyawan k   ON k.id_karyawan   = ps.id_karyawan
        LEFT JOIN pembayaran b ON b.id_pesanan = ps.id_pesanan
        WHERE (? = '' OR ps.status_pesanan = ?)
        ORDER BY ps.tgl_masuk DESC, ps.id_pesanan DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$filter, $filter]);
    $daftar = $stmt->fetchAll();
 
    $jumlah = $pdo->query("SELECT status_pesanan, COUNT(*) FROM pesanan GROUP BY status_pesanan")
                  ->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    error_log('Daftar pesanan: ' . $e->getMessage());
    die('Maaf, data pesanan belum bisa dimuat.');
}
 
// =========================================
// 2. TAMPILAN
// =========================================
$judul      = 'Data Pesanan';
$subjudul   = 'Daftar semua pesanan laundry.';
$menu_aktif = 'pesanan';
require '../layouts/header.php';
?>
 
<section class="panel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-2">
            <a href="?" class="btn btn-sm <?= $filter === '' ? 'btn-dark' : 'btn-outline-secondary' ?>">Semua (<?= array_sum($jumlah) ?>)</a>
            <?php foreach ($daftar_status as $s): ?>
                <a href="?status=<?= e($s) ?>" class="btn btn-sm <?= $filter === $s ? 'btn-dark' : 'btn-outline-secondary' ?>">
                    <?= e($s) ?> (<?= (int) ($jumlah[$s] ?? 0) ?>)
                </a>
            <?php endforeach; ?>
        </div>
        <a href="baru.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Buat Pesanan Baru</a>
    </div>
 
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Pelanggan</th><th>Karyawan</th><th>Tgl Masuk</th><th>Estimasi</th><th>Tgl Diambil</th><th>Status</th><th>Total</th><th>Bayar</th></tr>
            </thead>
            <tbody>
                <?php if (empty($daftar)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">Belum ada pesanan.</td></tr>
                <?php endif; ?>
                <?php foreach ($daftar as $p): ?>
                    <tr>
                        <td class="fw-semibold"><a href="detail.php?id=<?= urlencode($p['id_pesanan']) ?>"><?= e($p['id_pesanan']) ?></a></td>
                        <td><?= e($p['pelanggan']) ?></td>
                        <td><?= e($p['karyawan']) ?></td>
                        <td><?= tanggal($p['tgl_masuk']) ?></td>
                        <td><?= tanggal($p['tgl_estimasi_selesai']) ?></td>
                        <td><?= $p['tgl_diambil'] ? tanggal($p['tgl_diambil']) : '<span class="text-muted fst-italic">belum diambil</span>' ?></td>
                        <td><?= badge($p['status_pesanan']) ?></td>
                        <td class="fw-semibold"><?= rupiah($p['total_biaya']) ?></td>
                        <td><?= $p['status_bayar'] ? badge($p['status_bayar']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="small text-muted mb-0">Klik ID pesanan untuk melihat detail, mengubah status, atau mengedit item.</p>
</section>
 
<?php require '../layouts/footer.php'; ?>
 