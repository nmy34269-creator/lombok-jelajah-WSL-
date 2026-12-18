<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

$q = trim((string) ($_GET['q'] ?? ''));
$kab = trim((string) ($_GET['kabupaten'] ?? ''));
$kat = trim((string) ($_GET['kategori'] ?? ''));
$limit = min(100, max(1, (int) ($_GET['limit'] ?? 30)));
$where = []; $params = [];
if ($q !== '') { $where[] = '(nama_wisata LIKE ? OR alamat_lengkap LIKE ? OR daya_tarik LIKE ?)'; $params[]="%$q%";$params[]="%$q%";$params[]="%$q%"; }
if ($kab !== '') { $where[]='kabupaten_kota LIKE ?'; $params[]="%$kab%"; }
if ($kat !== '') { $where[]='(kategori = ? OR kelompok_kategori = ?)'; $params[]=$kat;$params[]=$kat; }
$sql = "SELECT * FROM wisata WHERE status_publikasi='published'";
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' ORDER BY no_urut ASC LIMIT ?';
$stmt = db()->prepare($sql);
foreach ($params as $index => $param) $stmt->bindValue($index + 1, $param, PDO::PARAM_STR);
$stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();
foreach ($rows as &$row) {
    $count = db()->prepare("SELECT COUNT(*) FROM toko WHERE status_publikasi='published' AND lintang IS NOT NULL");
    $count->execute();
    $row['toko_count'] = (int) $count->fetchColumn();
}
echo json_encode($rows, JSON_UNESCAPED_UNICODE);
