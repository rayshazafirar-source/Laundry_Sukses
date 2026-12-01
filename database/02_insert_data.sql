-- =========================================
-- 02_insert_data.sql
-- Data contoh (dummy). Jalankan SETELAH 01_create_tabel.sql.
-- Urutan penting: tabel induk dulu, baru tabel anak (karena foreign key).
-- Catatan: database yang sudah berisi data TIDAK perlu menjalankan file ini lagi
-- (kalau dijalankan ulang akan muncul error "duplicate key").
-- =========================================

-- 1. Pelanggan (id_pelanggan otomatis: SERIAL)
INSERT INTO pelanggan (nama, no_hp, alamat) VALUES
('Budi Santoso', '081234567890', 'Jl. Pajajaran No. 12, Bogor'),
('Siti Aminah', '085678901234', 'Jl. Surya Kencana No. 45, Bogor'),
('Andi Wijaya', '081398765432', 'Perum Yasmin Sektor 5, Bogor'),
('Dewi Lestari', '081911223344', 'Jl. Ahmad Yani No. 88, Bogor'),
('Rizky Pratama', '085744556677', 'Komplek IPB Dramaga Blok C, Bogor');

-- 2. Karyawan
INSERT INTO karyawan
(id_karyawan, nama, no_hp_karyawan, jabatan) VALUES
('KRY-001', 'Rina Marlina', '087711223344', 'Kasir'),
('KRY-002', 'Dedi Kurniawan', '087755667788', 'Operator Cuci'),
('KRY-003', 'Tono Saputra', '087799001122', 'Operator Setrika'),
('KRY-004', 'Maya Sari', '087812345678', 'Kasir'),
('KRY-005', 'Agus Setiawan', '087887654321', 'Kurir Antar Jemput');

-- 3. Layanan (tabel INDUK, wajib sebelum layanan_kiloan & layanan_satuan)
INSERT INTO layanan (id_layanan, nama_layanan, jenis_layanan, status_layanan) VALUES
('LYN-001', 'Cuci Komplit Reguler', 'Kiloan', 'Tersedia'),
('LYN-002', 'Cuci Komplit Express', 'Kiloan', 'Tersedia'),
('LYN-003', 'Cuci Kering Lipat', 'Kiloan', 'Tersedia'),
('LYN-004', 'Setrika Saja', 'Kiloan', 'Tersedia'),
('LYN-005', 'Cuci Kilat 6 Jam', 'Kiloan', 'Tersedia'),
('LYN-006', 'Cuci Bedcover Besar', 'Satuan', 'Tersedia'),
('LYN-007', 'Dry Clean Jas / Blazer', 'Satuan', 'Tersedia'),
('LYN-008', 'Cuci Karpet Tebal', 'Satuan', 'Tersedia'),
('LYN-009', 'Cuci Sepatu Kanvas', 'Satuan', 'Tersedia'),
('LYN-010', 'Cuci Boneka Besar', 'Satuan', 'Tersedia');

-- 4. Layanan kiloan (anak dari layanan)
INSERT INTO layanan_kiloan
(id_layanan, harga_per_kg, minimal_berat, estimasi_hari) VALUES
('LYN-001', 7000.00, 3.00, 2),
('LYN-002', 12000.00, 2.00, 1),
('LYN-003', 5000.00, 3.00, 2),
('LYN-004', 4500.00, 2.00, 1),
('LYN-005', 18000.00, 2.00, 1);

-- 5. Layanan satuan (anak dari layanan)
INSERT INTO layanan_satuan
(id_layanan, jenis_item, harga_per_item) VALUES
('LYN-006', 'Bedcover King/Queen', 35000.00),
('LYN-007', 'Jas / Blazer', 25000.00),
('LYN-008', 'Karpet Ukuran 2x3m', 50000.00),
('LYN-009', 'Sepatu Sneakers/Kanvas', 30000.00),
('LYN-010', 'Boneka Ukuran > 50cm', 20000.00);

-- 6. Pesanan
INSERT INTO pesanan (
    id_pesanan,
    tgl_masuk,
    tgl_estimasi_selesai,
    tgl_diambil,
    status_pesanan,
    total_biaya,
    id_karyawan,
    id_pelanggan
) VALUES
('ORD-001', '2026-11-12', '2026-11-14', '2026-11-14',
 'Diambil', 30000.00, 'KRY-001', 1),

('ORD-002', '2026-11-13', '2026-11-14', '2026-11-15',
 'Diambil', 36000.00, 'KRY-004', 2),

('ORD-003', '2026-11-14', '2026-11-16', NULL,
 'Selesai', 50000.00, 'KRY-001', 3),

('ORD-004', '2026-11-15', '2026-11-17', NULL,
 'Diproses', 50000.00, 'KRY-002', 4),

('ORD-005', '2026-11-16', '2026-11-18', NULL,
 'Diterima', 25000.00, 'KRY-004', 5);

-- 7. Detail pesanan
INSERT INTO detail_pesanan (
    no_item,
    id_pesanan,
    id_layanan,
    jumlah_atau_berat,
    harga_saat_pesan,
    subtotal,
    catatan
) VALUES
(1, 'ORD-001', 'LYN-001', 4.00, 7500.00, 30000.00,
 'Pisahkan pakaian putih'),

(1, 'ORD-002', 'LYN-002', 3.00, 12000.00, 36000.00,
 'Gunakan pewangi ekstra'),

(1, 'ORD-003', 'LYN-007', 2.00, 25000.00, 50000.00,
 'Gunakan hanger'),

(1, 'ORD-004', 'LYN-008', 1.00, 50000.00, 50000.00,
 'Noda kopi di sudut'),

(1, 'ORD-005', 'LYN-003', 5.00, 5000.00, 25000.00,
 'Lipat rapi');

-- 8. Pembayaran
INSERT INTO pembayaran (
    id_pembayaran,
    tgl_bayar,
    metode_bayar,
    jumlah_dibayar,
    status_bayar,
    id_pesanan
) VALUES
('PAY-001', '2026-11-14', 'QRIS', 30000.00, 'lunas', 'ORD-001'),
('PAY-002', '2026-11-15', 'Tunai', 36000.00, 'lunas', 'ORD-002'),
('PAY-003', '2026-11-17', 'Transfer Bank', 50000.00, 'lunas', 'ORD-003'),
('PAY-004', '2026-11-15', 'Tunai', 25000.00, 'uang muka', 'ORD-004'),
('PAY-005', NULL, 'QRIS', 0.00, 'belum dibayar', 'ORD-005');
