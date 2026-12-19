<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/haversine.php';
require_once __DIR__ . '/../includes/operating-hours.php';
require_once __DIR__ . '/../includes/store-photos.php';

$lat = filter_input(INPUT_GET, 'lat', FILTER_VALIDATE_FLOAT);
$lon = filter_input(INPUT_GET, 'lng', FILTER_VALIDATE_FLOAT);
$radiusRaw = filter_input(INPUT_GET, 'radius', FILTER_VALIDATE_FLOAT);
$radius = 10.0;
if ($radiusRaw !== null) {
    if ($radiusRaw === false || $radiusRaw <= 0 || $radiusRaw > 10) {
        http_response_code(400);
        echo json_encode(['error' => 'Radius harus lebih dari 0 dan maksimal 10 km']);
        exit;
    }
    $radius = (float) $radiusRaw;
}
$category = trim((string) ($_GET['kategori'] ?? ''));
$district = trim((string) ($_GET['kecamatan'] ?? ''));
$county = trim((string) ($_GET['kabupaten'] ?? ''));
$sql = "SELECT * FROM toko WHERE status_publikasi='published' AND lintang IS NOT NULL AND bujur IS NOT NULL";
$params = [];
if ($category !== '') {
    $sql .= ' AND (kategori LIKE ? OR tipe_toko LIKE ? OR subtypes LIKE ?)';
    $params[] = "%$category%"; $params[] = "%$category%"; $params[] = "%$category%";
}
$stores = db()->prepare($sql); $stores->execute($params);
$storeRows = $stores->fetchAll();
$photoMap = loadPlacePhotos('toko', array_column($storeRows, 'id'));
foreach ($storeRows as &$store) {
    $store['jam_buka_ringkas'] = formatStoreOperatingHours((string) ($store['jam_buka'] ?? ''));
    $store['galeri_foto'] = storePhotoGalleryData($store, $photoMap[(int) $store['id']] ?? []);
}
unset($store);
if ($lat === false || $lon === false || $lat === null || $lon === null) {
    if ($district === '' && $county === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Isi koordinat atau wilayah destinasi']);
        exit;
    }
    $results = storesByArea($storeRows, $district, $county, 5);
    $areaLabel = $district !== '' ? 'Kecamatan ' . $district : $county;
    foreach ($results as &$store) {
        $store['jarak_km'] = null;
        $store['jarak_label'] = 'Area ' . ($district ?: $county);
    }
    unset($store);
    echo json_encode([
        'count' => count($results),
        'fallback' => true,
        'fallback_type' => 'area',
        'area_label' => $areaLabel,
        'results' => $results,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
$nearest = nearestStores((float)$lat, (float)$lon, $storeRows, $radius, 5);
echo json_encode(['count' => count($nearest), 'fallback' => false, 'results' => $nearest], JSON_UNESCAPED_UNICODE);
