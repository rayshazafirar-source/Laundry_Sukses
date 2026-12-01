<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// =========================================
// 1. PROSES: ubah status & hapus
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $id   = $_POST['id_layanan'] ?? '';
    $tab  = $_POST['tab'] ?? 'kiloan';
 
    try {
        $stmt = $pdo->prepare("SELECT status_layanan FROM layanan WHERE id_layanan = ?");
        $stmt->execute([$id]);
        $status = $stmt->fetchColumn();
        if ($status === false) {
            throw new RuntimeException('Layanan tidak ditemukan.');
        }
 
        if ($aksi === 'status') {
            if ($status === 'Tersedia') {
                // Tidak boleh dimatikan kalau masih dipakai pesanan yang belum selesai
                $cek = $pdo->prepare("
                    SELECT STRING_AGG(DISTINCT ps.id_pesanan, ', ')
                    FROM detail_pesanan d JOIN pesanan ps ON ps.id_pesanan = d.id_pesanan
                    WHERE d.id_layanan = ? AND ps.status_pesanan IN ('Diterima', 'Diproses')
                ");
                $cek->execute([$id]);
                $dipakai = $cek->fetchColumn();
                if ($dipakai) {
                    throw new RuntimeException("$id masih dipakai pesanan yang belum selesai ($dipakai), jadi belum bisa dibuat Tidak Tersedia.");
                }
                $baru = 'Tidak Tersedia';
            } else {
                $baru = 'Tersedia';
            }
            $pdo->prepare("UPDATE layanan SET status_layanan = ? WHERE id_layanan = ?")->execute([$baru, $id]);
            set_pesan('success', "$id sekarang $baru.");
        }
 
        if ($aksi === 'hapus') {
            $cek = $pdo->prepare("SELECT COUNT(*) FROM detail_pesanan WHERE id_layanan = ?");
            $cek->execute([$id]);
            if ($cek->fetchColumn() > 0) {
                throw new RuntimeException("$id sudah pernah dipakai pesanan, jadi tidak bisa dihapus. Ubah statusnya jadi Tidak Tersedia saja.");
            }
            // Hapus tabel anak dulu, lalu induknya, dalam satu transaksi
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM layanan_kiloan WHERE id_layanan = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM layanan_satuan WHERE id_layanan = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM layanan WHERE id_layanan = ?")->execute([$id]);
            $pdo->commit();
            set_pesan('success', "Layanan $id dihapus.");
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Layanan: ' . $e->getMessage());
        set_pesan('danger', 'Perubahan gagal disimpan. (kode ' . $e->getCode() . ')');
    } catch (RuntimeException $e) {
        set_pesan('danger', $e->getMessage());
    }
    header('Location: ' . BASE_URL . 'layanan/?tab=' . urlencode($tab));
    exit;
}
 
// =========================================
// 2. AMBIL DATA
// =========================================
$tab = ($_GET['tab'] ?? 'kiloan') === 'satuan' ? 'satuan' : 'kiloan';
try {
    $pakai = "(SELECT COUNT(DISTINCT d.id_pesanan) FROM detail_pesanan d WHERE d.id_layanan = l.id_layanan) AS dipakai";
    $kiloan = $pdo->query("
        SELECT l.id_layanan, l.nama_layanan, l.status_layanan, k.harga_per_kg, k.minimal_berat, k.estimasi_hari, $pakai
        FROM layanan l JOIN layanan_kiloan k ON k.id_layanan = l.id_layanan
        ORDER BY l.id_layanan
    ")->fetchAll();
    $satuan = $pdo->query("
        SELECT l.id_layanan, l.nama_layanan, l.status_layanan, s.jenis_item, s.harga_per_item, $pakai
        FROM layanan l JOIN layanan_satuan s ON s.id_layanan = l.id_layanan
        ORDER BY l.id_layanan
    ")->fetchAll();
} catch (PDOException $e) {
    error_log('Daftar layanan: ' . $e->getMessage());
    die('Maaf, data layanan belum bisa dimuat.');
}
 
// Tombol status + edit + hapus (dipakai di kedua tabel)
function tombol_aksi($l, $tab)
{
    $id = e($l['id_layanan']);
    $on = $l['status_layanan'] === 'Tersedia';
    $html = '<div class="d-flex gap-1">';
    $html .= '<form method="post">' . csrf_field() . '<input type="hidden" name="aksi" value="status"><input type="hidden" name="tab" value="' . $tab . '"><input type="hidden" name="id_layanan" value="' . $id . '">'
           . '<button class="btn btn-sm ' . ($on ? 'btn-outline-secondary' : 'btn-outline-success') . '">' . ($on ? 'Nonaktifkan' : 'Aktifkan') . '</button></form>';
    $html .= '<a class="btn btn-sm btn-outline-secondary" href="form.php?id=' . urlencode($l['id_layanan']) . '" title="Edit"><i class="bi bi-pencil"></i></a>';
    if ($l['dipakai'] > 0) {
        $html .= '<button class="btn btn-sm btn-outline-secondary" disabled title="Sudah pernah dipakai pesanan"><i class="bi bi-trash"></i></button>';
    } else {
        $html .= '<form method="post" onsubmit="return confirm(\'Hapus layanan ' . $id . '?\')">' . csrf_field() . '<input type="hidden" name="aksi" value="hapus"><input type="hidden" name="tab" value="' . $tab . '"><input type="hidden" name="id_layanan" value="' . $id . '">'
               . '<button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button></form>';
    }
    return $html . '</div>';
}
 
function status_badge($s)
{
    return '<span class="badge-status ' . ($s === 'Tersedia' ? 'st-lunas' : 'st-diambil') . '">' . e($s) . '</span>';
}
 
$judul      = 'Data Layanan';
$subjudul   = 'Layanan kiloan dan satuan. Setiap layanan punya tepat satu jenis.';
$menu_aktif = 'layanan';
require '../layouts/header.php';
?>
 
<section class="panel h-auto">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills">
            <li class="nav-item"><a class="nav-link <?= $tab === 'kiloan' ? 'active' : '' ?>" href="?tab=kiloan">Kiloan (<?= count($kiloan) ?>)</a></li>
            <li class="nav-item"><a class="nav-link <?= $tab === 'satuan' ? 'active' : '' ?>" href="?tab=satuan">Satuan (<?= count($satuan) ?>)</a></li>
        </ul>
        <a href="form.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Tambah Layanan</a>
    </div>
 
    <div class="table-responsive">
        <?php if ($tab === 'kiloan'): ?>
            <table class="table">
                <thead><tr><th>ID</th><th>Nama Layanan</th><th>Harga / kg</th><th>Minimal Berat</th><th>Estimasi</th><th>Dipakai</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($kiloan as $l): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($l['id_layanan']) ?></td>
                            <td><?= e($l['nama_layanan']) ?></td>
                            <td><?= rupiah($l['harga_per_kg']) ?></td>
                            <td><?= e($l['minimal_berat'] + 0) ?> kg</td>
                            <td><?= e($l['estimasi_hari']) ?> hari</td>
                            <td><?= $l['dipakai'] ? (int) $l['dipakai'] . ' pesanan' : '<span class="text-muted fst-italic">belum pernah</span>' ?></td>
                            <td><?= status_badge($l['status_layanan']) ?></td>
                            <td><?= tombol_aksi($l, 'kiloan') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>ID</th><th>Nama Layanan</th><th>Jenis Item</th><th>Harga / item</th><th>Dipakai</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($satuan as $l): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($l['id_layanan']) ?></td>
                            <td><?= e($l['nama_layanan']) ?></td>
                            <td><?= e($l['jenis_item']) ?></td>
                            <td><?= rupiah($l['harga_per_item']) ?></td>
                            <td><?= $l['dipakai'] ? (int) $l['dipakai'] . ' pesanan' : '<span class="text-muted fst-italic">belum pernah</span>' ?></td>
                            <td><?= status_badge($l['status_layanan']) ?></td>
                            <td><?= tombol_aksi($l, 'satuan') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <p class="small text-muted mb-0">Layanan Tidak Tersedia tidak muncul di form pesanan baru. Layanan yang masih dipakai pesanan Diterima/Diproses tidak bisa dinonaktifkan. Hapus hanya untuk layanan yang belum pernah dipakai.</p>
</section>
 
<?php require '../layouts/footer.php'; ?>
 