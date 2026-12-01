<?php
$host = 'localhost';
$port = '5432';
$db   = 'berkah_laundry';
$user = 'postgres';
$pass = 'contoh';
$CABANG_ID = 'CBG-001';

try {
    $pdo = new PDO("pgsql:host=$host;port=$port;dbname=$db", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Koneksi database gagal: ' . htmlspecialchars($e->getMessage()));
}

function rp($n) { return 'Rp ' . number_format((float)$n, 0, ',', '.'); }
function kode($id) { return $id; }
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kodeC($id) { return 'CUST-' . str_pad($id, 3, '0', STR_PAD_LEFT); }
function kodeRek($id) { return 'REK-' . str_pad($id, 3, '0', STR_PAD_LEFT); }