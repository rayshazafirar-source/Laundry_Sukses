<?php

$host = "localhost";
$port = "5432";
$dbname = "laundry baru";
$username = "postgres";
$password = ""; // isi dengan password PostgreSQL kamu sendiri

try {
    // Membuat koneksi ke PostgreSQL memakai PDO
    $pdo = new PDO(
        "pgsql:host=$host;port=$port;dbname='$dbname'",
        $username,
        $password
    );

    // Kalau ada error SQL, PHP akan "melempar" error supaya bisa kita tangkap
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Hasil query otomatis berbentuk array dengan nama kolom, contoh: $row['nama']
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    // Error asli dicatat ke log Apache (tidak ditampilkan ke pengunjung)
    error_log("Koneksi database gagal: ");

    // Pengunjung cukup melihat pesan yang ramah
       die("Maaf, website belum bisa terhubung ke database. Pastikan PostgreSQL sudah berjalan.");
}