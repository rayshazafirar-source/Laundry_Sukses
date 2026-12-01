<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
$id = trim($_GET['id'] ?? '');
$URUTAN = ['Diterima', 'Diproses', 'Selesai', 'Diambil'];
 
// ---------- Fungsi bantu khusus halaman ini ----------
 
// Ambil data layanan yang Tersedia (dipakai form tambah item)
function ambil_layanan($pdo)
{
    $rows = $pdo->query("
        SELECT l.id_layanan, l.nama_layanan, lk.harga_per_kg, lk.minimal_berat, ls.harga_per_item
        FROM layanan l
        LEFT JOIN layanan_kiloan lk ON lk.id_layanan = l.id_layanan
        LEFT JOIN layanan_satuan ls ON ls.id_layanan = l.id_layanan
        WHERE l.status_layanan = 'Tersedia'
        ORDER BY l.id_layanan
    ")->fetchAll();
    $hasil = [];
    foreach ($rows as $r) {
        $kiloan = $r['harga_per_kg'] !== null;
        $hasil[$r['id_layanan']] = [
            'nama'  => $r['nama_layanan'],
            'jenis' => $kiloan ? 'kiloan' : 'satuan',
            'harga' => (float) ($kiloan ? $r['harga_per_kg'] : $r['harga_per_item']),
            'min'   => $kiloan ? (float) $r['minimal_berat'] : 1,
        ];
    }
    return $hasil;
}
 
// Cek jumlah/berat sesuai jenis layanan. Mengembalikan pesan error, atau '' kalau aman.
function cek_jumlah($l, $qty)
{
    if ($qty <= 0) return 'Jumlah/berat harus lebih dari 0.';
    if ($l['jenis'] === 'kiloan' && $qty < $l['min']) return "Berat minimal {$l['nama']} adalah {$l['min']} kg.";
    if ($l['jenis'] === 'satuan' && floor($qty) != $qty) return 'Jumlah item harus bilangan bulat.';
    return '';
}
 
// Hitung ulang total_biaya dari semua subtotal, lalu sesuaikan status_bayar.
// Dipanggil setiap kali item berubah (di dalam transaksi).
function hitung_ulang($pdo, $id)
{
    $pdo->prepare("UPDATE pesanan SET total_biaya = (SELECT COALESCE(SUM(subtotal), 0) FROM detail_pesanan WHERE id_pesanan = ?) WHERE id_pesanan = ?")
        ->execute([$id, $id]);
 
    $cek = $pdo->prepare("SELECT ps.total_biaya, b.jumlah_dibayar FROM pesanan ps JOIN pembayaran b ON b.id_pesanan = ps.id_pesanan WHERE ps.id_pesanan = ?");
    $cek->execute([$id]);
    $r = $cek->fetch();
    if ($r && $r['jumlah_dibayar'] > $r['total_biaya']) {
        // Lempar error supaya transaksi dibatalkan
        throw new RuntimeException('Total baru (' . rupiah($r['total_biaya']) . ') lebih kecil dari uang yang sudah dibayar (' . rupiah($r['jumlah_dibayar']) . ').');
    }
 
    $pdo->prepare("
        UPDATE pembayaran p SET status_bayar = CASE
            WHEN p.jumlah_dibayar <= 0 THEN 'belum dibayar'
            WHEN p.jumlah_dibayar < ps.total_biaya THEN 'uang muka'
            ELSE 'lunas' END
        FROM pesanan ps
        WHERE ps.id_pesanan = p.id_pesanan AND p.id_pesanan = ?
    ")->execute([$id]);
}
 
// Ambil data utama pesanan (dipakai proses & tampilan)
function ambil_pesanan($pdo, $id)
{
    $stmt = $pdo->prepare("
        SELECT ps.*, pl.nama AS pelanggan, pl.no_hp, k.nama AS karyawan, k.jabatan,
               b.id_pembayaran, b.metode_bayar, b.jumlah_dibayar, b.status_bayar, b.tgl_bayar
        FROM pesanan ps
        JOIN pelanggan pl ON pl.id_pelanggan = ps.id_pelanggan
        JOIN karyawan k   ON k.id_karyawan   = ps.id_karyawan
        LEFT JOIN pembayaran b ON b.id_pesanan = ps.id_pesanan
        WHERE ps.id_pesanan = ?
    ");
    $stmt->execute([$id]);
    return $stmt->fetch();
}
 
// =========================================
// 1. PROSES AKSI (semua lewat POST)
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';
    $kembali = BASE_URL . 'pesanan/detail.php?id=' . urlencode($id);
 
    try {
        $pdo->beginTransaction();
        $p = ambil_pesanan($pdo, $id);
        if (!$p) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }
        $status = $p['status_pesanan'];
        $posisi = array_search($status, $URUTAN, true);
 
        // ---------- Status maju 1 langkah ----------
        if ($aksi === 'maju') {
            if ($posisi === false || $posisi >= 3) {
                throw new RuntimeException('Status pesanan ini sudah paling akhir.');
            }
            $baru = $URUTAN[$posisi + 1];
            if ($baru === 'Diambil') {
                // Diambil = isi tgl_diambil dengan tanggal hari ini
                $pdo->prepare("UPDATE pesanan SET status_pesanan = 'Diambil', tgl_diambil = CURRENT_DATE WHERE id_pesanan = ?")->execute([$id]);
            } else {
                $pdo->prepare("UPDATE pesanan SET status_pesanan = ? WHERE id_pesanan = ?")->execute([$baru, $id]);
            }
            $pesan = "Status $id diubah dari $status menjadi $baru.";
        }
 
        // ---------- Kerjakan ulang (komplain) ----------
        elseif ($aksi === 'ulang') {
            if (!in_array($status, ['Selesai', 'Diambil'], true)) {
                throw new RuntimeException('Kerjakan ulang hanya untuk pesanan Selesai atau Diambil.');
            }
            $pdo->prepare("UPDATE pesanan SET status_pesanan = 'Diproses', tgl_diambil = NULL WHERE id_pesanan = ?")->execute([$id]);
            $pesan = "$id dikerjakan ulang, status kembali Diproses. Tidak ada tagihan baru.";
        }
 
        // ---------- Aksi item: hanya boleh saat Diterima ----------
        elseif (in_array($aksi, ['tambah_item', 'ubah_item', 'hapus_item'], true)) {
            if ($status !== 'Diterima') {
                throw new RuntimeException("Item tidak bisa diubah karena pesanan sudah $status.");
            }
            $no = (int) ($_POST['no_item'] ?? 0);
 
            if ($aksi === 'tambah_item') {
                $layanan = ambil_layanan($pdo);
                $id_lyn = $_POST['id_layanan'] ?? '';
                $qty = (float) str_replace(',', '.', $_POST['jumlah'] ?? '0');
                if (!isset($layanan[$id_lyn])) throw new RuntimeException('Layanan tidak tersedia.');
                $err = cek_jumlah($layanan[$id_lyn], $qty);
                if ($err) throw new RuntimeException($err);
                $harga = $layanan[$id_lyn]['harga'];
                $cat = trim($_POST['catatan'] ?? '');
                $no_baru = $pdo->prepare("SELECT COALESCE(MAX(no_item), 0) + 1 FROM detail_pesanan WHERE id_pesanan = ?");
                $no_baru->execute([$id]);
                $pdo->prepare("INSERT INTO detail_pesanan (id_pesanan, no_item, id_layanan, jumlah_atau_berat, harga_saat_pesan, subtotal, catatan) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$id, $no_baru->fetchColumn(), $id_lyn, $qty, $harga, round($qty * $harga, 2), $cat === '' ? null : $cat]);
                $pesan = 'Item baru ditambahkan, total dihitung ulang.';
            }
 
            if ($aksi === 'ubah_item') {
                // Harga tetap pakai harga_saat_pesan (harga waktu pesanan dibuat)
                $stmt = $pdo->prepare("
                    SELECT d.harga_saat_pesan, l.nama_layanan, lk.minimal_berat, lk.harga_per_kg
                    FROM detail_pesanan d
                    JOIN layanan l ON l.id_layanan = d.id_layanan
                    LEFT JOIN layanan_kiloan lk ON lk.id_layanan = d.id_layanan
                    WHERE d.id_pesanan = ? AND d.no_item = ?
                ");
                $stmt->execute([$id, $no]);
                $d = $stmt->fetch();
                if (!$d) throw new RuntimeException('Item tidak ditemukan.');
                $l = ['nama' => $d['nama_layanan'], 'jenis' => $d['harga_per_kg'] !== null ? 'kiloan' : 'satuan', 'min' => (float) $d['minimal_berat']];
                $qty = (float) str_replace(',', '.', $_POST['jumlah'] ?? '0');
                $err = cek_jumlah($l, $qty);
                if ($err) throw new RuntimeException($err);
                $cat = trim($_POST['catatan'] ?? '');
                $pdo->prepare("UPDATE detail_pesanan SET jumlah_atau_berat = ?, subtotal = ?, catatan = ? WHERE id_pesanan = ? AND no_item = ?")
                    ->execute([$qty, round($qty * $d['harga_saat_pesan'], 2), $cat === '' ? null : $cat, $id, $no]);
                $pesan = "Item $no diperbarui, total dihitung ulang.";
            }
 
            if ($aksi === 'hapus_item') {
                $hitung = $pdo->prepare("SELECT COUNT(*) FROM detail_pesanan WHERE id_pesanan = ?");
                $hitung->execute([$id]);
                if ($hitung->fetchColumn() <= 1) {
                    throw new RuntimeException('Pesanan minimal punya 1 item. Kalau mau batal, hapus pesanannya.');
                }
                $pdo->prepare("DELETE FROM detail_pesanan WHERE id_pesanan = ? AND no_item = ?")->execute([$id, $no]);
                $pesan = "Item $no dihapus, total dihitung ulang.";
            }
 
            hitung_ulang($pdo, $id);
        }
 
        // ---------- Hapus pesanan ----------
        elseif ($aksi === 'hapus_pesanan') {
            if ($status !== 'Diterima' || (float) $p['jumlah_dibayar'] > 0) {
                throw new RuntimeException('Hanya pesanan Diterima yang belum dibayar sama sekali yang boleh dihapus.');
            }
            // Urutan penting: pembayaran dulu (RESTRICT), lalu detail & pesanan
            $pdo->prepare("DELETE FROM pembayaran WHERE id_pesanan = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM detail_pesanan WHERE id_pesanan = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM pesanan WHERE id_pesanan = ?")->execute([$id]);
            $pdo->commit();
            set_pesan('success', "Pesanan $id beserta item dan pembayarannya sudah dihapus.");
            header('Location: ' . BASE_URL . 'pesanan/');
            exit;
        } else {
            throw new RuntimeException('Aksi tidak dikenal.');
        }
 
        $pdo->commit();
        set_pesan('success', $pesan);
    } catch (PDOException $e) {
        // Error database (dicek duluan, karena PDOException adalah turunan RuntimeException): pesan asli hanya dicatat ke log
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Detail pesanan: ' . $e->getMessage());
        set_pesan('danger', 'Perubahan gagal disimpan, tidak ada data yang berubah. (kode ' . $e->getCode() . ')');
    } catch (RuntimeException $e) {
        // Error aturan bisnis: pesannya aman ditampilkan
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_pesan('danger', $e->getMessage());
    }
    header('Location: ' . $kembali);
    exit;
}
 
// =========================================
// 2. AMBIL DATA UNTUK TAMPILAN
// =========================================
try {
    $p = ambil_pesanan($pdo, $id);
    if (!$p) {
        set_pesan('danger', 'Pesanan tidak ditemukan.');
        header('Location: ' . BASE_URL . 'pesanan/');
        exit;
    }
    $stmt = $pdo->prepare("
        SELECT d.*, l.nama_layanan, (lk.id_layanan IS NOT NULL) AS kiloan
        FROM detail_pesanan d
        JOIN layanan l ON l.id_layanan = d.id_layanan
        LEFT JOIN layanan_kiloan lk ON lk.id_layanan = d.id_layanan
        WHERE d.id_pesanan = ?
        ORDER BY d.no_item
    ");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll();
    $layanan = ambil_layanan($pdo);
} catch (PDOException $e) {
    error_log('Detail pesanan tampil: ' . $e->getMessage());
    die('Maaf, detail pesanan belum bisa dimuat.');
}
 
$status   = $p['status_pesanan'];
$posisi   = array_search($status, $URUTAN, true);
$bisa_edit = $status === 'Diterima';
$sisa     = max((float) $p['total_biaya'] - (float) $p['jumlah_dibayar'], 0);
 
$judul      = 'Detail Pesanan ' . $p['id_pesanan'];
$subjudul   = 'Data dari tabel pesanan, detail_pesanan, dan pembayaran.';
$menu_aktif = 'pesanan';
require '../layouts/header.php';
?>
 
<a href="<?= BASE_URL ?>pesanan/" class="btn btn-outline-secondary mb-3"><i class="bi bi-arrow-left"></i> Kembali ke daftar</a>
 
<div class="row g-3">
    <div class="col-lg-8">
        <!-- Info pesanan + status -->
        <section class="panel h-auto mb-3">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                <div>
                    <div class="small text-muted">Pelanggan</div>
                    <div class="fs-5 fw-bold"><?= e($p['pelanggan']) ?></div>
                    <div class="small text-muted"><?= e($p['no_hp']) ?></div>
                </div>
                <?= badge($status) ?>
            </div>
            <div class="row g-3 small mb-3">
                <div class="col-6 col-md-3"><div class="text-muted">Penanggung jawab</div><div class="fw-semibold"><?= e($p['karyawan']) ?></div></div>
                <div class="col-6 col-md-3"><div class="text-muted">Tgl masuk</div><div class="fw-semibold"><?= tanggal($p['tgl_masuk']) ?></div></div>
                <div class="col-6 col-md-3"><div class="text-muted">Estimasi selesai</div><div class="fw-semibold"><?= tanggal($p['tgl_estimasi_selesai']) ?></div></div>
                <div class="col-6 col-md-3"><div class="text-muted">Tgl diambil</div><div class="fw-semibold"><?= $p['tgl_diambil'] ? tanggal($p['tgl_diambil']) : '<span class="text-muted fst-italic">belum diambil</span>' ?></div></div>
            </div>
 
            <!-- Langkah status -->
            <div class="row g-2 mb-3">
                <?php foreach ($URUTAN as $i => $s):
                    $warna = $i < $posisi ? 'bg-primary-subtle text-primary' : ($i === $posisi ? 'bg-primary text-white' : 'bg-light text-muted');
                ?>
                    <div class="col-3"><div class="rounded-3 p-2 <?= $warna ?>"><div class="small">Langkah <?= $i + 1 ?></div><div class="fw-bold"><?= $s ?></div></div></div>
                <?php endforeach; ?>
            </div>
 
            <div class="d-flex flex-wrap gap-2">
                <?php if ($posisi !== false && $posisi < 3): ?>
                    <form method="post" onsubmit="return confirm('Ubah status menjadi <?= $URUTAN[$posisi + 1] ?>?')">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="maju">
                        <button class="btn btn-primary">Jadikan <?= $URUTAN[$posisi + 1] ?></button>
                    </form>
                <?php endif; ?>
                <?php if (in_array($status, ['Selesai', 'Diambil'], true)): ?>
                    <form method="post" onsubmit="return confirm('Kerjakan ulang pesanan ini? Status kembali ke Diproses.')">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="ulang">
                        <button class="btn btn-outline-warning">Kerjakan ulang</button>
                    </form>
                <?php endif; ?>
                <?php if ($bisa_edit && (float) $p['jumlah_dibayar'] == 0): ?>
                    <form method="post" class="ms-auto" onsubmit="return confirm('Hapus pesanan <?= e($p['id_pesanan']) ?> beserta item dan pembayarannya?')">
                        <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_pesanan">
                        <button class="btn btn-outline-danger"><i class="bi bi-trash"></i> Hapus pesanan</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
 
        <!-- Item -->
        <section class="panel h-auto">
            <h5 class="panel-title">Item layanan</h5>
            <?php if (!$bisa_edit): ?>
                <div class="alert alert-secondary small">Item terkunci karena pesanan sudah <?= e($status) ?>. Item hanya bisa diubah selama status Diterima.</div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>No</th><th>Layanan</th><th>Jumlah</th><th>Harga saat pesan</th><th>Subtotal</th><th>Catatan</th><?= $bisa_edit ? '<th>Aksi</th>' : '' ?></tr></thead>
                    <tbody>
                        <?php foreach ($items as $it): $satuan = $it['kiloan'] ? 'kg' : 'item'; ?>
                            <tr>
                                <td><?= e($it['no_item']) ?></td>
                                <td><div class="fw-semibold"><?= e($it['nama_layanan']) ?></div><div class="small text-muted"><?= e($it['id_layanan']) ?></div></td>
                                <?php if ($bisa_edit): ?>
                                    <!-- form="..." menghubungkan input ke form di kolom Aksi -->
                                    <td><input type="number" step="<?= $it['kiloan'] ? '0.1' : '1' ?>" min="0" name="jumlah" form="ubah<?= e($it['no_item']) ?>" value="<?= e($it['jumlah_atau_berat'] + 0) ?>" class="form-control form-control-sm" style="width: 90px"> <?= $satuan ?></td>
                                <?php else: ?>
                                    <td><?= e($it['jumlah_atau_berat'] + 0) ?> <?= $satuan ?></td>
                                <?php endif; ?>
                                <td><?= rupiah($it['harga_saat_pesan']) ?>/<?= $satuan ?></td>
                                <td class="fw-semibold"><?= rupiah($it['subtotal']) ?></td>
                                <?php if ($bisa_edit): ?>
                                    <td><input type="text" name="catatan" form="ubah<?= e($it['no_item']) ?>" value="<?= e($it['catatan']) ?>" class="form-control form-control-sm" placeholder="opsional" style="min-width: 160px"></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <form method="post" id="ubah<?= e($it['no_item']) ?>">
                                                <?= csrf_field() ?><input type="hidden" name="aksi" value="ubah_item"><input type="hidden" name="no_item" value="<?= e($it['no_item']) ?>">
                                                <button class="btn btn-sm btn-outline-primary" title="Simpan perubahan item"><i class="bi bi-check-lg"></i></button>
                                            </form>
                                            <form method="post" onsubmit="return confirm('Hapus item <?= e($it['no_item']) ?>?')">
                                                <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_item"><input type="hidden" name="no_item" value="<?= e($it['no_item']) ?>">
                                                <button class="btn btn-sm btn-outline-danger" title="Hapus item"><i class="bi bi-trash"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                <?php else: ?>
                                    <td><?= $it['catatan'] !== null && $it['catatan'] !== '' ? e($it['catatan']) : '<span class="text-muted">-</span>' ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-end align-items-baseline gap-3 border-top pt-2">
                <span class="small text-muted">total_biaya = jumlah semua subtotal</span>
                <span class="fs-4 fw-bold"><?= rupiah($p['total_biaya']) ?></span>
            </div>
 
            <?php if ($bisa_edit): ?>
                <!-- Form tambah item -->
                <form method="post" class="border rounded-3 p-3 mt-3">
                    <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah_item">
                    <div class="fw-semibold mb-2">Tambah item</div>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <select name="id_layanan" class="form-select" required>
                                <?php foreach ($layanan as $lid => $l): ?>
                                    <option value="<?= e($lid) ?>"><?= e($l['nama']) ?> · <?= rupiah($l['harga']) ?>/<?= $l['jenis'] === 'kiloan' ? 'kg (min ' . ($l['min'] + 0) . ' kg)' : 'item' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2"><input type="number" name="jumlah" step="0.1" min="0" class="form-control" placeholder="Jumlah" required></div>
                        <div class="col-md-3"><input type="text" name="catatan" class="form-control" placeholder="Catatan (opsional)"></div>
                        <div class="col-md-2"><button class="btn btn-primary w-100 justify-content-center">Tambah</button></div>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </div>
 
    <!-- Pembayaran -->
    <div class="col-lg-4">
        <section class="panel h-auto">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="panel-title mb-0">Pembayaran</h5>
                <?= $p['status_bayar'] ? badge($p['status_bayar']) : '' ?>
            </div>
            <div class="small text-muted mb-3"><?= e($p['id_pembayaran']) ?> · <?= e($p['metode_bayar']) ?></div>
            <div class="d-flex justify-content-between mb-1"><span>Total biaya</span><strong><?= rupiah($p['total_biaya']) ?></strong></div>
            <div class="d-flex justify-content-between mb-1"><span>Sudah dibayar</span><strong><?= rupiah($p['jumlah_dibayar']) ?></strong></div>
            <div class="d-flex justify-content-between border-top pt-2 mb-3"><span class="fw-semibold">Sisa tagihan</span><span class="teks-merah"><?= rupiah($sisa) ?></span></div>
            <p class="small text-muted mb-0">Pencatatan uang masuk ada di menu Pembayaran (langkah berikutnya).</p>
        </section>
    </div>
</div>
 
<?php require '../layouts/footer.php'; ?>
 