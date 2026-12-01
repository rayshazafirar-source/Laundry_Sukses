<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// =========================================
// 1. PROSES FORM (hanya jalan kalau ada form yang dikirim dengan POST)
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';
 
    // ---------- SIMPAN (tambah atau edit) ----------
    if ($aksi === 'simpan') {
        $id     = trim($_POST['id_pelanggan'] ?? '');   // kosong = tambah baru
        $nama   = trim($_POST['nama'] ?? '');
        $no_hp  = trim($_POST['no_hp'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
 
        // Validasi di server (tidak cukup hanya di browser)
        $error = '';
        if ($nama === '' || mb_strlen($nama) > 100) {
            $error = 'Nama wajib diisi dan maksimal 100 karakter.';
        } elseif (!preg_match('/^(\+62|0)[0-9]{8,13}$/', $no_hp)) {
            $error = 'No HP harus angka, diawali 0 atau +62, panjang 9 sampai 14 digit.';
        } elseif (mb_strlen($alamat) > 255) {
            $error = 'Alamat maksimal 255 karakter.';
        }
 
        if ($error !== '') {
            set_pesan('danger', $error);
        } else {
            try {
                if ($id === '') {
                    // id_pelanggan tidak diisi, karena dibuat otomatis oleh database (SERIAL)
                    $stmt = $pdo->prepare("INSERT INTO pelanggan (nama, no_hp, alamat) VALUES (?, ?, ?) RETURNING id_pelanggan");
                    $stmt->execute([$nama, $no_hp, $alamat]);
                    set_pesan('success', "Pelanggan \"$nama\" berhasil ditambahkan dengan ID " . $stmt->fetchColumn() . '.');
                } else {
                    $stmt = $pdo->prepare("UPDATE pelanggan SET nama = ?, no_hp = ?, alamat = ? WHERE id_pelanggan = ?");
                    $stmt->execute([$nama, $no_hp, $alamat, $id]);
                    set_pesan('success', "Data pelanggan \"$nama\" berhasil diperbarui.");
                }
            } catch (PDOException $e) {
                error_log('Simpan pelanggan: ' . $e->getMessage());
                if ($e->getCode() === '23505') {
                    // 23505 = kode PostgreSQL untuk "data kembar" (unique / primary key bentrok)
                    set_pesan('danger', 'Gagal menyimpan: ada data yang bentrok (ID atau No HP sudah dipakai). Kirim screenshot ini ke Claude.');
                } else {
                    set_pesan('danger', 'Gagal menyimpan data pelanggan. Coba lagi.');
                }
            }
        }
    }
 
    // ---------- HAPUS ----------
    if ($aksi === 'hapus') {
        $id = (int) ($_POST['id_pelanggan'] ?? 0);
 
        // Cek dulu: pelanggan yang sudah punya pesanan tidak boleh dihapus (ON DELETE RESTRICT)
        $cek = $pdo->prepare("SELECT COUNT(*) FROM pesanan WHERE id_pelanggan = ?");
        $cek->execute([$id]);
        if ($cek->fetchColumn() > 0) {
            set_pesan('danger', 'Pelanggan ini sudah punya pesanan, jadi tidak bisa dihapus.');
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM pelanggan WHERE id_pelanggan = ?");
                $stmt->execute([$id]);
                set_pesan('success', 'Pelanggan berhasil dihapus.');
            } catch (PDOException $e) {
                error_log('Hapus pelanggan: ' . $e->getMessage());
                set_pesan('danger', 'Gagal menghapus pelanggan.');
            }
        }
    }
 
    // PRG (Post-Redirect-Get): pindah ke halaman biasa supaya
    // kalau browser di-refresh, form tidak terkirim dua kali.
    header('Location: ' . BASE_URL . 'pelanggan/');
    exit;
}
 
// =========================================
// 2. AMBIL DATA UNTUK DITAMPILKAN
// =========================================
$cari = trim($_GET['cari'] ?? '');
try {
    $stmt = $pdo->prepare("
        SELECT pl.id_pelanggan, pl.nama, pl.no_hp, pl.alamat,
               COUNT(ps.id_pesanan) AS jumlah_pesanan
        FROM pelanggan pl
        LEFT JOIN pesanan ps ON ps.id_pelanggan = pl.id_pelanggan
        WHERE pl.nama ILIKE ? OR pl.no_hp ILIKE ? OR COALESCE(pl.alamat, '') ILIKE ?
        GROUP BY pl.id_pelanggan
        ORDER BY pl.id_pelanggan
    ");
    $pola = '%' . $cari . '%';
    $stmt->execute([$pola, $pola, $pola]);
    $daftar = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Daftar pelanggan: ' . $e->getMessage());
    die('Maaf, data pelanggan belum bisa dimuat.');
}
 
// =========================================
// 3. TAMPILAN
// =========================================
$judul      = 'Data Pelanggan';
$subjudul   = 'Tambah, ubah, dan hapus data pelanggan.';
$menu_aktif = 'pelanggan';
require '../layouts/header.php';
?>
 
<section class="panel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <!-- Form cari pakai GET, karena hanya membaca data -->
        <form method="get" class="d-flex gap-2">
            <input type="search" name="cari" value="<?= e($cari) ?>" class="form-control" placeholder="Cari nama, no HP, alamat">
            <button class="btn btn-outline-secondary">Cari</button>
        </form>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalForm" onclick="isiForm()">
            <i class="bi bi-plus-lg"></i> Tambah Pelanggan
        </button>
    </div>
 
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr><th>ID</th><th>Nama</th><th>No HP</th><th>Alamat</th><th>Pesanan</th><th>Aksi</th></tr>
            </thead>
            <tbody>
                <?php if (empty($daftar)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada data pelanggan.</td></tr>
                <?php endif; ?>
                <?php foreach ($daftar as $p): ?>
                    <tr>
                        <td class="text-muted"><?= e($p['id_pelanggan']) ?></td>
                        <td class="fw-semibold"><?= e($p['nama']) ?></td>
                        <td><?= e($p['no_hp']) ?></td>
                        <td><?= $p['alamat'] !== null && $p['alamat'] !== '' ? e($p['alamat']) : '<span class="text-muted fst-italic">belum diisi</span>' ?></td>
                        <td><?= (int) $p['jumlah_pesanan'] ?> pesanan</td>
                        <td>
                            <div class="d-flex gap-1">
                                <!-- Tombol edit: data pelanggan dititipkan di atribut data-*, lalu dipakai JavaScript untuk mengisi form -->
                                <button class="btn btn-sm btn-outline-secondary" title="Edit"
                                    data-bs-toggle="modal" data-bs-target="#modalForm"
                                    data-id="<?= e($p['id_pelanggan']) ?>"
                                    data-nama="<?= e($p['nama']) ?>"
                                    data-hp="<?= e($p['no_hp']) ?>"
                                    data-alamat="<?= e($p['alamat']) ?>"
                                    onclick="isiForm(this)"><i class="bi bi-pencil"></i></button>
 
                                <?php if ($p['jumlah_pesanan'] > 0): ?>
                                    <button class="btn btn-sm btn-outline-secondary" disabled title="Sudah punya pesanan, tidak bisa dihapus"><i class="bi bi-trash"></i></button>
                                <?php else: ?>
                                    <!-- Hapus selalu lewat POST + konfirmasi, tidak lewat link biasa -->
                                    <form method="post" onsubmit="return confirm('Hapus pelanggan <?= e($p['nama']) ?>?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_pelanggan" value="<?= e($p['id_pelanggan']) ?>">
                                        <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="small text-muted mb-0">Pelanggan yang sudah punya pesanan tidak bisa dihapus (ON DELETE RESTRICT).</p>
</section>
 
<!-- ========== MODAL FORM TAMBAH / EDIT ========== -->
<div class="modal fade" id="modalForm" tabindex="-1" aria-labelledby="judulModal" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="id_pelanggan" id="f_id">
            <div class="modal-header">
                <h5 class="modal-title" id="judulModal">Tambah Pelanggan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_nama">Nama</label>
                    <input type="text" class="form-control" name="nama" id="f_nama" maxlength="100" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_hp">No HP</label>
                    <input type="tel" class="form-control" name="no_hp" id="f_hp" placeholder="08xxxxxxxxxx" required>
                    <div class="form-text">Dipakai pelanggan untuk cek status pesanan.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_alamat">Alamat</label>
                    <input type="text" class="form-control" name="alamat" id="f_alamat" maxlength="255" placeholder="Boleh dikosongkan">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </div>
        </form>
    </div>
</div>
 
<script>
// Mengisi form modal. Kalau tombol edit yang diklik, form diisi data lama.
// Kalau tombol tambah yang diklik (tanpa tombol), form dikosongkan.
function isiForm(tombol) {
    const d = tombol ? tombol.dataset : {};
    document.getElementById('f_id').value     = d.id || '';
    document.getElementById('f_nama').value   = d.nama || '';
    document.getElementById('f_hp').value     = d.hp || '';
    document.getElementById('f_alamat').value = d.alamat || '';
    document.getElementById('judulModal').textContent = d.id ? 'Edit Pelanggan #' + d.id : 'Tambah Pelanggan';
}
</script>
 
<?php require '../layouts/footer.php'; ?>
 