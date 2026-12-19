<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function extractPhotoUrls($value): array
{
    if (is_array($value)) {
        $urls = [];
        foreach ($value as $item) {
            $urls = array_merge($urls, extractPhotoUrls($item));
        }
        return array_values(array_unique($urls));
    }

    if (!is_string($value) || trim($value) === '') {
        return [];
    }

    $decoded = json_decode($value, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        return extractPhotoUrls($decoded);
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

function isPlacePhotoUrl(string $url): bool
{
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return (filter_var($url, FILTER_VALIDATE_URL) !== false && in_array($scheme, ['http', 'https'], true))
        || preg_match('~^/(?:[A-Za-z0-9._-]+/)*storage/photos/[a-f0-9]{32}\.(?:jpg|png|webp)$~', $url) === 1;
}

function loadPlacePhotos(string $placeType, array $placeIds): array
{
    if (!in_array($placeType, ['wisata', 'toko'], true)) {
        throw new InvalidArgumentException('Jenis lokasi foto tidak valid.');
    }

    $placeIds = array_values(array_unique(array_filter(
        array_map('intval', $placeIds),
        static fn(int $id): bool => $id > 0
    )));
    if (!$placeIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($placeIds), '?'));
    $statement = db()->prepare(
        "SELECT place_id, photo_url FROM place_photos
         WHERE place_type = ? AND place_id IN ($placeholders) ORDER BY id"
    );
    $statement->execute([$placeType, ...$placeIds]);

    $photos = [];
    foreach ($statement->fetchAll() as $row) {
        $photoUrl = trim((string) $row['photo_url']);
        if (isPlacePhotoUrl($photoUrl)) {
            $photos[(int) $row['place_id']][] = $photoUrl;
        }
    }
    return $photos;
}

function storePhotoGalleryData(array $store, ?array $photoUrls = null): array
{
    if ($photoUrls === null) {
        $placeId = (int) ($store['id'] ?? 0);
        $photoUrls = $placeId > 0 ? (loadPlacePhotos('toko', [$placeId])[$placeId] ?? []) : [];
    }

    $urls = array_values(array_unique(array_filter(
        $photoUrls,
        static function ($url): bool {
            return is_string($url) && isPlacePhotoUrl(trim($url));
        }
    )));

    $mapsUrl = trim((string) ($store['link_gmaps'] ?? ''));
    $mapsScheme = strtolower((string) parse_url($mapsUrl, PHP_URL_SCHEME));
    if (filter_var($mapsUrl, FILTER_VALIDATE_URL) === false || !in_array($mapsScheme, ['http', 'https'], true)) {
        $mapsUrl = '';
    }

    $websiteUrl = trim((string) ($store['website'] ?? ''));
    $websiteScheme = strtolower((string) parse_url($websiteUrl, PHP_URL_SCHEME));
    if (filter_var($websiteUrl, FILTER_VALIDATE_URL) === false || !in_array($websiteScheme, ['http', 'https'], true)) {
        $websiteUrl = '';
    }

    return [
        'urls' => $urls,
        'maps_url' => $mapsUrl,
        'details' => [
            'category' => trim((string) (($store['kategori'] ?? '') ?: ($store['tipe_toko'] ?? ''))),
            'address' => trim((string) ($store['alamat'] ?? '')),
            'phone' => trim((string) ($store['telepon'] ?? '')),
            'website' => $websiteUrl,
            'hours' => trim((string) ($store['jam_buka_ringkas'] ?? $store['jam_buka'] ?? '')),
            'price_range' => trim((string) ($store['kisaran_harga'] ?? '')),
            'rating' => $store['rating'] ?? null,
            'review_count' => $store['jumlah_ulasan'] ?? null,
            'status' => trim((string) ($store['status_bisnis'] ?? '')),
            'description' => trim((string) ($store['deskripsi'] ?? '')),
        ],
    ];
}

function validateUploadedPhotos(array $files): array
{
    if (!isset($files['error']) || !is_array($files['error'])) {
        return [];
    }

    $count = count($files['error']);
    if ($count > 5) {
        throw new RuntimeException('Maksimal 5 foto yang dapat diunggah sekaligus.');
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    $validated = [];
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($files['error'] as $index => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Salah satu foto gagal diunggah. Periksa ukuran file dan coba lagi.');
        }

        $temporaryPath = $files['tmp_name'][$index] ?? '';
        $size = (int) ($files['size'][$index] ?? 0);
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            throw new RuntimeException('Berkas foto tidak valid.');
        }
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw new RuntimeException('Ukuran setiap foto maksimal 5 MB.');
        }

        $mimeType = $finfo->file($temporaryPath);
        $image = @getimagesize($temporaryPath);
        if (!is_string($mimeType) || !isset($allowedTypes[$mimeType]) || $image === false || $image['mime'] !== $mimeType) {
            throw new RuntimeException('Format foto harus berupa JPEG, PNG, atau WebP.');
        }
        $validated[] = [
            'temporary_path' => $temporaryPath,
            'extension' => $allowedTypes[$mimeType],
        ];
    }

    return $validated;
}

function validateExternalPhotoUrls(string $input): array
{
    if (strlen($input) > 10244) {
        throw new RuntimeException('Daftar URL foto terlalu panjang.');
    }

    $urls = [];
    foreach (preg_split('/\R/', $input) ?: [] as $line) {
        $url = trim($line);
        if ($url === '') {
            continue;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false
            || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Setiap tautan foto harus berupa URL HTTP/HTTPS yang valid.');
        }
        $urls[] = $url;
    }

    $urls = array_values(array_unique($urls));
    if (count($urls) > 5) {
        throw new RuntimeException('Maksimal 5 URL foto yang dapat ditambahkan sekaligus.');
    }

    return $urls;
}

function moveUploadedPhotos(array $photos, ?string $applicationPath = null): array
{
    if (!$photos) {
        return [];
    }

    $directory = dirname(__DIR__) . '/storage/photos';
    if (!is_dir($directory)) {
        error_log('Photo upload directory not found: ' . $directory);
        throw new RuntimeException('Folder storage/photos tidak ditemukan di dalam folder aplikasi.');
    }
    if (!is_writable($directory)) {
        error_log('Photo upload directory is not writable by PHP: ' . $directory);
        throw new RuntimeException('Folder storage/photos ada, tetapi PHP tidak memiliki izin tulis.');
    }

    $stored = [];
    try {
        foreach ($photos as $photo) {
            $filename = bin2hex(random_bytes(16)) . '.' . $photo['extension'];
            $target = $directory . '/' . $filename;
            if (!move_uploaded_file($photo['temporary_path'], $target)) {
                throw new RuntimeException('Foto gagal dipindahkan ke folder penyimpanan.');
            }
            $basePath = $applicationPath ?? dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/tambah-data.php'));
            $basePath = rtrim(str_replace('\\', '/', $basePath), '/.');
            $stored[] = [
                'path' => $target,
                'url' => $basePath . '/storage/photos/' . $filename,
            ];
        }
    } catch (Throwable $exception) {
        foreach ($stored as $photo) {
            if (is_file($photo['path']) && !unlink($photo['path'])) {
                error_log('Unable to remove incomplete photo upload: ' . $photo['path']);
            }
        }
        throw $exception;
    }

    return $stored;
}
