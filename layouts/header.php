<?php
// =========================================
// BAGIAN ATAS HALAMAN (head + sidebar)
// Sebelum file ini di-include, halaman harus mengisi:
//   $judul       -> judul halaman, misal "Dashboard"
//   $subjudul    -> kalimat kecil di bawah judul
//   $menu_aktif  -> menu yang menyala, misal "dashboard"
// =========================================
$judul      = $judul ?? 'Laundry Sukses';
$subjudul   = $subjudul ?? '';
$menu_aktif = $menu_aktif ?? '';
 
// Daftar menu sidebar: kunci => [label, ikon, link]
$menu = [
    'Menu Utama' => [
        'dashboard' => ['Dashboard', 'bi-grid-1x2', ''],
        'pelanggan' => ['Pelanggan', 'bi-people', 'pelanggan/'],
        'karyawan'  => ['Karyawan', 'bi-person-badge', 'karyawan/'],
        'layanan'   => ['Layanan', 'bi-basket', 'layanan/'],
    ],
    'Transaksi' => [
        'pesanan'    => ['Pesanan', 'bi-receipt', 'pesanan/'],
        'pembayaran' => ['Pembayaran', 'bi-wallet2', 'pembayaran/'],
    ],
    'Analisis' => [
        'laporan' => ['Laporan', 'bi-bar-chart-line', 'laporan/'],
    ],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul) ?> | Laundry Sukses</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<div class="app">
 
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-icon"><i class="bi bi-droplet-half"></i></div>
            <div>
                <div class="brand-name">Laundry Sukses</div>
                <div class="brand-sub">Management System</div>
            </div>
        </div>
        <nav class="nav-menu">
            <?php foreach ($menu as $grup => $isi): ?>
                <span class="nav-label"><?= e($grup) ?></span>
                <?php foreach ($isi as $kunci => [$label, $ikon, $link]): ?>
                    <a href="<?= BASE_URL . $link ?>" class="<?= $kunci === $menu_aktif ? 'active' : '' ?>">
                        <i class="bi <?= $ikon ?>"></i> <?= e($label) ?>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>
    </aside>
 
    <main class="main">
        <header class="topbar">
            <div>
                <h1 class="page-title"><?= e($judul) ?></h1>
                <p class="page-sub"><?= e($subjudul) ?></p>
            </div>
            <div class="admin-chip"><i class="bi bi-person-circle"></i> Admin</div>
        </header>
 
        <?php tampil_pesan(); ?>
 