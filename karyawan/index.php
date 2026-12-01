<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// Daftar jabatan: gabungan jabatan yang sudah ada di database + jabatan standar
$jabatan_std = ['Kasir', 'Operator Cuci', 'Operator Setrika', 'Operator Jemur'];
 
// =========================================
// 1. PROSES FORM
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    $aksi = $_POST['aksi'] ?? '';
 
    try {
        if ($aksi === 'simpan') {
            $mode    = $_POST['mode'] ?? 'tambah';          // 'tambah' atau 'edit'
            $id      = strtoupper(trim($_POST['id_karyawan'] ?? ''));
            $nama    = trim($_POST['nama'] ?? '');
            $no_hp   = trim($_POST['no_hp'] ?? '');
            $jabatan = trim($_POST['jabatan'] ?? '');
 
            if (!preg_match('/^KRY-[0-9]{3,6}$/', $id)) {
                throw new RuntimeException('ID karyawan harus berformat KRY-001.');
            } elseif ($nama === '' || mb_strlen($nama) > 100) {
                throw new RuntimeException('Nama wajib diisi dan maksimal 100 karakter.');
            } elseif (!preg_match('/^(\+62|0)[0-9]{8,13}$/', $no_hp)) {
                throw new RuntimeException('No HP harus angka, diawali 0 atau +62, panjang 9 sampai 14 digit.');
            } elseif ($jabatan === '' || mb_strlen($jabatan) > 50) {
                throw new RuntimeException('Pilih jabatan.');
            }
 
            if ($mode === 'tambah') {
                $cek = $pdo->prepare("SELECT COUNT(*) FROM karyawan WHERE id_karyawan = ?");
                $cek->execute([$id]);
                if ($cek->fetchColumn() > 0) {
                    throw new RuntimeException("ID $id sudah dipakai karyawan lain.");
                }
                $pdo->prepare("INSERT INTO karyawan (id_karyawan, nama, no_hp_karyawan, jabatan) VALUES (?, ?, ?, ?)")
                    ->execute([$id, $nama, $no_hp, $jabatan]);
                set_pesan('success', "Karyawan $id ($nama) berhasil ditambahkan.");
            } else {
                // Saat edit, ID TIDAK diubah (ID dipakai di tabel pesanan)
                $pdo->prepare("UPDATE karyawan SET nama = ?, no_hp_karyawan = ?, jabatan = ? WHERE id_karyawan = ?")
                    ->execute([$nama, $no_hp, $jabatan, $id]);
                set_pesan('success', "Data karyawan $id berhasil diperbarui.");
            }
        }
 
        if ($aksi === 'hapus') {
            $id = $_POST['id_karyawan'] ?? '';
            $cek = $pdo->prepare("SELECT COUNT(*) FROM pesanan WHERE id_karyawan = ?");
            $cek->execute([$id]);
            if ($cek->fetchColumn() > 0) {
                throw new RuntimeException('Karyawan ini pernah menangani pesanan, jadi tidak bisa dihapus.');
            }
            $pdo->prepare("DELETE FROM karyawan WHERE id_karyawan = ?")->execute([$id]);
            set_pesan('success', "Karyawan $id dihapus.");
        }
    } catch (PDOException $e) {
        error_log('Karyawan: ' . $e->getMessage());
        set_pesan('danger', 'Data karyawan gagal disimpan. (kode ' . $e->getCode() . ')');
    } catch (RuntimeException $e) {
        set_pesan('danger', $e->getMessage());
    }
    header('Location: ' . BASE_URL . 'karyawan/');
    exit;
}
 
// =========================================
// 2. AMBIL DATA
// =========================================
try {
    $daftar = $pdo->query("
        SELECT k.id_karyawan, k.nama, k.no_hp_karyawan, k.jabatan, COUNT(ps.id_pesanan) AS jumlah_pesanan
        FROM karyawan k
        LEFT JOIN pesanan ps ON ps.id_karyawan = k.id_karyawan
        GROUP BY k.id_karyawan
        ORDER BY k.id_karyawan
    ")->fetchAll();
    $max = $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(id_karyawan FROM 5) AS INTEGER)), 0) FROM karyawan WHERE id_karyawan ~ '^KRY-[0-9]+$'")->fetchColumn();
} catch (PDOException $e) {
    error_log('Daftar karyawan: ' . $e->getMessage());
    die('Maaf, data karyawan belum bisa dimuat.');
}
$id_saran = 'KRY-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
$jabatan_list = array_values(array_unique(array_merge($jabatan_std, array_column($daftar, 'jabatan'))));
 
$judul      = 'Data Karyawan';
$subjudul   = 'Karyawan yang menjadi penanggung jawab pesanan.';
$menu_aktif = 'karyawan';
require '../layouts/header.php';
?>
 
<section class="panel h-auto">
    <div class="d-flex justify-content-end mb-3">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalForm" onclick="isiForm()">
            <i class="bi bi-plus-lg"></i> Tambah Karyawan
        </button>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead><tr><th>ID</th><th>Nama</th><th>No HP</th><th>Jabatan</th><th>Pesanan Ditangani</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($daftar as $k): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($k['id_karyawan']) ?></td>
                        <td class="fw-semibold"><?= e($k['nama']) ?></td>
                        <td><?= e($k['no_hp_karyawan']) ?></td>
                        <td><span class="badge-status st-diterima"><?= e($k['jabatan']) ?></span></td>
                        <td><?= (int) $k['jumlah_pesanan'] ?> pesanan</td>
                        <td>
                            <div class="d-flex gap-1">
                                <button class="btn btn-sm btn-outline-secondary" title="Edit"
                                    data-bs-toggle="modal" data-bs-target="#modalForm"
                                    data-id="<?= e($k['id_karyawan']) ?>" data-nama="<?= e($k['nama']) ?>"
                                    data-hp="<?= e($k['no_hp_karyawan']) ?>" data-jabatan="<?= e($k['jabatan']) ?>"
                                    onclick="isiForm(this)"><i class="bi bi-pencil"></i></button>
                                <?php if ($k['jumlah_pesanan'] > 0): ?>
                                    <button class="btn btn-sm btn-outline-secondary" disabled title="Pernah menangani pesanan"><i class="bi bi-trash"></i></button>
                                <?php else: ?>
                                    <form method="post" onsubmit="return confirm('Hapus karyawan <?= e($k['nama']) ?>?')">
                                        <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id_karyawan" value="<?= e($k['id_karyawan']) ?>">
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
    <p class="small text-muted mb-0">Karyawan yang pernah menangani pesanan tidak bisa dihapus (ON DELETE RESTRICT), supaya laporan kinerja tetap utuh.</p>
</section>
 
<div class="modal fade" id="modalForm" tabindex="-1" aria-labelledby="judulModal" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="mode" id="f_mode" value="tambah">
            <div class="modal-header">
                <h5 class="modal-title" id="judulModal">Tambah Karyawan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_id">ID Karyawan</label>
                    <input type="text" class="form-control" name="id_karyawan" id="f_id" required>
                    <div class="form-text" id="f_id_info"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_nama">Nama</label>
                    <input type="text" class="form-control" name="nama" id="f_nama" maxlength="100" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_hp">No HP</label>
                    <input type="tel" class="form-control" name="no_hp" id="f_hp" placeholder="08xxxxxxxxxx" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="f_jabatan">Jabatan</label>
                    <select class="form-select" name="jabatan" id="f_jabatan">
                        <?php foreach ($jabatan_list as $j): ?><option><?= e($j) ?></option><?php endforeach; ?>
                    </select>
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
// Tombol tambah: form kosong + saran ID. Tombol edit: isi data lama, ID dikunci (readonly).
function isiForm(tombol) {
    const d = tombol ? tombol.dataset : {};
    const edit = !!d.id;
    const id = document.getElementById('f_id');
    document.getElementById('f_mode').value = edit ? 'edit' : 'tambah';
    id.value = edit ? d.id : <?= json_encode($id_saran) ?>;
    id.readOnly = edit;
    document.getElementById('f_id_info').textContent = edit ? 'ID tidak bisa diubah karena dipakai di tabel pesanan.' : 'Saran ID berikutnya. Format KRY-xxx dan harus unik.';
    document.getElementById('f_nama').value = d.nama || '';
    document.getElementById('f_hp').value = d.hp || '';
    document.getElementById('f_jabatan').value = d.jabatan || 'Kasir';
    document.getElementById('judulModal').textContent = edit ? 'Edit Karyawan ' + d.id : 'Tambah Karyawan';
}
</script>
 
<?php require '../layouts/footer.php'; ?>
 