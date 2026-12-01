<?php
// =========================================
// FUNGSI BANTU
// Dipakai di semua halaman, jadi cukup ditulis sekali di sini.
// =========================================
 
// Alamat dasar website. Dipakai supaya link tetap benar
// walaupun halamannya ada di dalam folder (misal pelanggan/index.php).
const BASE_URL = '/Laundry_Sukses/';
 
// Session = "ingatan" sementara milik browser.
// Dipakai untuk menyimpan pesan sukses/gagal setelah form disimpan.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
 
// e() = singkatan "escape". Mengamankan teks sebelum ditampilkan
// supaya kode HTML/JavaScript dari input tidak ikut dijalankan.
function e($teks)
{
    return htmlspecialchars((string) ($teks ?? ''), ENT_QUOTES, 'UTF-8');
}
 
// Mengubah angka jadi format Rupiah. Contoh: 94000 -> "Rp 94.000"
function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}
 
// Mengubah tanggal database (2026-11-30) jadi "30 Nov 2026"
function tanggal($tgl)
{
    if (empty($tgl)) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($tgl);
    return date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
}
 
// Menampilkan status pesanan / status bayar sebagai badge berwarna.
// Contoh: "uang muka" -> class "st-uang-muka"
function badge($status)
{
    $class = 'st-' . str_replace(' ', '-', strtolower((string) $status));
    return '<span class="badge-status ' . e($class) . '">' . e($status) . '</span>';
}
 
// Menyimpan pesan untuk ditampilkan di halaman berikutnya.
// $tipe: 'success' (hijau) atau 'danger' (merah)
function set_pesan($tipe, $teks)
{
    $_SESSION['pesan'] = ['tipe' => $tipe, 'teks' => $teks];
}
 
// Menampilkan pesan (kalau ada), lalu menghapusnya supaya tidak muncul lagi.
function tampil_pesan()
{
    if (empty($_SESSION['pesan'])) {
        return;
    }
    $p = $_SESSION['pesan'];
    unset($_SESSION['pesan']);
    echo '<div class="alert alert-' . e($p['tipe']) . '">' . e($p['teks']) . '</div>';
}
 
// CSRF token = "kode rahasia" di setiap form, supaya form hanya bisa
// dikirim dari website kita sendiri (bukan dari website lain).
function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
 
function csrf_field()
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
 
function cek_csrf()
{
    if (!hash_equals(csrf_token(), $_POST['csrf'] ?? '')) {
        die('Form sudah kedaluwarsa. Silakan kembali dan muat ulang halaman.');
    }
}
 