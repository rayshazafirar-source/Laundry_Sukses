<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
 
// =========================================
// 1. DATA UNTUK PILIHAN DI FORM
// =========================================
try {
    $pelanggan = $pdo->query("SELECT id_pelanggan, nama, no_hp FROM pelanggan ORDER BY nama")->fetchAll();
    $karyawan  = $pdo->query("SELECT id_karyawan, nama, jabatan FROM karyawan WHERE jabatan = 'Kasir' ORDER BY id_karyawan")->fetchAll();
 
    // Layanan yang statusnya Tersedia saja.
    // LEFT JOIN ke kedua tabel anak: kalau ada baris di layanan_kiloan berarti kiloan,
    // kalau ada di layanan_satuan berarti satuan.
    $rows = $pdo->query("
        SELECT l.id_layanan, l.nama_layanan,
               lk.harga_per_kg, lk.minimal_berat, lk.estimasi_hari,
               ls.harga_per_item, ls.jenis_item
        FROM layanan l
        LEFT JOIN layanan_kiloan lk ON lk.id_layanan = l.id_layanan
        LEFT JOIN layanan_satuan ls ON ls.id_layanan = l.id_layanan
        WHERE l.status_layanan = 'Tersedia'
        ORDER BY l.id_layanan
    ")->fetchAll();
} catch (PDOException $e) {
    error_log('Form pesanan: ' . $e->getMessage());
    die('Maaf, data untuk form pesanan belum bisa dimuat.');
}
 
// Susun layanan jadi array: id => info lengkap
$layanan = [];
foreach ($rows as $r) {
    $kiloan = $r['harga_per_kg'] !== null;
    $layanan[$r['id_layanan']] = [
        'id'    => $r['id_layanan'],
        'nama'  => $r['nama_layanan'],
        'jenis' => $kiloan ? 'kiloan' : 'satuan',
        'harga' => (float) ($kiloan ? $r['harga_per_kg'] : $r['harga_per_item']),
        'min'   => $kiloan ? (float) $r['minimal_berat'] : 1,
        'hari'  => $kiloan ? (int) $r['estimasi_hari'] : 2,
    ];
}
 
$metode_list = ['Tunai', 'Transfer Bank', 'QRIS'];
$error = '';
$lama  = $_POST;   // isian lama, supaya form tidak kosong lagi kalau ada error
 
// =========================================
// 2. PROSES SIMPAN
// =========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();
 
    $id_pelanggan = (int) ($_POST['id_pelanggan'] ?? 0);
    $id_karyawan  = trim($_POST['id_karyawan'] ?? '');
    $tgl_masuk    = $_POST['tgl_masuk'] ?? '';
    $tgl_estimasi = $_POST['tgl_estimasi'] ?? '';
    $metode       = $_POST['metode_bayar'] ?? '';
    $item_layanan = $_POST['item_layanan'] ?? [];
    $item_jumlah  = $_POST['item_jumlah'] ?? [];
    $item_catatan = $_POST['item_catatan'] ?? [];
 
    // ---- Validasi data utama ----
    $id_pel_valid = in_array($id_pelanggan, array_map('intval', array_column($pelanggan, 'id_pelanggan')), true);
    $id_kar_valid = in_array($id_karyawan, array_column($karyawan, 'id_karyawan'), true);
    $tgl_ok = DateTime::createFromFormat('Y-m-d', $tgl_masuk) && DateTime::createFromFormat('Y-m-d', $tgl_estimasi);
 
    if (!$id_pel_valid) {
        $error = 'Pilih pelanggan yang ada di daftar.';
    } elseif (!$id_kar_valid) {
        $error = 'Pilih kasir yang ada di daftar.';
    } elseif (!$tgl_ok) {
        $error = 'Tanggal masuk dan estimasi selesai wajib diisi.';
    } elseif ($tgl_estimasi < $tgl_masuk) {
        $error = 'Estimasi selesai tidak boleh sebelum tanggal masuk.';
    } elseif (!in_array($metode, $metode_list, true)) {
        $error = 'Pilih metode bayar.';
    } elseif (!is_array($item_layanan) || count($item_layanan) === 0) {
        $error = 'Pesanan minimal punya 1 item.';
    }
 
    // ---- Validasi setiap item + hitung subtotal DI SERVER ----
    // (harga diambil dari database, bukan dari browser, supaya tidak bisa diakali)
    $items = [];
    $total = 0;
    if ($error === '') {
        foreach ($item_layanan as $i => $id_lyn) {
            $no  = $i + 1;
            $qty = (float) str_replace(',', '.', $item_jumlah[$i] ?? '0');
            $cat = trim($item_catatan[$i] ?? '');
 
            if (!isset($layanan[$id_lyn])) {
                $error = "Item $no: layanan tidak tersedia.";
                break;
            }
            $l = $layanan[$id_lyn];
            if ($qty <= 0) {
                $error = "Item $no: jumlah/berat harus lebih dari 0.";
                break;
            }
            if ($l['jenis'] === 'kiloan' && $qty < $l['min']) {
                $error = "Item $no: berat minimal {$l['nama']} adalah {$l['min']} kg.";
                break;
            }
            if ($l['jenis'] === 'satuan' && floor($qty) != $qty) {
                $error = "Item $no: jumlah item harus bilangan bulat.";
                break;
            }
            $subtotal = round($qty * $l['harga'], 2);
            $total += $subtotal;
            $items[] = [$id_lyn, $qty, $l['harga'], $subtotal, $cat === '' ? null : $cat];
        }
    }
 
    // ---- Simpan ke 3 tabel dalam SATU TRANSAKSI ----
    // Transaksi = semua berhasil, atau semua dibatalkan. Tidak ada pesanan "setengah jadi".
    if ($error === '') {
        try {
            $pdo->beginTransaction();
 
            // Kunci tabel sebentar supaya dua kasir tidak dapat nomor ID yang sama
            $pdo->exec("LOCK TABLE pesanan IN SHARE ROW EXCLUSIVE MODE");
 
            // Buat ID berikutnya: ORD-005 -> ORD-006
            $max_ord = $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(id_pesanan FROM 5) AS INTEGER)), 0) FROM pesanan WHERE id_pesanan ~ '^ORD-[0-9]+$'")->fetchColumn();
            $max_pay = $pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(id_pembayaran FROM 5) AS INTEGER)), 0) FROM pembayaran WHERE id_pembayaran ~ '^PAY-[0-9]+$'")->fetchColumn();
            $id_pesanan    = 'ORD-' . str_pad($max_ord + 1, 3, '0', STR_PAD_LEFT);
            $id_pembayaran = 'PAY-' . str_pad($max_pay + 1, 3, '0', STR_PAD_LEFT);
 
            // a) tabel pesanan (status awal Diterima, tgl_diambil masih kosong)
            $stmt = $pdo->prepare("
                INSERT INTO pesanan (id_pesanan, id_pelanggan, id_karyawan, tgl_masuk, tgl_estimasi_selesai, tgl_diambil, status_pesanan, total_biaya)
                VALUES (?, ?, ?, ?, ?, NULL, 'Diterima', ?)
            ");
            $stmt->execute([$id_pesanan, $id_pelanggan, $id_karyawan, $tgl_masuk, $tgl_estimasi, $total]);
 
            // b) tabel detail_pesanan (satu baris per item, no_item 1, 2, 3, ...)
            $stmt = $pdo->prepare("
                INSERT INTO detail_pesanan (id_pesanan, no_item, id_layanan, jumlah_atau_berat, harga_saat_pesan, subtotal, catatan)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($items as $n => [$id_lyn, $qty, $harga, $subtotal, $cat]) {
                $stmt->execute([$id_pesanan, $n + 1, $id_lyn, $qty, $harga, $subtotal, $cat]);
            }
 
            // c) tabel pembayaran (belum ada uang masuk)
            $stmt = $pdo->prepare("
                INSERT INTO pembayaran (id_pembayaran, id_pesanan, tgl_bayar, metode_bayar, jumlah_dibayar, status_bayar)
                VALUES (?, ?, NULL, ?, 0, 'belum dibayar')
            ");
            $stmt->execute([$id_pembayaran, $id_pesanan, $metode]);
 
            $pdo->commit();   // simpan permanen
            set_pesan('success', "Pesanan $id_pesanan berhasil disimpan (" . count($items) . " item, total " . rupiah($total) . "). Pembayaran $id_pembayaran dibuat dengan status belum dibayar.");
            header('Location: ' . BASE_URL . 'pesanan/');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();   // batalkan semuanya
            }
            error_log('Simpan pesanan: ' . $e->getMessage());
            $error = 'Pesanan gagal disimpan, tidak ada data yang masuk. Kirim screenshot ini ke Claude. (kode ' . $e->getCode() . ')';
        }
    }
}
 
// =========================================
// 3. TAMPILAN
// =========================================
$hari_ini = date('Y-m-d');
$judul      = 'Buat Pesanan Baru';
$subjudul   = 'Sekali simpan mengisi tabel pesanan, detail_pesanan, dan pembayaran.';
$menu_aktif = 'pesanan';
require '../layouts/header.php';
?>
 
<?php if ($error !== ''): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>
 
<form method="post" id="formPesanan">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <!-- Data pesanan -->
            <section class="panel h-auto mb-3">
                <h5 class="panel-title">1. Data pesanan</h5>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="id_pelanggan">Pelanggan</label>
                        <select class="form-select" name="id_pelanggan" id="id_pelanggan" required>
                            <option value="">-- pilih pelanggan --</option>
                            <?php foreach ($pelanggan as $p): ?>
                                <option value="<?= e($p['id_pelanggan']) ?>" <?= ($lama['id_pelanggan'] ?? '') == $p['id_pelanggan'] ? 'selected' : '' ?>>
                                    <?= e($p['nama']) ?> (<?= e($p['no_hp']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Pelanggan baru? Tambahkan dulu di <a href="<?= BASE_URL ?>pelanggan/">menu Pelanggan</a>.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="id_karyawan">Kasir yang menerima</label>
                        <select class="form-select" name="id_karyawan" id="id_karyawan" required>
                            <option value="">-- pilih kasir --</option>
                            <?php foreach ($karyawan as $k): ?>
                                <option value="<?= e($k['id_karyawan']) ?>" <?= ($lama['id_karyawan'] ?? '') === $k['id_karyawan'] ? 'selected' : '' ?>>
                                    <?= e($k['id_karyawan']) ?> · <?= e($k['nama']) ?> (<?= e($k['jabatan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="tgl_masuk">Tanggal masuk</label>
                        <input type="date" class="form-control" name="tgl_masuk" id="tgl_masuk" value="<?= e($lama['tgl_masuk'] ?? $hari_ini) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="tgl_estimasi">Estimasi selesai</label>
                        <input type="date" class="form-control" name="tgl_estimasi" id="tgl_estimasi" value="<?= e($lama['tgl_estimasi'] ?? '') ?>" required>
                        <div class="form-text" id="saranEstimasi">Terisi otomatis dari durasi layanan, boleh diubah.</div>
                    </div>
                </div>
            </section>
 
            <!-- Item layanan -->
            <section class="panel h-auto">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="panel-title mb-0">2. Item layanan</h5>
                    <span class="small text-muted">Hanya layanan berstatus Tersedia.</span>
                </div>
                <div id="daftarItem"></div>
                <button type="button" class="btn btn-outline-secondary mt-2" onclick="tambahItem()"><i class="bi bi-plus-lg"></i> Tambah item</button>
            </section>
        </div>
 
        <!-- Ringkasan -->
        <div class="col-lg-4">
            <section class="panel h-auto">
                <h5 class="panel-title">3. Ringkasan</h5>
                <div id="ringkasan" class="small mb-2"></div>
                <div class="d-flex justify-content-between align-items-baseline border-top pt-2 mb-3">
                    <strong>Total biaya</strong>
                    <span class="fs-4 fw-bold" id="totalTampil">Rp 0</span>
                </div>
                <label class="form-label fw-semibold" for="metode_bayar">Metode bayar</label>
                <select class="form-select mb-3" name="metode_bayar" id="metode_bayar" required>
                    <?php foreach ($metode_list as $m): ?>
                        <option <?= ($lama['metode_bayar'] ?? '') === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="alert alert-primary small">ID pesanan &amp; pembayaran dibuat otomatis. Pembayaran awal Rp 0 (belum dibayar), uangnya dicatat nanti di menu Pembayaran.</div>
                <button type="submit" class="btn btn-primary w-100 justify-content-center">Simpan Pesanan</button>
            </section>
        </div>
    </div>
</form>
 
<!-- Template 1 baris item. Disalin oleh JavaScript setiap kali "Tambah item" diklik -->
<template id="templateItem">
    <div class="border rounded-3 p-3 mb-2 item-baris">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Layanan</label>
                <select class="form-select pilih-layanan" name="item_layanan[]" required>
                    <optgroup label="Kiloan">
                        <?php foreach ($layanan as $l): if ($l['jenis'] !== 'kiloan') continue; ?>
                            <option value="<?= e($l['id']) ?>"><?= e($l['nama']) ?> · <?= rupiah($l['harga']) ?>/kg (min <?= e($l['min'] + 0) ?> kg)</option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Satuan">
                        <?php foreach ($layanan as $l): if ($l['jenis'] !== 'satuan') continue; ?>
                            <option value="<?= e($l['id']) ?>"><?= e($l['nama']) ?> · <?= rupiah($l['harga']) ?>/item</option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold label-jumlah">Jumlah</label>
                <input type="number" class="form-control isi-jumlah" name="item_jumlah[]" min="0" step="0.1" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted">Subtotal</label>
                <div class="fw-bold py-2 subtotal">Rp 0</div>
            </div>
            <div class="col-md-2 text-end">
                <button type="button" class="btn btn-outline-danger" onclick="hapusItem(this)" title="Hapus item"><i class="bi bi-trash"></i></button>
            </div>
            <div class="col-12">
                <input type="text" class="form-control form-control-sm" name="item_catatan[]" placeholder="Catatan item (opsional), misal: ada noda di kerah">
            </div>
        </div>
    </div>
</template>
 
<script>
// Data layanan dari database, dipakai JavaScript untuk hitung subtotal di layar.
// (Saat disimpan, server tetap menghitung ulang dari database.)
const LAYANAN = <?= json_encode($layanan, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const rupiah = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
 
function tambahItem(idLayanan, jumlah, catatan) {
    const salinan = document.getElementById('templateItem').content.cloneNode(true);
    const baris = salinan.querySelector('.item-baris');
    if (idLayanan) baris.querySelector('.pilih-layanan').value = idLayanan;
    baris.querySelector('.isi-jumlah').value = jumlah || '';
    baris.querySelector('[name="item_catatan[]"]').value = catatan || '';
    baris.querySelector('.pilih-layanan').addEventListener('change', () => { aturSatuan(baris); hitung(); });
    baris.querySelector('.isi-jumlah').addEventListener('input', hitung);
    document.getElementById('daftarItem').appendChild(baris);
    aturSatuan(baris);
    hitung();
}
 
function hapusItem(tombol) {
    if (document.querySelectorAll('.item-baris').length <= 1) {
        alert('Pesanan minimal punya 1 item.');
        return;
    }
    tombol.closest('.item-baris').remove();
    hitung();
}
 
// Ubah label "Berat (kg)" / "Jumlah (item)" sesuai jenis layanan
function aturSatuan(baris) {
    const l = LAYANAN[baris.querySelector('.pilih-layanan').value];
    const input = baris.querySelector('.isi-jumlah');
    baris.querySelector('.label-jumlah').textContent = l.jenis === 'kiloan' ? 'Berat (kg)' : 'Jumlah (item)';
    input.step = l.jenis === 'kiloan' ? '0.1' : '1';
    input.min  = l.jenis === 'kiloan' ? l.min : 1;
    if (!input.value) input.value = l.jenis === 'kiloan' ? l.min : 1;
}
 
// Hitung subtotal, total, ringkasan, dan saran tanggal estimasi
function hitung() {
    let total = 0, hariTerlama = 0, teks = '';
    document.querySelectorAll('.item-baris').forEach(baris => {
        const l = LAYANAN[baris.querySelector('.pilih-layanan').value];
        const q = parseFloat(baris.querySelector('.isi-jumlah').value) || 0;
        const sub = q * l.harga;
        total += sub;
        hariTerlama = Math.max(hariTerlama, l.hari);
        baris.querySelector('.subtotal').textContent = rupiah(sub);
        teks += '<div class="d-flex justify-content-between"><span>' + l.nama + ' × ' + q + (l.jenis === 'kiloan' ? ' kg' : '') + '</span><span>' + rupiah(sub) + '</span></div>';
    });
    document.getElementById('totalTampil').textContent = rupiah(total);
    document.getElementById('ringkasan').innerHTML = teks;
 
    // Saran estimasi = tanggal masuk + durasi layanan terlama (kalau belum diisi manual)
    const masuk = document.getElementById('tgl_masuk').value;
    const est = document.getElementById('tgl_estimasi');
    if (masuk && hariTerlama && !est.dataset.manual) {
        const d = new Date(masuk + 'T00:00:00');
        d.setDate(d.getDate() + hariTerlama);
        est.value = d.toISOString().slice(0, 10);
        document.getElementById('saranEstimasi').textContent = 'Saran: +' + hariTerlama + ' hari dari tanggal masuk. Boleh diubah.';
    }
}
 
document.getElementById('tgl_estimasi').addEventListener('input', e => e.target.dataset.manual = '1');
document.getElementById('tgl_masuk').addEventListener('input', hitung);
 
// Mulai dengan item lama (kalau tadi ada error) atau 1 item kosong
<?php
$lama_item = [];
foreach (($lama['item_layanan'] ?? []) as $i => $id) {
    $lama_item[] = [$id, $lama['item_jumlah'][$i] ?? '', $lama['item_catatan'][$i] ?? ''];
}
?>
const itemLama = <?= json_encode($lama_item, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
if (itemLama.length) {
    itemLama.forEach(x => tambahItem(LAYANAN[x[0]] ? x[0] : null, x[1], x[2]));
} else {
    tambahItem();
}
</script>
 
<?php require '../layouts/footer.php'; ?>
 