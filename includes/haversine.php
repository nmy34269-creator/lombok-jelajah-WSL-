<?php
declare(strict_types=1);

function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $earthRadius = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $lat1Rad = deg2rad($lat1);
    $lat2Rad = deg2rad($lat2);
    $a = sin($dLat / 2) ** 2
        + cos($lat1Rad) * cos($lat2Rad) * sin($dLon / 2) ** 2;
    return $earthRadius * 2 * asin(min(1.0, sqrt($a)));
}

function formatDistance(float $km): string
{
    return $km < 1
        ? round($km * 1000) . ' m'
        : number_format($km, $km < 10 ? 1 : 0, ',', '.') . ' km';
}

function isTourismRelevantStore(array $store): bool
{
    $categoryDetails = implode(' ', array_filter([
        (string) ($store['kategori'] ?? ''),
        (string) ($store['tipe_toko'] ?? ''),
        (string) ($store['subtypes'] ?? ''),
    ]));
    $searchableDetails = strtolower(implode(' ', array_filter([
        $categoryDetails,
        (string) ($store['nama_toko'] ?? ''),
    ])));

    if (preg_match('/\b(?:building materials?|toko bangunan|bahan bangunan|material bangunan|perlengkapan bangunan|alat bangunan|hardware|perangkat keras|construction|konstruksi|contractor|kontraktor|plumb(?:ing|er)|roofing|lumber|cement|paint|toko cat|tile|ceramics?|toko keramik|toko kayu|toko besi|electrical supply|toko listrik|steel distributor|pipe supplier|toko pipa|dry ?wall|home improvement|home goods|furniture|toko mebel|handyman|industrial|wholesal(?:e|er)|grosir|supplier|pemasok|supply store|tool store|manufacturer|factory|warehouse|distributor)\b/i', $searchableDetails)) {
        return false;
    }

    return (bool) preg_match('/\b(?:hotel|resort|motel|lodging|penginapan|homestay|guest ?house|hostel|villa|cottage|losmen|inn|bed and breakfast|airbnb|vacation rental|restaurant|restoran|rumah makan|warung|cafe|coffee shop|bakery|pastry|diner|food|kuliner|kedai|bar|pub|souvenir|gift shop|oleh.?oleh|handicraft|craft store|artisan|travel|tour(?:ism|ist| operator)?|attraction|sightseeing|museum|national park|theme park|water park|amusement park|beach|landmark|snorkel(?:ing)?|diving|scuba|surf(?:ing)?|boat tour|fishing charter|adventure|boat rental|car rental|scooter rental|motorcycle rental|bike rental|water sport|campground|camping|spa|massage|grocery|supermarket|convenience store|minimarket|produce market|market|pharmacy|drugstore|apotek)\b/i', $searchableDetails);
}

function nearestStores(float $lat, float $lon, array $stores, ?float $radius = null, int $limit = 5): array
{
    $results = [];
    foreach ($stores as $store) {
        if (!isTourismRelevantStore($store)) continue;
        if (!isset($store['lintang'], $store['bujur']) || $store['lintang'] === '' || $store['bujur'] === '') continue;
        $storeLat = (float) $store['lintang'];
        $storeLon = (float) $store['bujur'];
        $distance = haversineKm($lat, $lon, $storeLat, $storeLon);
        $store['jarak_km'] = $distance;
        $store['jarak_label'] = formatDistance($distance);
        $results[] = $store;
    }
    usort($results, fn($a, $b) => $a['jarak_km'] <=> $b['jarak_km']);
    $filtered = $radius === null ? $results : array_values(array_filter(
        $results,
        fn($store) => $store['jarak_km'] <= $radius
    ));
    return array_slice($filtered, 0, $limit);
}

function storesByArea(array $stores, string $district, string $county, int $limit = 5): array
{
    $normalize = static function (string $value): string {
        $value = strtolower(trim($value));
        $value = preg_replace('/^(kabupaten|kab\\.|kota|kec\\.)\\s*/u', '', $value);
        return preg_replace('/[^a-z0-9]+/u', ' ', $value);
    };
    $districtKey = trim($normalize($district));
    $countyKey = trim($normalize($county));
    $countyNames = [
        'lombok barat' => 'west lombok regency',
        'lombok tengah' => 'central lombok regency',
        'lombok timur' => 'east lombok regency',
        'lombok utara' => 'north lombok regency',
        'kota mataram' => 'mataram city',
        'mataram' => 'mataram city',
    ];
    $countyAlternative = $countyNames[$countyKey] ?? '';

    $inDistrict = [];
    $inCounty = [];
    foreach ($stores as $store) {
        if (!isTourismRelevantStore($store)) continue;
        $storeDistrict = $normalize((string) ($store['kecamatan_area'] ?? ''));
        $storeCounty = $normalize((string) ($store['kota_kabupaten'] ?? ''));
        if ($districtKey !== '' && preg_match('/(?:^| )' . preg_quote($districtKey, '/') . '(?: |$)/', $storeDistrict)) {
            $inDistrict[] = $store;
        } elseif ($countyKey !== '' && (
            str_contains($storeCounty, $countyKey) ||
            ($countyAlternative !== '' && str_contains($storeCounty, $normalize($countyAlternative)))
        )) {
            $inCounty[] = $store;
        }
    }

    $results = $inDistrict ?: $inCounty;
    usort($results, static fn($a, $b) =>
        ((float) ($b['rating'] ?? 0) <=> (float) ($a['rating'] ?? 0))
        ?: ((int) ($b['jumlah_ulasan'] ?? 0) <=> (int) ($a['jumlah_ulasan'] ?? 0))
    );
    return array_slice($results, 0, $limit);
}
