CREATE TABLE cabang (
    cabangid VARCHAR(10) PRIMARY KEY,
    namacabang VARCHAR(100) NOT NULL,
    alamatcabang TEXT NOT NULL,
    jenisutlet VARCHAR(30) NOT NULL,
    cabangindukid VARCHAR(10),
    CONSTRAINT fk_cabang_induk
        FOREIGN KEY (cabangindukid)
        REFERENCES cabang(cabangid)
);

CREATE TABLE pelanggan (
	pelangganid VARCHAR(10) PRIMARY KEY,
    nowa VARCHAR(20) UNIQUE,
    nama VARCHAR(100) NOT NULL,
    alamatpelanggan TEXT
);

CREATE TABLE layanan (
    layananid VARCHAR(10) PRIMARY KEY,
    namalayanan VARCHAR(100) NOT NULL,
    kategorikecepatan VARCHAR(30) NOT NULL,
    satuanhitung VARCHAR(20) NOT NULL,
    harga NUMERIC(12,2) NOT NULL,
    estimasiwaktu INTEGER NOT NULL
);

CREATE TABLE bahan_baku (
    bahanid VARCHAR(10) PRIMARY KEY,
    namabahan VARCHAR(100) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    stokminimum NUMERIC(10,2) NOT NULL
);

CREATE TABLE karyawan (
    karyawanid VARCHAR(10) PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    notelp VARCHAR(20) UNIQUE,
    tanggalkerja DATE NOT NULL,
    gajipokok NUMERIC(12,2) NOT NULL,
    jeniskaryawan VARCHAR(30) NOT NULL,
    cabangid VARCHAR(10) NOT NULL,
    CONSTRAINT fk_karyawan_cabang
        FOREIGN KEY (cabangid)
        REFERENCES cabang(cabangid)
);

CREATE TABLE kasir (
    karyawanid VARCHAR(10) PRIMARY KEY,
    jadwalshift VARCHAR(10) NOT NULL,
    CONSTRAINT fk_kasir_karyawan
        FOREIGN KEY (karyawanid)
        REFERENCES karyawan(karyawanid),
    CONSTRAINT chk_jadwal_shift
        CHECK (jadwalshift IN ('Pagi', 'Siang', 'Malam'))
);

CREATE TABLE tukang_cuci (
    karyawanid VARCHAR(10) PRIMARY KEY,
    targetharian INTEGER NOT NULL,
    CONSTRAINT fk_cuci_karyawan
        FOREIGN KEY (karyawanid)
        REFERENCES karyawan(karyawanid),
    CONSTRAINT chk_target_cuci
        CHECK (targetharian >= 0)
);

CREATE TABLE tukang_setrika (
    karyawanid VARCHAR(10) PRIMARY KEY,
    targetharian INTEGER NOT NULL,
    CONSTRAINT fk_setrika_karyawan
        FOREIGN KEY (karyawanid)
        REFERENCES karyawan(karyawanid),
    CONSTRAINT chk_target_setrika
        CHECK (targetharian >= 0)
);

CREATE TABLE kurir (
    karyawanid VARCHAR(10) PRIMARY KEY,
    rute_pengantaran TEXT,
    CONSTRAINT fk_kurir_karyawan
        FOREIGN KEY (karyawanid)
        REFERENCES karyawan(karyawanid)
);

CREATE TABLE orders (
    orderid VARCHAR(10) PRIMARY KEY,
    tanggalmasuk DATE NOT NULL,
    tanggaltarget DATE NOT NULL,
    statusorder VARCHAR(50) NOT NULL,
    metodepengambilan VARCHAR(30) NOT NULL,
    alamattantar TEXT,
    totalharga NUMERIC(12,2) NOT NULL,
    pelangganid VARCHAR(20) UNIQUE,
    cabangid VARCHAR(10) NOT NULL,
    CONSTRAINT fk_orders_pelanggan
        FOREIGN KEY (pelangganid) REFERENCES pelanggan(pelangganid),
    CONSTRAINT fk_orders_cabang
        FOREIGN KEY (cabangid) REFERENCES cabang(cabangid)
);

CREATE TABLE item_cucian (
    orderid VARCHAR(10) NOT NULL,
    nourutitem INTEGER NOT NULL,
    layananid VARCHAR(10) NOT NULL,
    berat NUMERIC(8,2) NOT NULL,
    hargaitem NUMERIC(12,2) NOT NULL,
    PRIMARY KEY (orderid, nourutitem),
    CONSTRAINT fk_item_orders
        FOREIGN KEY (orderid)
        REFERENCES orders(orderid),
    CONSTRAINT fk_item_layanan
        FOREIGN KEY (layananid)
        REFERENCES layanan(layananid)
);

CREATE TABLE pembayaran (
    pembayaranid VARCHAR(10) PRIMARY KEY,
    orderid VARCHAR(10) NOT NULL UNIQUE,
    metodebayar VARCHAR(30) NOT NULL,
    tanggalbayar TIMESTAMP NOT NULL,
    jumlahbayar NUMERIC(12,2) NOT NULL,
    CONSTRAINT fk_pembayaran_orders
        FOREIGN KEY (orderid)
        REFERENCES orders(orderid)
);

CREATE TABLE penugasan_order (
    orderid VARCHAR(10) NOT NULL,
    nopenugasan INTEGER NOT NULL,
    tahappekerjaan VARCHAR(50) NOT NULL,
    waktumulai TIMESTAMP,
    waktuselesai TIMESTAMP,
    karyawanid VARCHAR(10) NOT NULL,
    PRIMARY KEY (orderid, nopenugasan),
    CONSTRAINT fk_penugasan_orders
        FOREIGN KEY (orderid)
        REFERENCES orders(orderid),
    CONSTRAINT fk_penugasan_karyawan
        FOREIGN KEY (karyawanid)
        REFERENCES karyawan(karyawanid)
);

CREATE TABLE stok_cabang (
    cabangid VARCHAR(10) NOT NULL,
    bahanid VARCHAR(10) NOT NULL,
    jumlahstok NUMERIC(10,2) NOT NULL,
    PRIMARY KEY (cabangid, bahanid),
    CONSTRAINT fk_stok_cabang
        FOREIGN KEY (cabangid)
        REFERENCES cabang(cabangid),
    CONSTRAINT fk_stok_bahan
        FOREIGN KEY (bahanid)
        REFERENCES bahan_baku(bahanid)
);
 
ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_pelangganid_key;
 
CREATE SEQUENCE IF NOT EXISTS seq_pelanggan;
CREATE SEQUENCE IF NOT EXISTS seq_orders;
CREATE SEQUENCE IF NOT EXISTS seq_pembayaran;
ALTER TABLE pelanggan  ALTER COLUMN pelangganid  SET DEFAULT 'PLG-' || lpad(nextval('seq_pelanggan')::text, 3, '0');
ALTER TABLE orders     ALTER COLUMN orderid      SET DEFAULT 'ORD-' || lpad(nextval('seq_orders')::text, 3, '0');
ALTER TABLE pembayaran ALTER COLUMN pembayaranid SET DEFAULT 'PAY-' || lpad(nextval('seq_pembayaran')::text, 3, '0');
 
INSERT INTO cabang (cabangid, namacabang, alamatcabang, jenisutlet)
VALUES ('CBG-001', 'Berkah Laundry Pusat', '(isi alamat outlet)', 'Pusat')
ON CONFLICT (cabangid) DO NOTHING;
 
INSERT INTO layanan (layananid, namalayanan, kategorikecepatan, satuanhitung, harga, estimasiwaktu) VALUES
 ('LYN-K1','Kiloan','1 Hari','kg',8000,1), ('LYN-K2','Kiloan','2 Hari','kg',7000,2), ('LYN-K3','Kiloan','3 Hari','kg',6000,3),
 ('LYN-S1','Satuan','1 Hari','item',8000,1), ('LYN-S2','Satuan','2 Hari','item',7000,2), ('LYN-S3','Satuan','3 Hari','item',6000,3)
ON CONFLICT (layananid) DO NOTHING;


ALTER TABLE item_cucian DROP CONSTRAINT IF EXISTS chk_berat_positif;
ALTER TABLE item_cucian ADD  CONSTRAINT chk_berat_positif   CHECK (berat > 0);       
ALTER TABLE item_cucian DROP CONSTRAINT IF EXISTS chk_hargaitem_nonneg;
ALTER TABLE item_cucian ADD  CONSTRAINT chk_hargaitem_nonneg CHECK (hargaitem >= 0);
ALTER TABLE orders      DROP CONSTRAINT IF EXISTS chk_totalharga_nonneg;
ALTER TABLE orders      ADD  CONSTRAINT chk_totalharga_nonneg CHECK (totalharga >= 0);
ALTER TABLE pembayaran  DROP CONSTRAINT IF EXISTS chk_jumlahbayar_nonneg;
ALTER TABLE pembayaran  ADD  CONSTRAINT chk_jumlahbayar_nonneg CHECK (jumlahbayar >= 0);

CREATE TABLE IF NOT EXISTS customer (
    customer_id SERIAL PRIMARY KEY,            
    nama        VARCHAR(100) NOT NULL,
    no_wa       VARCHAR(20)  NOT NULL UNIQUE,
    alamat      TEXT         NOT NULL
);

INSERT INTO customer (nama, no_wa, alamat)
SELECT nama, nowa, COALESCE(alamatpelanggan, '-') FROM pelanggan
WHERE nowa IS NOT NULL
ON CONFLICT (no_wa) DO NOTHING;

ALTER TABLE orders ADD COLUMN IF NOT EXISTS customer_id INT;

UPDATE orders o SET customer_id = c.customer_id
FROM pelanggan p JOIN customer c ON c.no_wa = p.nowa
WHERE o.pelangganid = p.pelangganid AND o.customer_id IS NULL;

ALTER TABLE orders DROP CONSTRAINT IF EXISTS fk_orders_customer;
ALTER TABLE orders ADD  CONSTRAINT fk_orders_customer
    FOREIGN KEY (customer_id) REFERENCES customer(customer_id) ON UPDATE CASCADE;
CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id);

ALTER TABLE pembayaran ADD COLUMN IF NOT EXISTS is_rekap BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS akumulasi_pemasukan (
    rekap_id        SERIAL PRIMARY KEY,
    tanggal_mulai   DATE NOT NULL,
    tanggal_selesai DATE NOT NULL,
    total_akumulasi NUMERIC(14,0) NOT NULL DEFAULT 0 CHECK (total_akumulasi >= 0),
    tanggal_rekap   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (tanggal_selesai >= tanggal_mulai)
);

UPDATE orders SET pelangganid = NULL; 
DELETE FROM pelanggan;
ALTER SEQUENCE seq_pelanggan RESTART WITH 1;

UPDATE orders SET customer_id = NULL;
DELETE FROM customer;
ALTER SEQUENCE customer_customer_id_seq RESTART WITH 1;