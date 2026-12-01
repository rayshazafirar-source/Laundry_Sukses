<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
$metode_list = ['Tunai', 'Transfer Bank', 'QRIS'];
 
// =========================================
// 1. PROSES: CATAT UANG MASUK
// Satu pesanan hanya punya SATU baris pembayaran.
// Jadi uang yang masuk ditambahkan ke baris itu (UPDATE), bukan membuat baris baru.
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $id_bayar = $_POST['id_pembayaran'] ?? '';
    $uang     = (float) str_replace(',', '.', $_POST['uang'] ?? '0');
    $metode   = $_POST['metode_bayar'] ?? '';
 
    try {
        $pdo->beginTransaction();
        // FOR UPDATE = kunci baris ini sampai transaksi selesai,
        // supaya dua kasir tidak mencatat pembayaran yang sama bersamaan
        $stmt = $pdo->prepare("
            SELECT b.id_pembayaran, b.id_pesanan, b.jumlah_dibayar, ps.total_biaya
            FROM pembayaran b
            JOIN pesanan ps ON ps.id_pesanan = b.id_pesanan
            WHERE b.id_pembayaran = ?
            FOR UPDATE OF b
        ");
        $stmt->execute([$id_bayar]);
        $b = $stmt->fetch();
 
        $sisa = $b ? (float) $b['total_biaya'] - (float) $b['jumlah_dibayar'] : 0;
        if (!$b) {
            throw new RuntimeException('Data pembayaran tidak ditemukan.');
        } elseif ($sisa <= 0) {
            throw new RuntimeException("{$b['id_pesanan']} sudah lunas.");
        } elseif ($uang <= 0) {
            throw new RuntimeException('Uang yang diterima harus lebih dari 0.');
        } elseif ($uang > $sisa) {
            throw new RuntimeException('Uang melebihi sisa tagihan (' . rupiah($sisa) . '). Kembalian tidak dicatat di sistem.');
        } elseif (!in_array($metode, $metode_list, true)) {
            throw new RuntimeException('Pilih metode bayar.');
        }
 
        // Status bayar dihitung otomatis dari jumlah uang
        $baru   = (float) $b['jumlah_dibayar'] + $uang;
        $status = $baru >= (float) $b['total_biaya'] ? 'lunas' : 'uang muka';
 
        $pdo->prepare("
            UPDATE pembayaran
            SET jumlah_dibayar = ?, status_bayar = ?, metode_bayar = ?, tgl_bayar = CURRENT_DATE
            WHERE id_pembayaran = ?
        ")->execute([$baru, $status, $metode, $id_bayar]);
 
        $pdo->commit();
        set_pesan('success', "Pembayaran {$b['id_pesanan']} dicatat: " . rupiah($uang) . ". Total dibayar " . rupiah($baru) . " ($status).");
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Catat pembayaran: ' . $e->getMessage());
        set_pesan('danger', 'Pembayaran gagal disimpan, tidak ada data yang berubah. (kode ' . $e->getCode() . ')');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_pesan('danger', $e->getMessage());
    }
    header('Location: ' . BASE_URL . 'pembayaran/?id=' . urlencode($id_bayar));
    exit;
}
 
// =========================================
// 2. AMBIL DATA
// =========================================
try {
    $daftar = $pdo->query("
        SELECT b.id_pembayaran, b.id_pesanan, pl.nama, b.metode_bayar, b.jumlah_dibayar,
               b.status_bayar, b.tgl_bayar, ps.total_biaya,
               ps.total_biaya - b.jumlah_dibayar AS sisa
        FROM pembayaran b
        JOIN pesanan ps  ON ps.id_pesanan = b.id_pesanan
        JOIN pelanggan pl ON pl.id_pelanggan = ps.id_pelanggan
        ORDER BY (b.status_bayar = 'lunas'), b.id_pembayaran DESC
    ")->fetchAll();
} catch (PDOException $e) {
    error_log('Daftar pembayaran: ' . $e->getMessage());
    die('Maaf, data pembayaran belum bisa dimuat.');
}
 
// Ringkasan per status
$ringkas = ['lunas' => [0, 0], 'uang muka' => [0, 0], 'belum dibayar' => [0, 0]];
foreach ($daftar as $r) {
    if (isset($ringkas[$r['status_bayar']])) {
        $ringkas[$r['status_bayar']][0]++;
        $ringkas[$r['status_bayar']][1] += $r['status_bayar'] === 'lunas' ? $r['jumlah_dibayar'] : $r['sisa'];
    }
}
 
// Pembayaran yang dipilih (dari ?id=...). Kalau belum pilih, ambil yang belum lunas pertama.
$pilih = null;
foreach ($daftar as $r) {
    if (($_GET['id'] ?? '') === $r['id_pembayaran']) $pilih = $r;
}
if (!$pilih) {
    foreach ($daftar as $r) {
        if ($r['sisa'] > 0) { $pilih = $r; break; }
    }
}
 
// =========================================
// 3. TAMPILAN
// =========================================
$judul      = 'Data Pembayaran';
$subjudul   = 'Setiap pesanan punya satu baris pembayaran. Pembayaran dicicil dengan memperbarui baris itu.';
$menu_aktif = 'pembayaran';
require '../layouts/header.php';
?>
 
<section class="row g-3 mb-3">
    <?php foreach ($ringkas as $st => [$n, $nominal]): ?>
        <div class="col-md-4">
            <div class="panel h-auto">
                <?= badge($st) ?>
                <div class="fs-4 fw-bold mt-2"><?= $n ?> pembayaran</div>
                <div class="small text-muted"><?= $st === 'lunas' ? 'uang masuk ' : 'sisa tagihan ' ?><?= rupiah($nominal) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</section>
 
<div class="row g-3">
    <div class="col-lg-8">
        <section class="panel h-auto">
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>ID Bayar</th><th>Pesanan</th><th>Metode</th><th>Total</th><th>Dibayar</th><th>Sisa</th><th>Status</th><th>Tgl Bayar</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($daftar as $r): $aktif = $pilih && $pilih['id_pembayaran'] === $r['id_pembayaran']; ?>
                            <tr class="<?= $aktif ? 'table-primary' : '' ?>">
                                <td class="fw-semibold"><?= e($r['id_pembayaran']) ?></td>
                                <td><a href="<?= BASE_URL ?>pesanan/detail.php?id=<?= urlencode($r['id_pesanan']) ?>" class="fw-semibold"><?= e($r['id_pesanan']) ?></a><div class="small text-muted"><?= e($r['nama']) ?></div></td>
                                <td><?= e($r['metode_bayar']) ?></td>
                                <td><?= rupiah($r['total_biaya']) ?></td>
                                <td><?= rupiah($r['jumlah_dibayar']) ?></td>
                                <td class="<?= $r['sisa'] > 0 ? 'teks-merah' : 'text-muted' ?>"><?= rupiah($r['sisa']) ?></td>
                                <td><?= badge($r['status_bayar']) ?></td>
                                <td><?= $r['tgl_bayar'] ? tanggal($r['tgl_bayar']) : '<span class="text-muted fst-italic">belum ada</span>' ?></td>
                                <td><a href="?id=<?= urlencode($r['id_pembayaran']) ?>" class="btn btn-sm btn-outline-secondary">Pilih</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
 
    <div class="col-lg-4">
        <section class="panel h-auto">
            <?php if (!$pilih): ?>
                <p class="panel-empty">Semua pembayaran sudah lunas.</p>
            <?php else: ?>
                <h5 class="panel-title">Catat pembayaran <?= e($pilih['id_pembayaran']) ?></h5>
                <div class="small text-muted mb-3"><?= e($pilih['id_pesanan']) ?> · <?= e($pilih['nama']) ?></div>
                <div class="d-flex justify-content-between mb-1"><span>Total biaya</span><strong><?= rupiah($pilih['total_biaya']) ?></strong></div>
                <div class="d-flex justify-content-between mb-1"><span>Sudah dibayar</span><strong><?= rupiah($pilih['jumlah_dibayar']) ?></strong></div>
                <div class="d-flex justify-content-between border-top pt-2 mb-3"><span class="fw-semibold">Sisa tagihan</span><span class="teks-merah"><?= rupiah($pilih['sisa']) ?></span></div>
 
                <?php if ($pilih['sisa'] <= 0): ?>
                    <div class="alert alert-success mb-0">Sudah lunas. Tidak ada yang perlu dicatat.</div>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id_pembayaran" value="<?= e($pilih['id_pembayaran']) ?>">
                        <label class="form-label fw-semibold" for="uang">Uang diterima sekarang (Rp)</label>
                        <input type="number" class="form-control mb-1" name="uang" id="uang" min="1" max="<?= e($pilih['sisa'] + 0) ?>" step="1" required>
                        <div class="form-text mb-2">Maksimal <?= rupiah($pilih['sisa']) ?>. Kalau kurang, statusnya jadi uang muka.</div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mb-3" onclick="document.getElementById('uang').value = <?= e($pilih['sisa'] + 0) ?>">Isi sisa penuh</button>
 
                        <label class="form-label fw-semibold" for="metode_bayar">Metode bayar</label>
                        <select class="form-select mb-3" name="metode_bayar" id="metode_bayar">
                            <?php foreach ($metode_list as $m): ?>
                                <option <?= $pilih['metode_bayar'] === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="small text-muted mb-3">Tanggal bayar otomatis diisi hari ini.</div>
                        <button class="btn btn-primary w-100 justify-content-center">Simpan pembayaran</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</div>
 
<?php require '../layouts/footer.php'; ?>
 