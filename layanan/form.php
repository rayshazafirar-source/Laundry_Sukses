<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// form.php          -> tambah layanan baru
// form.php?id=LYN-1 -> edit layanan
$id_edit = trim($_GET['id'] ?? '');
$error = '';
 
// Ambil nilai jenis_layanan yang sudah dipakai di database (supaya penulisannya sama persis,
// misal "Kiloan" atau "kiloan", jadi aman terhadap CHECK constraint)
function nilai_jenis($pdo, $tabel_anak, $cadangan)
{
    $v = $pdo->query("SELECT l.jenis_layanan FROM layanan l JOIN $tabel_anak a ON a.id_layanan = l.id_layanan LIMIT 1")->fetchColumn();
    return $v !== false ? $v : $cadangan;
}
 
try {
    $data = null;
    if ($id_edit !== '') {
        $stmt = $pdo->prepare("
            SELECT l.*, k.harga_per_kg, k.minimal_berat, k.estimasi_hari, s.jenis_item, s.harga_per_item
            FROM layanan l
            LEFT JOIN layanan_kiloan k ON k.id_layanan = l.id_layanan
            LEFT JOIN layanan_satuan s ON s.id_layanan = l.id_layanan
            WHERE l.id_layanan = ?
        ");
        $stmt->execute([$id_edit]);
        $data = $stmt->fetch();
        if (!$data) {
            set_pesan('danger', 'Layanan tidak ditemukan.');
            header('Location: ' . BASE_URL . 'layanan/');
            exit;
        }
        $data['jenis'] = $data['harga_per_kg'] !== null ? 'kiloan' : 'satuan';
    }
    $max = $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(id_layanan FROM 5) AS INTEGER)), 0) FROM layanan WHERE id_layanan ~ '^LYN-[0-9]+$'")->fetchColumn();
} catch (PDOException $e) {
    error_log('Form layanan: ' . $e->getMessage());
    die('Maaf, form layanan belum bisa dimuat.');
}
$id_baru = 'LYN-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
 
// =========================================
// PROSES SIMPAN
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
    // Saat edit, jenis diambil dari database (tidak bisa diubah lewat form)
    $jenis = $data ? $data['jenis'] : (($_POST['jenis'] ?? '') === 'satuan' ? 'satuan' : 'kiloan');
    $nama  = trim($_POST['nama_layanan'] ?? '');
    $harga = (float) ($_POST['harga'] ?? 0);
    $min   = (float) str_replace(',', '.', $_POST['minimal_berat'] ?? '0');
    $hari  = (int) ($_POST['estimasi_hari'] ?? 0);
    $item  = trim($_POST['jenis_item'] ?? '');
 
    if ($nama === '' || mb_strlen($nama) > 100) {
        $error = 'Nama layanan wajib diisi, maksimal 100 karakter.';
    } elseif ($harga <= 0) {
        $error = 'Harga harus lebih dari 0.';
    } elseif ($jenis === 'kiloan' && $min <= 0) {
        $error = 'Minimal berat harus lebih dari 0 kg.';
    } elseif ($jenis === 'kiloan' && $hari <= 0) {
        $error = 'Estimasi hari minimal 1.';
    } elseif ($jenis === 'satuan' && $item === '') {
        $error = 'Jenis item wajib diisi.';
    }
 
    if ($error === '') {
        try {
            // layanan + tabel anaknya disimpan sekaligus dalam 1 transaksi
            $pdo->beginTransaction();
            if ($data) {
                $id = $data['id_layanan'];
                $pdo->prepare("UPDATE layanan SET nama_layanan = ? WHERE id_layanan = ?")->execute([$nama, $id]);
                if ($jenis === 'kiloan') {
                    $pdo->prepare("UPDATE layanan_kiloan SET harga_per_kg = ?, minimal_berat = ?, estimasi_hari = ? WHERE id_layanan = ?")->execute([$harga, $min, $hari, $id]);
                } else {
                    $pdo->prepare("UPDATE layanan_satuan SET jenis_item = ?, harga_per_item = ? WHERE id_layanan = ?")->execute([$item, $harga, $id]);
                }
                $pesan = "Layanan $id diperbarui. Pesanan lama tetap memakai harga lamanya (harga_saat_pesan).";
            } else {
                $id = $id_baru;
                $nilai = $jenis === 'kiloan' ? nilai_jenis($pdo, 'layanan_kiloan', 'Kiloan') : nilai_jenis($pdo, 'layanan_satuan', 'Satuan');
                $pdo->prepare("INSERT INTO layanan (id_layanan, nama_layanan, jenis_layanan, status_layanan) VALUES (?, ?, ?, 'Tersedia')")->execute([$id, $nama, $nilai]);
                if ($jenis === 'kiloan') {
                    $pdo->prepare("INSERT INTO layanan_kiloan (id_layanan, harga_per_kg, minimal_berat, estimasi_hari) VALUES (?, ?, ?, ?)")->execute([$id, $harga, $min, $hari]);
                } else {
                    $pdo->prepare("INSERT INTO layanan_satuan (id_layanan, jenis_item, harga_per_item) VALUES (?, ?, ?)")->execute([$id, $item, $harga]);
                }
                $pesan = "Layanan $id ($nama) berhasil ditambahkan.";
            }
            $pdo->commit();
            set_pesan('success', $pesan);
            header('Location: ' . BASE_URL . 'layanan/?tab=' . $jenis);
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Simpan layanan: ' . $e->getMessage());
            $error = 'Layanan gagal disimpan, tidak ada data yang berubah. (kode ' . $e->getCode() . ')';
        }
    }
}
 
// Nilai yang ditampilkan di form (isian lama kalau error, data database kalau edit)
$v = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [
    'nama_layanan'  => $data['nama_layanan'] ?? '',
    'harga'         => $data ? ($data['jenis'] === 'kiloan' ? $data['harga_per_kg'] : $data['harga_per_item']) + 0 : '',
    'minimal_berat' => isset($data['minimal_berat']) ? $data['minimal_berat'] + 0 : '',
    'estimasi_hari' => $data['estimasi_hari'] ?? '',
    'jenis_item'    => $data['jenis_item'] ?? '',
    'jenis'         => $data['jenis'] ?? 'kiloan',
];
$jenis_awal = $data ? $data['jenis'] : (($v['jenis'] ?? 'kiloan') === 'satuan' ? 'satuan' : 'kiloan');
 
$judul      = $data ? 'Edit Layanan ' . $data['id_layanan'] : 'Tambah Layanan';
$subjudul   = 'Disimpan ke tabel layanan dan layanan_kiloan atau layanan_satuan sekaligus.';
$menu_aktif = 'layanan';
require '../layouts/header.php';
?>
 
<a href="<?= BASE_URL ?>layanan/" class="btn btn-outline-secondary mb-3"><i class="bi bi-arrow-left"></i> Kembali</a>
 
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>
 
<form method="post" class="panel h-auto" style="max-width: 720px">
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label fw-semibold">ID Layanan</label>
        <input type="text" class="form-control" value="<?= e($data ? $data['id_layanan'] : $id_baru) ?>" readonly>
        <div class="form-text"><?= $data ? 'ID tidak bisa diubah.' : 'Dibuat otomatis.' ?></div>
    </div>
 
    <div class="mb-3">
        <label class="form-label fw-semibold">Jenis layanan</label>
        <div class="d-flex gap-3">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="jenis" id="j_kiloan" value="kiloan" <?= $jenis_awal === 'kiloan' ? 'checked' : '' ?> <?= $data ? 'disabled' : '' ?> onchange="aturJenis()">
                <label class="form-check-label" for="j_kiloan">Kiloan (per kg)</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="jenis" id="j_satuan" value="satuan" <?= $jenis_awal === 'satuan' ? 'checked' : '' ?> <?= $data ? 'disabled' : '' ?> onchange="aturJenis()">
                <label class="form-check-label" for="j_satuan">Satuan (per item)</label>
            </div>
        </div>
        <?php if ($data): ?><div class="form-text">Jenis tidak bisa diubah saat edit, supaya satu layanan tidak punya dua jenis.</div><?php endif; ?>
    </div>
 
    <div class="mb-3">
        <label class="form-label fw-semibold" for="nama_layanan">Nama layanan</label>
        <input type="text" class="form-control" name="nama_layanan" id="nama_layanan" maxlength="100" value="<?= e($v['nama_layanan'] ?? '') ?>" required>
    </div>
 
    <div class="mb-3">
        <label class="form-label fw-semibold" for="harga" id="labelHarga">Harga per kg (Rp)</label>
        <input type="number" class="form-control" name="harga" id="harga" min="1" step="1" value="<?= e($v['harga'] ?? '') ?>" required>
    </div>
 
    <div id="bagianKiloan" class="row g-3 mb-3">
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="minimal_berat">Minimal berat (kg)</label>
            <input type="number" class="form-control" name="minimal_berat" id="minimal_berat" min="0.1" step="0.1" value="<?= e($v['minimal_berat'] ?? '') ?>">
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="estimasi_hari">Estimasi selesai (hari)</label>
            <input type="number" class="form-control" name="estimasi_hari" id="estimasi_hari" min="1" step="1" value="<?= e($v['estimasi_hari'] ?? '') ?>">
        </div>
    </div>
 
    <div id="bagianSatuan" class="mb-3">
        <label class="form-label fw-semibold" for="jenis_item">Jenis item</label>
        <input type="text" class="form-control" name="jenis_item" id="jenis_item" placeholder="misal: Tas ransel" value="<?= e($v['jenis_item'] ?? '') ?>">
    </div>
 
    <div class="alert alert-primary small">Layanan baru otomatis berstatus Tersedia.<?= $data ? ' Mengubah harga tidak mengubah pesanan lama, karena pesanan menyimpan harga_saat_pesan.' : '' ?></div>
    <button class="btn btn-primary">Simpan Layanan</button>
</form>
 
<script>
// Tampilkan kolom sesuai jenis yang dipilih
function aturJenis() {
    const kiloan = document.getElementById('j_kiloan').checked;
    document.getElementById('bagianKiloan').style.display = kiloan ? '' : 'none';
    document.getElementById('bagianSatuan').style.display = kiloan ? 'none' : '';
    document.getElementById('labelHarga').textContent = kiloan ? 'Harga per kg (Rp)' : 'Harga per item (Rp)';
    document.getElementById('minimal_berat').required = kiloan;
    document.getElementById('estimasi_hari').required = kiloan;
    document.getElementById('jenis_item').required = !kiloan;
}
aturJenis();
</script>
 
<?php require '../layouts/footer.php'; ?>
 