<?php
declare(strict_types=1);

function googleMapsPlaceId(?string $url): ?string
{
    if (!$url) return null;
    if (preg_match('/(?:!19s|(?:query_)?place_id=)(ChIJ[A-Za-z0-9_-]+)/', $url, $match)) {
        return $match[1];
    }
    return null;
}

function googleMapsEmbedUrl(array $wisata): string
{
    if (!empty($wisata['lintang']) && !empty($wisata['bujur'])) {
        $query = $wisata['lintang'] . ',' . $wisata['bujur'];
    } else {
        $query = trim(
            ($wisata['nama_wisata'] ?? '') . ', ' .
            ($wisata['alamat_lengkap'] ?? '') . ', ' .
            ($wisata['kabupaten_kota'] ?? '') . ', Indonesia'
        );
    }
    return 'https://maps.google.com/maps?' . http_build_query(
        ['q' => $query, 'output' => 'embed'],
        '',
        '&',
        PHP_QUERY_RFC3986
    );
}

function googleMapsDirectionsUrl(array $wisata): string
{
    $params = ['api' => '1'];
    if (!empty($wisata['lintang']) && !empty($wisata['bujur'])) {
        $params['destination'] = $wisata['lintang'] . ',' . $wisata['bujur'];
    } else {
        $params['destination'] = trim(
            ($wisata['nama_wisata'] ?? '') . ', ' .
            ($wisata['alamat_lengkap'] ?? '') . ', ' .
            ($wisata['kabupaten_kota'] ?? '') . ', Indonesia'
        );
        $placeId = googleMapsPlaceId($wisata['url_gmaps'] ?? null);
        if ($placeId) $params['destination_place_id'] = $placeId;
    }
    return 'https://www.google.com/maps/dir/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function googleMapsStoreDirectionsUrl(array $wisata, array $store): string
{
    $params = ['api' => '1'];
    if (!empty($wisata['lintang']) && !empty($wisata['bujur'])) {
        $params['origin'] = $wisata['lintang'] . ',' . $wisata['bujur'];
    } else {
        $params['origin'] = trim(
            ($wisata['nama_wisata'] ?? '') . ', ' .
            ($wisata['alamat_lengkap'] ?? '') . ', ' .
            ($wisata['kabupaten_kota'] ?? '') . ', Indonesia'
        );
        $placeId = googleMapsPlaceId($wisata['url_gmaps'] ?? null);
        if ($placeId) $params['origin_place_id'] = $placeId;
    }

    if (!empty($store['lintang']) && !empty($store['bujur'])) {
        $params['destination'] = $store['lintang'] . ',' . $store['bujur'];
    } else {
        $params['destination'] = trim(($store['nama_toko'] ?? '') . ', ' . ($store['alamat'] ?? ''));
        if (!empty($store['place_id'])) $params['destination_place_id'] = $store['place_id'];
    }
    return 'https://www.google.com/maps/dir/?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function googleMapsDirectionsEmbedUrl(array $wisata, ?array $store = null): string
{
    if ($store === null) return googleMapsEmbedUrl($wisata);

    $origin = !empty($wisata['lintang']) && !empty($wisata['bujur'])
        ? $wisata['lintang'] . ',' . $wisata['bujur']
        : trim(
            ($wisata['nama_wisata'] ?? '') . ', ' .
            ($wisata['alamat_lengkap'] ?? '') . ', ' .
            ($wisata['kabupaten_kota'] ?? '') . ', Indonesia'
        );
    $destination = !empty($store['lintang']) && !empty($store['bujur'])
        ? $store['lintang'] . ',' . $store['bujur']
        : trim(($store['nama_toko'] ?? '') . ', ' . ($store['alamat'] ?? ''));

    return 'https://maps.google.com/maps?' . http_build_query(
        ['saddr' => $origin, 'daddr' => $destination, 'output' => 'embed'],
        '',
        '&',
        PHP_QUERY_RFC3986
    );
}
