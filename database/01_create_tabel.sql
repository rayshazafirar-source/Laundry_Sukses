-- =========================================
-- 01_create_tabel.sql
-- Membuat 8 tabel database "laundry baru" (PostgreSQL)
-- Jalankan PERTAMA, di database yang masih kosong.
-- =========================================

-- =========================================
-- A. MEMBUAT TABEL PELANGGAN
-- =========================================

CREATE TABLE pelanggan (
    id_pelanggan SERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    no_hp VARCHAR(15) NOT NULL,
    alamat VARCHAR(255)
);


-- =========================================
-- B. MEMBUAT TABEL KARYAWAN
-- =========================================

CREATE TABLE karyawan (
    id_karyawan VARCHAR(10) PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    no_hp_karyawan VARCHAR(15),
    jabatan VARCHAR(50)
);


-- =========================================
-- C. MEMBUAT TABEL LAYANAN
-- =========================================

CREATE TABLE layanan (
    id_layanan VARCHAR(10) PRIMARY KEY,
    nama_layanan VARCHAR(100) NOT NULL,
    jenis_layanan VARCHAR(20) NOT NULL
        CHECK (jenis_layanan IN ('Kiloan', 'Satuan')),
    status_layanan VARCHAR(20) NOT NULL DEFAULT 'Tersedia'
        CHECK (status_layanan IN ('Tersedia', 'Tidak Tersedia'))
);


-- =========================================
-- D. MEMBUAT TABEL LAYANAN KILOAN
-- =========================================

CREATE TABLE layanan_kiloan (
    id_layanan VARCHAR(10) PRIMARY KEY,
    harga_per_kg NUMERIC(12,2) NOT NULL
        CHECK (harga_per_kg >= 0),
    minimal_berat NUMERIC(5,2) NOT NULL
        CHECK (minimal_berat > 0),
    estimasi_hari INT NOT NULL
        CHECK (estimasi_hari > 0),

    FOREIGN KEY (id_layanan)
        REFERENCES layanan(id_layanan)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);


-- =========================================
-- E. MEMBUAT TABEL LAYANAN SATUAN
-- =========================================

CREATE TABLE layanan_satuan (
    id_layanan VARCHAR(10) PRIMARY KEY,
    jenis_item VARCHAR(50) NOT NULL,
    harga_per_item NUMERIC(12,2) NOT NULL
        CHECK (harga_per_item >= 0),

    FOREIGN KEY (id_layanan)
        REFERENCES layanan(id_layanan)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);


-- =========================================
-- F. MEMBUAT TABEL PESANAN
-- =========================================

CREATE TABLE pesanan (
    id_pesanan VARCHAR(10) PRIMARY KEY,
    tgl_masuk DATE NOT NULL,
    tgl_estimasi_selesai DATE NOT NULL,
    tgl_diambil DATE,

    status_pesanan VARCHAR(20) NOT NULL DEFAULT 'Diterima'
        CHECK (status_pesanan IN (
            'Diterima',
            'Diproses',
            'Selesai',
            'Diambil'
        )),

    total_biaya NUMERIC(12,2) NOT NULL DEFAULT 0
        CHECK (total_biaya >= 0),

    id_karyawan VARCHAR(10) NOT NULL,
    id_pelanggan INTEGER NOT NULL,

    FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    FOREIGN KEY (id_pelanggan)
        REFERENCES pelanggan(id_pelanggan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CHECK (tgl_estimasi_selesai >= tgl_masuk),
    CHECK (tgl_diambil IS NULL OR tgl_diambil >= tgl_masuk)
);


-- =========================================
-- G. MEMBUAT TABEL DETAIL PESANAN
-- =========================================

CREATE TABLE detail_pesanan (
    no_item INT NOT NULL CHECK (no_item > 0),
    id_pesanan VARCHAR(10) NOT NULL,
    id_layanan VARCHAR(10) NOT NULL,

    jumlah_atau_berat NUMERIC(10,2) NOT NULL
        CHECK (jumlah_atau_berat > 0),

    harga_saat_pesan NUMERIC(12,2) NOT NULL
        CHECK (harga_saat_pesan >= 0),

    subtotal NUMERIC(12,2) NOT NULL
        CHECK (subtotal >= 0),

    catatan TEXT,

    PRIMARY KEY (id_pesanan, no_item),

    FOREIGN KEY (id_pesanan)
        REFERENCES pesanan(id_pesanan)
        ON UPDATE CASCADE
        ON DELETE CASCADE,

    FOREIGN KEY (id_layanan)
        REFERENCES layanan(id_layanan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CHECK (subtotal = jumlah_atau_berat * harga_saat_pesan)
);


-- =========================================
-- H. MEMBUAT TABEL PEMBAYARAN
-- =========================================

CREATE TABLE pembayaran (
    id_pembayaran VARCHAR(10) PRIMARY KEY,
    tgl_bayar DATE,
    metode_bayar VARCHAR(30) NOT NULL,

    jumlah_dibayar NUMERIC(12,2) NOT NULL DEFAULT 0
        CHECK (jumlah_dibayar >= 0),

    status_bayar VARCHAR(20) NOT NULL DEFAULT 'belum dibayar'
        CHECK (status_bayar IN (
            'belum dibayar',
            'uang muka',
            'lunas'
        )),

    id_pesanan VARCHAR(10) NOT NULL UNIQUE,

    FOREIGN KEY (id_pesanan)
        REFERENCES pesanan(id_pesanan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);
