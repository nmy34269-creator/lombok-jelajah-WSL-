<?php
declare(strict_types=1);

function extractStorePhotoUrls($value): array
{
    if (is_array($value)) {
        $urls = [];
        foreach ($value as $item) {
            $urls = array_merge($urls, extractStorePhotoUrls($item));
        }
        return $urls;
    }

    if (!is_string($value) || trim($value) === '') {
        return [];
    }

    $decoded = json_decode($value, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return extractStorePhotoUrls($decoded);
    }

    preg_match_all('~https?://[^\s<>"\']+~i', $value, $matches);
    $urls = [];
    foreach ($matches[0] as $url) {
        $url = rtrim($url, '.,;)]}');
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (filter_var($url, FILTER_VALIDATE_URL) !== false && in_array($scheme, ['http', 'https'], true)) {
            $urls[] = $url;
        }
    }

    return array_values(array_unique($urls));
}

function storePhotoGalleryData(array $store): array
{
    $urls = extractStorePhotoUrls((string) ($store['foto_url'] ?? ''));
    $rawData = json_decode((string) ($store['raw_json'] ?? ''), true);

    if (is_array($rawData)) {
        foreach ($rawData as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if (
                preg_match('/(?:^|_)(?:photos?|images?)(?:_|$)/', $normalizedKey)
                && !preg_match('/(?:photos?|images?)_count$/', $normalizedKey)
            ) {
                $urls = array_merge($urls, extractStorePhotoUrls($value));
            }
        }
    }

    $urls = array_values(array_unique($urls));
    $mapsUrl = trim((string) ($store['link_gmaps'] ?? ''));
    $mapsScheme = strtolower((string) parse_url($mapsUrl, PHP_URL_SCHEME));
    if (filter_var($mapsUrl, FILTER_VALIDATE_URL) === false || !in_array($mapsScheme, ['http', 'https'], true)) {
        $mapsUrl = '';
    }

    return [
        'urls' => $urls,
        'maps_url' => $mapsUrl,
    ];
}
