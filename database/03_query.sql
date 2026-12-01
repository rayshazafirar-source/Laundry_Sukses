-- =========================================
-- 03_query.sql
-- Query untuk kebutuhan sistem (hanya membaca data, tidak mengubah apa pun).
-- =========================================

-- 1. Mengelola data pelanggan dan menelusuri riwayat transaksi laundry

SELECT
    pl.id_pelanggan,
    pl.nama,
    pl.no_hp,
    pl.alamat,
    p.id_pesanan,
    p.tgl_masuk,
    p.status_pesanan,
    p.total_biaya
FROM pelanggan pl
LEFT JOIN pesanan p
    ON pl.id_pelanggan = p.id_pelanggan
ORDER BY pl.id_pelanggan, p.tgl_masuk;

-- 2. Mengelola data karyawan dan pesanan yang ditangani

SELECT
    k.id_karyawan,
    k.nama,
    k.jabatan,
    k.no_hp_karyawan,
    p.id_pesanan,
    p.tgl_masuk,
    p.status_pesanan
FROM karyawan k
LEFT JOIN pesanan p
    ON k.id_karyawan = p.id_karyawan
ORDER BY k.id_karyawan;

-- 3. Mengelola layanan cuci kiloan dan satuan

SELECT
    l.id_layanan,
    l.nama_layanan,
    l.jenis_layanan,
    l.status_layanan,
    lk.harga_per_kg,
    lk.minimal_berat,
    lk.estimasi_hari,
    ls.jenis_item,
    ls.harga_per_item
FROM layanan l
LEFT JOIN layanan_kiloan lk
    ON l.id_layanan = lk.id_layanan
LEFT JOIN layanan_satuan ls
    ON l.id_layanan = ls.id_layanan
ORDER BY l.id_layanan;

-- 4. Mengelola transaksi pesanan laundry

SELECT
    p.id_pesanan,
    pl.id_pelanggan,
    pl.nama AS nama_pelanggan,
    k.nama AS nama_karyawan,
    p.tgl_masuk,
    l.nama_layanan,
    l.jenis_layanan,
    dp.jumlah_atau_berat,
    dp.harga_saat_pesan,
    dp.subtotal,
    p.total_biaya
FROM pesanan p
JOIN pelanggan pl
    ON p.id_pelanggan = pl.id_pelanggan
JOIN karyawan k
    ON p.id_karyawan = k.id_karyawan
JOIN detail_pesanan dp
    ON p.id_pesanan = dp.id_pesanan
JOIN layanan l
    ON dp.id_layanan = l.id_layanan
ORDER BY p.id_pesanan;

-- 5a. Menampilkan status pembayaran setiap pesanan

SELECT
    pb.id_pembayaran,
    p.id_pesanan,
    pl.nama AS nama_pelanggan,
    p.total_biaya,
    pb.jumlah_dibayar,
    pb.metode_bayar,
    pb.tgl_bayar,
    pb.status_bayar
FROM pembayaran pb
JOIN pesanan p
    ON pb.id_pesanan = p.id_pesanan
JOIN pelanggan pl
    ON p.id_pelanggan = pl.id_pelanggan
ORDER BY p.id_pesanan;

-- 5b. Rekapitulasi jumlah transaksi dan pembayaran berdasarkan metode

SELECT
    metode_bayar,
    COUNT(id_pembayaran) AS jumlah_transaksi,
    SUM(jumlah_dibayar) AS total_pembayaran
FROM pembayaran
GROUP BY metode_bayar
ORDER BY total_pembayaran DESC;

-- 6. Search pelanggan berdasarkan nama

SELECT
    id_pelanggan,
    nama,
    no_hp,
    alamat
FROM pelanggan
WHERE nama ILIKE '%Budi%'
ORDER BY nama;

-- 7. Search pesanan berdasarkan ID pesanan

SELECT
    p.id_pesanan,
    pl.nama AS nama_pelanggan,
    p.tgl_masuk,
    p.tgl_estimasi_selesai,
    p.status_pesanan,
    p.total_biaya
FROM pesanan p
JOIN pelanggan pl
    ON p.id_pelanggan = pl.id_pelanggan
WHERE p.id_pesanan ILIKE '%ORD-001%';

-- 8. Search layanan cuci berdasarkan nama layanan

SELECT
    id_layanan,
    nama_layanan,
    jenis_layanan,
    status_layanan
FROM layanan
WHERE nama_layanan ILIKE '%Cuci%'
ORDER BY nama_layanan;

-- 9. Track status pesanan

SELECT
    p.id_pesanan,
    pl.nama AS nama_pelanggan,
    p.tgl_masuk,
    p.tgl_estimasi_selesai,
    p.tgl_diambil,
    p.status_pesanan
FROM pesanan p
JOIN pelanggan pl
    ON p.id_pelanggan = pl.id_pelanggan
ORDER BY p.tgl_masuk;

-- 10. Track status pembayaran

SELECT
    pb.id_pembayaran,
    p.id_pesanan,
    pl.nama AS nama_pelanggan,
    p.total_biaya,
    pb.jumlah_dibayar,
    (p.total_biaya - pb.jumlah_dibayar) AS sisa_pembayaran,
    pb.metode_bayar,
    pb.status_bayar
FROM pembayaran pb
JOIN pesanan p
    ON pb.id_pesanan = p.id_pesanan
JOIN pelanggan pl
    ON p.id_pelanggan = pl.id_pelanggan
ORDER BY p.id_pesanan;

-- 11. Report jumlah pendapatan

SELECT
    COUNT(id_pembayaran) AS jumlah_transaksi,
    SUM(jumlah_dibayar) AS total_pendapatan
FROM pembayaran;

-- 12. Report jumlah pesanan per layanan

SELECT
    l.id_layanan,
    l.nama_layanan,
    l.jenis_layanan,
    COUNT(DISTINCT dp.id_pesanan) AS jumlah_pesanan,
    SUM(dp.jumlah_atau_berat) AS total_berat_atau_item,
    SUM(dp.subtotal) AS total_pendapatan
FROM layanan l
JOIN detail_pesanan dp
    ON l.id_layanan = dp.id_layanan
GROUP BY
    l.id_layanan,
    l.nama_layanan,
    l.jenis_layanan
ORDER BY jumlah_pesanan DESC;

-- 13. Report kinerja karyawan

SELECT
    k.id_karyawan,
    k.nama,
    k.jabatan,
    COUNT(p.id_pesanan) AS jumlah_pesanan,
    COUNT(p.id_pesanan) FILTER (
        WHERE p.status_pesanan IN ('Selesai', 'Diambil')
    ) AS jumlah_pesanan_selesai,
    COALESCE(SUM(p.total_biaya), 0) AS total_nilai_pesanan
FROM karyawan k
LEFT JOIN pesanan p
    ON k.id_karyawan = p.id_karyawan
GROUP BY
    k.id_karyawan,
    k.nama,
    k.jabatan
ORDER BY jumlah_pesanan DESC;

-- 14. Report pelanggan tetap

SELECT
    pl.id_pelanggan,
    pl.nama,
    pl.no_hp,
    COUNT(p.id_pesanan) AS jumlah_transaksi,
    SUM(p.total_biaya) AS total_transaksi
FROM pelanggan pl
JOIN pesanan p
    ON pl.id_pelanggan = p.id_pelanggan
GROUP BY
    pl.id_pelanggan,
    pl.nama,
    pl.no_hp
HAVING COUNT(p.id_pesanan) >= 2
ORDER BY jumlah_transaksi DESC;
