<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/store-photos.php';
requireAdmin();

$db = db();
$errors = [];
$flash = (string) ($_SESSION['admin_flash'] ?? '');
unset($_SESSION['admin_flash']);
$csrfToken = adminCsrfToken();
$validTypes = ['wisata', 'toko'];
$type = is_string($_GET['type'] ?? null) && in_array($_GET['type'], $validTypes, true)
    ? $_GET['type']
    : 'wisata';
$selectedId = max(0, (int) ($_GET['id'] ?? 0));
$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$view = ($_GET['view'] ?? '') === 'published' ? 'published' : 'review';
$kindFilter = is_string($_GET['kind'] ?? null)
    && in_array($_GET['kind'], ['wisata', 'toko'], true)
    ? $_GET['kind']
    : '';
$filter = is_string($_GET['filter'] ?? null)
    && in_array($_GET['filter'], ['all', 'photo', 'contact', 'location', 'description'], true)
    ? $_GET['filter']
    : 'all';
$search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$formValues = [];
$removePhotoIds = [];
$photoCleanupFailed = false;

$essentialWisata = "(COALESCE(TRIM(w.nama_wisata), '') = ''
    OR COALESCE(NULLIF(TRIM(w.kategori), ''), NULLIF(TRIM(w.kelompok_kategori), ''), '') = ''
    OR COALESCE(TRIM(w.kabupaten_kota), '') = ''
    OR COALESCE(TRIM(w.alamat_lengkap), '') = ''
    OR NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type='wisata' AND p.place_id=w.id)
    OR w.lintang IS NULL OR w.bujur IS NULL
    OR w.lintang < -90 OR w.lintang > 90 OR w.bujur < -180 OR w.bujur > 180)";
$essentialToko = "(COALESCE(TRIM(t.nama_toko), '') = ''
    OR COALESCE(TRIM(COALESCE(NULLIF(TRIM(t.kategori), ''), NULLIF(TRIM(t.tipe_toko), ''))), '') = ''
    OR COALESCE(TRIM(t.kota_kabupaten), '') = ''
    OR COALESCE(TRIM(t.alamat), '') = ''
    OR NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type='toko' AND p.place_id=t.id)
    OR t.lintang IS NULL OR t.bujur IS NULL
    OR t.lintang < -90 OR t.lintang > 90 OR t.bujur < -180 OR t.bujur > 180)";
$reviewWisata = "(w.status_tinjauan = 'pending' OR $essentialWisata) AND w.status_publikasi <> 'rejected'";
$reviewToko = "(t.status_tinjauan = 'pending' OR $essentialToko) AND t.status_publikasi <> 'rejected'";

$loadRecord = static function (string $recordType, int $id) use ($db): ?array {
    if ($id < 1 || !in_array($recordType, ['wisata', 'toko'], true)) {
        return null;
    }
    $statement = $db->prepare("SELECT * FROM $recordType WHERE id = ?");
    $statement->execute([$id]);
    $row = $statement->fetch();
    return $row ?: null;
};
$loadPhotoRecords = static function (string $recordType, int $id) use ($db): array {
    $statement = $db->prepare(
        'SELECT id, photo_url FROM place_photos WHERE place_type = ? AND place_id = ? ORDER BY id'
    );
    $statement->execute([$recordType, $id]);
    $photos = [];
    foreach ($statement->fetchAll() as $row) {
        $url = trim((string) $row['photo_url']);
        if (isPlacePhotoUrl($url)) {
            $photos[] = ['id' => (int) $row['id'], 'url' => $url];
        }
    }
    return $photos;
};
$localPhotoPath = static function (string $photoUrl): ?string {
    $applicationPath = dirname(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')));
    $applicationPath = rtrim(str_replace('\\', '/', $applicationPath), '/.');
    $prefix = $applicationPath . '/storage/photos/';
    $urlPath = parse_url($photoUrl, PHP_URL_PATH);
    if (!is_string($urlPath) || !str_starts_with($urlPath, $prefix)) {
        return null;
    }

    $filename = substr($urlPath, strlen($prefix));
    if (preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/D', $filename) !== 1) {
        return null;
    }
    return dirname(__DIR__) . '/storage/photos/' . $filename;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyAdminCsrfToken($_POST['csrf_token'] ?? null);
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $record = $loadRecord($type, $selectedId);
        if (!$record) {
            throw new RuntimeException('Data yang dipilih tidak ditemukan.');
        }

        if ($action === 'reject') {
            $statement = $db->prepare(
                "UPDATE $type SET status_publikasi = 'rejected', status_tinjauan = 'rejected' WHERE id = ?"
            );
            $statement->execute([$selectedId]);
            $_SESSION['admin_flash'] = 'Data diarsipkan dan tidak ditampilkan di website.';
            header('Location: ./?view=review', true, 303);
            exit;
        }

        if (!in_array($action, ['save', 'review'], true)) {
            throw new RuntimeException('Aksi tidak dikenali.');
        }

        $fields = $type === 'wisata'
            ? [
                'nama_wisata', 'kategori', 'kelompok_kategori', 'kabupaten_kota', 'kecamatan',
                'desa_kelurahan', 'alamat_lengkap', 'lintang', 'bujur', 'url_gmaps', 'link_gmaps',
                'daya_tarik', 'jam_operasional', 'harga_tiket', 'rating', 'jumlah_ulasan', 'photo_urls',
            ]
            : [
                'nama_toko', 'kategori', 'tipe_toko', 'kota_kabupaten', 'kecamatan_area', 'alamat',
                'lintang', 'bujur', 'telepon', 'website', 'jam_buka', 'kisaran_harga', 'rating',
                'jumlah_ulasan', 'deskripsi', 'link_gmaps', 'photo_urls',
            ];
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            $formValues[$field] = is_string($value) || is_numeric($value) ? trim((string) $value) : '';
        }
        $submittedPhotoIds = $_POST['remove_photo_ids'] ?? [];
        if (!is_array($submittedPhotoIds)) {
            throw new RuntimeException('Pilihan foto untuk dihapus tidak valid.');
        }
        $removePhotoIds = [];
        foreach ($submittedPhotoIds as $photoId) {
            if (!is_string($photoId) && !is_int($photoId)) {
                throw new RuntimeException('Pilihan foto untuk dihapus tidak valid.');
            }
            $photoId = (string) $photoId;
            if (!ctype_digit($photoId) || (int) $photoId < 1) {
                throw new RuntimeException('Pilihan foto untuk dihapus tidak valid.');
            }
            $removePhotoIds[] = (int) $photoId;
        }
        $removePhotoIds = array_values(array_unique($removePhotoIds));

        $nameField = $type === 'wisata' ? 'nama_wisata' : 'nama_toko';
        $regionField = $type === 'wisata' ? 'kabupaten_kota' : 'kota_kabupaten';
        $addressField = $type === 'wisata' ? 'alamat_lengkap' : 'alamat';
        $hoursField = $type === 'wisata' ? 'jam_operasional' : 'jam_buka';
        if ($formValues[$nameField] === '' || mb_strlen($formValues[$nameField]) > 255) {
            throw new RuntimeException('Nama wajib diisi dan maksimal 255 karakter.');
        }
        if (mb_strlen($formValues['kategori']) > ($type === 'wisata' ? 100 : 120)) {
            throw new RuntimeException('Kategori terlalu panjang.');
        }
        if (mb_strlen($formValues[$regionField]) > 120) {
            throw new RuntimeException('Kabupaten/kota maksimal 120 karakter.');
        }
        if ($type === 'wisata' && mb_strlen($formValues['kelompok_kategori']) > 100) {
            throw new RuntimeException('Kelompok kategori maksimal 100 karakter.');
        }
        if ($type === 'toko' && mb_strlen($formValues['tipe_toko']) > 120) {
            throw new RuntimeException('Tipe toko maksimal 120 karakter.');
        }
        if ($type === 'toko' && mb_strlen($formValues['telepon']) > 50) {
            throw new RuntimeException('Nomor telepon maksimal 50 karakter.');
        }
        if ($type === 'wisata' && mb_strlen($formValues[$hoursField]) > 150) {
            throw new RuntimeException('Jam operasional maksimal 150 karakter.');
        }
        if ($type === 'wisata' && mb_strlen($formValues['harga_tiket']) > 150) {
            throw new RuntimeException('Informasi harga tiket maksimal 150 karakter.');
        }
        if ($type === 'toko' && mb_strlen($formValues['kisaran_harga']) > 150) {
            throw new RuntimeException('Kisaran harga maksimal 150 karakter.');
        }

        $latitudeRaw = $formValues['lintang'];
        $longitudeRaw = $formValues['bujur'];
        $latitude = null;
        $longitude = null;
        if ($latitudeRaw !== '' || $longitudeRaw !== '') {
            $latitude = filter_var($latitudeRaw, FILTER_VALIDATE_FLOAT);
            $longitude = filter_var($longitudeRaw, FILTER_VALIDATE_FLOAT);
            if ($latitude === false || $longitude === false || $latitude < -90 || $latitude > 90
                || $longitude < -180 || $longitude > 180) {
                throw new RuntimeException('Lintang dan bujur harus diisi berpasangan dengan koordinat yang valid.');
            }
        }

        $mapUrlFields = $type === 'wisata'
            ? ['url_gmaps' => 'Link Google Maps']
            : ['link_gmaps' => 'Link Google Maps'];
        foreach ($mapUrlFields as $urlField => $label) {
            $url = $formValues[$urlField];
            if ($url !== '') {
                $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false
                    || !in_array($scheme, ['http', 'https'], true)) {
                    throw new RuntimeException("$label harus berupa URL HTTP/HTTPS yang valid.");
                }
            }
        }
        if ($type === 'toko' && $formValues['website'] !== '') {
            $scheme = strtolower((string) parse_url($formValues['website'], PHP_URL_SCHEME));
            if (strlen($formValues['website']) > 2048 || filter_var($formValues['website'], FILTER_VALIDATE_URL) === false
                || !in_array($scheme, ['http', 'https'], true)) {
                throw new RuntimeException('Website toko harus berupa URL HTTP/HTTPS yang valid.');
            }
        }

        if ($formValues['rating'] !== '') {
            $rating = filter_var($formValues['rating'], FILTER_VALIDATE_FLOAT);
            if ($rating === false || $rating < 0 || $rating > 5
                || !preg_match('/^\d+(?:\.\d{1,2})?$/', $formValues['rating'])) {
                throw new RuntimeException('Rating harus berupa angka 0 sampai 5 dengan maksimal 2 desimal.');
            }
        }
        if ($formValues['jumlah_ulasan'] !== '') {
            $reviewCount = filter_var($formValues['jumlah_ulasan'], FILTER_VALIDATE_INT);
            if ($reviewCount === false || $reviewCount < 0 || $reviewCount > 2147483647) {
                throw new RuntimeException('Jumlah ulasan harus berupa bilangan bulat positif atau nol.');
            }
        }

        $validatedPhotos = validateUploadedPhotos($_FILES['photos'] ?? []);
        $externalPhotoUrls = validateExternalPhotoUrls($formValues['photo_urls']);
        $existingPhotoRecords = $loadPhotoRecords($type, $selectedId);
        $existingPhotosById = [];
        foreach ($existingPhotoRecords as $photo) {
            $existingPhotosById[$photo['id']] = $photo;
        }
        $photosToRemove = [];
        foreach ($removePhotoIds as $photoId) {
            if (!isset($existingPhotosById[$photoId])) {
                throw new RuntimeException('Salah satu foto yang dipilih sudah tidak tersedia. Muat ulang halaman.');
            }
            $photosToRemove[] = $existingPhotosById[$photoId];
        }
        $remainingPhotoUrls = [];
        foreach ($existingPhotoRecords as $photo) {
            if (!in_array($photo['id'], $removePhotoIds, true)) {
                $remainingPhotoUrls[] = $photo['url'];
            }
        }
        $externalPhotoUrls = array_values(array_filter(
            $externalPhotoUrls,
            static fn(string $url): bool => !in_array($url, $remainingPhotoUrls, true)
        ));
        $remainingPhotoCount = count($existingPhotoRecords) - count($photosToRemove);
        if ($remainingPhotoCount + count($validatedPhotos) + count($externalPhotoUrls) > 5) {
            throw new RuntimeException('Jumlah foto setelah perubahan maksimal 5 per lokasi.');
        }
        $category = trim($formValues['kategori']);
        $region = trim($formValues[$regionField]);
        $address = trim($formValues[$addressField]);
        $missingRequired = [];
        if ($formValues[$nameField] === '') {
            $missingRequired[] = 'nama';
        }
        if ($category === '' && ($type === 'wisata'
            ? trim($formValues['kelompok_kategori']) === ''
            : trim($formValues['tipe_toko']) === '')) {
            $missingRequired[] = 'kategori';
        }
        if ($region === '') {
            $missingRequired[] = 'kabupaten/kota';
        }
        if ($address === '') {
            $missingRequired[] = 'alamat';
        }
        if ($latitude === null || $longitude === null) {
            $missingRequired[] = 'koordinat';
        }
        if ($remainingPhotoCount + count($validatedPhotos) + count($externalPhotoUrls) === 0) {
            $missingRequired[] = 'foto';
        }
        if ($action === 'review' && $missingRequired) {
            throw new RuntimeException('Lengkapi data wajib sebelum menandai tinjauan selesai: ' . implode(', ', $missingRequired) . '.');
        }

        $publicationStatus = $formValues[$nameField] !== ''
            && ($remainingPhotoCount + count($validatedPhotos) + count($externalPhotoUrls) > 0)
            ? 'published'
            : 'pending';
        $newPhotos = [];
        $db->beginTransaction();
        if ($type === 'wisata') {
            $statement = $db->prepare(
                "UPDATE wisata SET nama_wisata=?, kategori=?, kelompok_kategori=?, kabupaten_kota=?,
                 kecamatan=?, desa_kelurahan=?, alamat_lengkap=?, lintang=?, bujur=?, url_gmaps=?,
                 link_gmaps=?, daya_tarik=?, jam_operasional=?, harga_tiket=?, rating=?, jumlah_ulasan=?,
                 status_publikasi=?, status_tinjauan=?
                 WHERE id=?"
            );
            $statement->execute([
                $formValues['nama_wisata'],
                $formValues['kategori'] ?: null,
                $formValues['kelompok_kategori'] ?: null,
                $formValues['kabupaten_kota'] ?: null,
                $formValues['kecamatan'] ?: null,
                $formValues['desa_kelurahan'] ?: null,
                $formValues['alamat_lengkap'] ?: null,
                $latitude,
                $longitude,
                $formValues['url_gmaps'] ?: null,
                $formValues['link_gmaps'] ?: null,
                $formValues['daya_tarik'] ?: null,
                $formValues['jam_operasional'] ?: null,
                $formValues['harga_tiket'] ?: null,
                $formValues['rating'] !== '' ? $formValues['rating'] : null,
                $formValues['jumlah_ulasan'] !== '' ? $formValues['jumlah_ulasan'] : null,
                $publicationStatus,
                $action === 'review' ? 'reviewed' : 'pending',
                $selectedId,
            ]);
        } else {
            $statement = $db->prepare(
                "UPDATE toko SET nama_toko=?, kategori=?, tipe_toko=?, kota_kabupaten=?, kecamatan_area=?,
                 alamat=?, lintang=?, bujur=?, telepon=?, website=?, jam_buka=?, kisaran_harga=?, rating=?,
                 jumlah_ulasan=?, deskripsi=?, link_gmaps=?, status_publikasi=?, status_tinjauan=? WHERE id=?"
            );
            $statement->execute([
                $formValues['nama_toko'],
                $formValues['kategori'] ?: null,
                $formValues['tipe_toko'] ?: null,
                $formValues['kota_kabupaten'] ?: null,
                $formValues['kecamatan_area'] ?: null,
                $formValues['alamat'] ?: null,
                $latitude,
                $longitude,
                $formValues['telepon'] ?: null,
                $formValues['website'] ?: null,
                $formValues['jam_buka'] ?: null,
                $formValues['kisaran_harga'] ?: null,
                $formValues['rating'] !== '' ? $formValues['rating'] : null,
                $formValues['jumlah_ulasan'] !== '' ? $formValues['jumlah_ulasan'] : null,
                $formValues['deskripsi'] ?: null,
                $formValues['link_gmaps'] ?: null,
                $publicationStatus,
                $action === 'review' ? 'reviewed' : 'pending',
                $selectedId,
            ]);
        }

        if ($photosToRemove) {
            $deletePhoto = $db->prepare(
                'DELETE FROM place_photos WHERE id = ? AND place_type = ? AND place_id = ?'
            );
            foreach ($photosToRemove as $photo) {
                $deletePhoto->execute([$photo['id'], $type, $selectedId]);
            }
        }

        if ($validatedPhotos || $externalPhotoUrls) {
            $appPath = dirname(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')));
            $newPhotos = moveUploadedPhotos($validatedPhotos, $appPath);
            $photoInsert = $db->prepare(
                'INSERT INTO place_photos (place_type, place_id, photo_url) VALUES (?, ?, ?)'
            );
            foreach ($newPhotos as $photo) {
                $photoInsert->execute([$type, $selectedId, $photo['url']]);
            }
            foreach ($externalPhotoUrls as $photoUrl) {
                $photoInsert->execute([$type, $selectedId, $photoUrl]);
            }
        }
        $db->commit();
        $successMessage = $action === 'review'
            ? 'Perubahan disimpan, data sudah ditinjau, dan tampil di website.'
            : ($publicationStatus === 'published'
                ? 'Perubahan disimpan. Data tetap tampil dan masih menunggu tinjauan.'
                : 'Perubahan disimpan. Data menunggu minimal satu foto sebelum tampil dan tetap masuk antrean tinjauan.');
        if ($photosToRemove) {
            $photoReference = $db->prepare('SELECT 1 FROM place_photos WHERE photo_url = ? LIMIT 1');
            foreach ($photosToRemove as $photo) {
                $photoReference->execute([$photo['url']]);
                if ($photoReference->fetchColumn() !== false) {
                    continue;
                }
                $filePath = $localPhotoPath($photo['url']);
                if ($filePath !== null && is_file($filePath) && !unlink($filePath)) {
                    error_log('Unable to remove admin photo file: ' . $filePath);
                    $photoCleanupFailed = true;
                }
            }
            $successMessage .= ' ' . count($photosToRemove) . ' foto dihapus dari galeri.';
        }
        if (!empty($photoCleanupFailed)) {
            $successMessage .= ' Sebagian berkas lokal gagal dihapus dari penyimpanan.';
        }
        $_SESSION['admin_flash'] = $successMessage;
        $redirectParams = [
            'view' => $view,
            'filter' => $filter,
            'kind' => $kindFilter,
            'q' => $search,
            'page' => $requestedPage,
        ];
        if ($view === 'published' || $action === 'save') {
            $redirectParams['type'] = $type;
            $redirectParams['id'] = $selectedId;
        }
        $redirectUrl = './?' . http_build_query($redirectParams);
        header('Location: ' . $redirectUrl, true, 303);
        exit;
    } catch (RuntimeException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($newPhotos ?? [] as $photo) {
            if (is_file($photo['path']) && !unlink($photo['path'])) {
                error_log('Unable to remove admin photo after failed update: ' . $photo['path']);
            }
        }
        $errors[] = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($newPhotos ?? [] as $photo) {
            if (is_file($photo['path']) && !unlink($photo['path'])) {
                error_log('Unable to remove admin photo after failed update: ' . $photo['path']);
            }
        }
        error_log('Admin content review failed: ' . $exception->getMessage());
        $errors[] = 'Data gagal disimpan. Periksa koneksi database lalu coba lagi.';
    }
}

$items = [];
$fetchRows = static function (string $recordType, string $where, array $params = []) use ($db): array {
    if ($recordType === 'wisata') {
        $sql = "SELECT 'wisata' AS place_type, w.id, w.nama_wisata AS name,
                    COALESCE(NULLIF(w.kategori, ''), w.kelompok_kategori, '') AS category,
                    w.kabupaten_kota AS region, w.alamat_lengkap AS address, w.lintang, w.bujur,
                    w.sumber_data, w.status_publikasi, w.status_tinjauan, w.created_at, w.jam_operasional AS hours,
                    NULL AS phone, w.daya_tarik AS description,
                    (SELECT COUNT(*) FROM place_photos p WHERE p.place_type='wisata' AND p.place_id=w.id) AS photo_count,
                    (SELECT photo_url FROM place_photos p WHERE p.place_type='wisata' AND p.place_id=w.id ORDER BY p.id LIMIT 1) AS photo_url
                 FROM wisata w WHERE $where";
    } else {
        $sql = "SELECT 'toko' AS place_type, t.id, t.nama_toko AS name,
                    COALESCE(NULLIF(t.kategori, ''), t.tipe_toko, '') AS category,
                    t.kota_kabupaten AS region, t.alamat AS address, t.lintang, t.bujur,
                    t.sumber_data, t.status_publikasi, t.status_tinjauan, t.created_at, t.jam_buka AS hours,
                    t.telepon AS phone, t.deskripsi AS description,
                    (SELECT COUNT(*) FROM place_photos p WHERE p.place_type='toko' AND p.place_id=t.id) AS photo_count,
                    (SELECT photo_url FROM place_photos p WHERE p.place_type='toko' AND p.place_id=t.id ORDER BY p.id LIMIT 1) AS photo_url
                 FROM toko t WHERE $where";
    }
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
};

$reviewRows = array_merge(
    $fetchRows('wisata', $reviewWisata),
    $fetchRows('toko', $reviewToko)
);
foreach ($reviewRows as &$row) {
    $row['missing'] = [];
    if (trim((string) $row['category']) === '') $row['missing'][] = 'Kategori';
    if (trim((string) $row['region']) === '') $row['missing'][] = 'Kabupaten/kota';
    if (trim((string) $row['address']) === '') $row['missing'][] = 'Alamat';
    if ($row['lintang'] === null || $row['bujur'] === null) $row['missing'][] = 'Koordinat';
    if ((int) $row['photo_count'] === 0) $row['missing'][] = 'Foto';
    if ($row['place_type'] === 'toko' && trim((string) $row['phone']) === '') $row['missing'][] = 'Telepon (disarankan)';
    if (trim((string) $row['hours']) === '') $row['missing'][] = 'Jam operasional (disarankan)';
    if (trim((string) $row['description']) === '') $row['missing'][] = 'Deskripsi (disarankan)';
}
unset($row);

$dashboardStats = [
    'pending' => count($reviewRows),
    'photo' => 0,
    'contact' => 0,
    'location' => 0,
];
foreach ($reviewRows as $row) {
    if ((int) $row['photo_count'] === 0) $dashboardStats['photo']++;
    if (($row['place_type'] === 'toko' && trim((string) $row['phone']) === '') || trim((string) $row['hours']) === '') {
        $dashboardStats['contact']++;
    }
    if (trim((string) $row['address']) === '' || $row['lintang'] === null || $row['bujur'] === null) {
        $dashboardStats['location']++;
    }
}

if ($view === 'published') {
    $items = array_merge(
        $fetchRows('wisata', "w.status_publikasi = 'published' AND w.status_tinjauan = 'reviewed'"),
        $fetchRows('toko', "t.status_publikasi = 'published' AND t.status_tinjauan = 'reviewed'")
    );
    foreach ($items as &$row) {
        $row['missing'] = [];
        if (trim((string) $row['category']) === '') $row['missing'][] = 'Kategori';
        if (trim((string) $row['region']) === '') $row['missing'][] = 'Kabupaten/kota';
        if (trim((string) $row['address']) === '') $row['missing'][] = 'Alamat';
        if ($row['lintang'] === null || $row['bujur'] === null) $row['missing'][] = 'Koordinat';
        if ((int) $row['photo_count'] === 0) $row['missing'][] = 'Foto';
        if ($row['place_type'] === 'toko' && trim((string) $row['phone']) === '') $row['missing'][] = 'Telepon (disarankan)';
        if (trim((string) $row['hours']) === '') $row['missing'][] = 'Jam operasional (disarankan)';
        if (trim((string) $row['description']) === '') $row['missing'][] = 'Deskripsi (disarankan)';
    }
    unset($row);
} else {
    $items = $reviewRows;
}

if ($filter !== 'all') {
    $items = array_values(array_filter($items, static function (array $row) use ($filter): bool {
        return match ($filter) {
            'photo' => (int) $row['photo_count'] === 0,
            'contact' => ($row['place_type'] === 'toko' && trim((string) $row['phone']) === '')
                || trim((string) $row['hours']) === '',
            'location' => trim((string) $row['address']) === '' || $row['lintang'] === null || $row['bujur'] === null,
            'description' => trim((string) $row['description']) === '',
            default => true,
        };
    }));
}
if ($search !== '') {
    $needle = mb_strtolower($search);
    $items = array_values(array_filter($items, static function (array $row) use ($needle): bool {
        $searchable = mb_strtolower(implode(' ', [
            (string) $row['name'], (string) $row['category'], (string) $row['region'],
        ]));
        return str_contains($searchable, $needle);
    }));
}
if ($kindFilter !== '') {
    $items = array_values(array_filter($items, static fn(array $row): bool => $row['place_type'] === $kindFilter));
}
usort($items, static fn(array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));

$pageSize = 15;
$page = $requestedPage;
$totalItems = count($items);
$pages = max(1, (int) ceil($totalItems / $pageSize));
$page = min($page, $pages);
$visibleItems = array_slice($items, ($page - 1) * $pageSize, $pageSize);
$pageWindowSize = 7;
$startPage = max(1, min($page - (int) floor(($pageWindowSize - 1) / 2), $pages - $pageWindowSize + 1));
$endPage = min($pages, $startPage + $pageWindowSize - 1);
$paginationUrl = static fn(int $pageNumber): string => '?' . http_build_query([
    'view' => $view,
    'filter' => $filter,
    'kind' => $kindFilter,
    'q' => $search,
    'page' => $pageNumber,
]);
$selectionIsVisible = false;
foreach ($visibleItems as $visibleItem) {
    if ($visibleItem['place_type'] === $type && (int) $visibleItem['id'] === $selectedId) {
        $selectionIsVisible = true;
        break;
    }
}
if (!$selectionIsVisible) {
    if ($visibleItems) {
        $type = (string) $visibleItems[0]['place_type'];
        $selectedId = (int) $visibleItems[0]['id'];
    } else {
        $selectedId = 0;
    }
}

$selected = $loadRecord($type, $selectedId);
if ($selectedId > 0 && !$selected) {
    $errors[] = 'Data yang dipilih sudah tidak tersedia.';
}
if ($selected && $formValues) {
    $selected = array_replace($selected, $formValues);
}
$selectedPhotoRecords = $selected && $selectedId > 0 ? $loadPhotoRecords($type, $selectedId) : [];
$selectedPhotos = array_column($selectedPhotoRecords, 'url');
$escape = static fn(mixed $value): string => adminEscape((string) ($value ?? ''));
$selectedName = $selected
    ? (string) ($type === 'wisata' ? $selected['nama_wisata'] : $selected['nama_toko'])
    : '';
$selectedCategory = $selected
    ? (string) ($type === 'wisata'
        ? ($selected['kategori'] ?: $selected['kelompok_kategori'])
        : ($selected['kategori'] ?: $selected['tipe_toko']))
    : '';
$selectedRegion = $selected
    ? (string) ($type === 'wisata' ? $selected['kabupaten_kota'] : $selected['kota_kabupaten'])
    : '';
$selectedMissing = [];
if ($selected) {
    if ($selectedCategory === '') $selectedMissing[] = 'Kategori';
    if ($selectedRegion === '') $selectedMissing[] = 'Kabupaten/kota';
    $selectedAddress = (string) ($type === 'wisata' ? $selected['alamat_lengkap'] : $selected['alamat']);
    if (trim($selectedAddress) === '') $selectedMissing[] = 'Alamat';
    if ($selected['lintang'] === null || $selected['bujur'] === null) $selectedMissing[] = 'Koordinat';
    if (!$selectedPhotos) $selectedMissing[] = 'Foto';
}
$pageTitle = 'Kelengkapan Data';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $escape($pageTitle) ?> - NTB Jelajah</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin.css') ?>">
</head>
<body class="admin-page">
  <header class="admin-topbar">
    <a class="admin-brand" href="../"><span class="brand-mark">N</span><span>NTB <strong>Jelajah</strong></span></a>
    <span class="admin-context">Admin · Cek Kelengkapan Data</span>
    <div class="admin-user"><span class="admin-avatar">A</span><span><strong><?= $escape($_SESSION['admin_username'] ?? 'Admin') ?></strong><small>Pengelola data</small></span>
      <form method="post" action="logout"><input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><button class="button button-quiet" type="submit">Keluar</button></form>
    </div>
  </header>
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a class="<?= $view === 'review' ? 'active' : '' ?>" href="./"><span>◷</span> Data Belum Lengkap <b><?= number_format($dashboardStats['pending']) ?></b></a>
      <a class="<?= $view === 'published' ? 'active' : '' ?>" href="./?view=published"><span>▤</span> Data Sudah Terbit</a>
      <a href="create"><span>＋</span> Tambah Data</a>
      <a href="../"><span>⌂</span> Lihat Website</a>
      <div class="sidebar-note"><strong>Aturan tayang & tinjauan</strong><p>Lokasi yang belum lengkap tetap tayang dan masuk antrean tinjauan.</p><p>Minimal satu foto diperlukan agar data bisa tampil. Lengkapi lokasi dan foto untuk menyelesaikan tinjauan.</p></div>
    </aside>
    <main class="admin-main">
      <section class="admin-heading">
        <div><span class="admin-eyebrow">Kelola kualitas informasi</span><h1><?= $view === 'published' ? 'Data Sudah Terbit' : 'Tinjau & Lengkapi Data' ?></h1>
          <p><?= $view === 'published' ? 'Periksa atau perbarui informasi yang sedang tampil di website.' : 'Data tetap tampil selama ditinjau. Lengkapi informasi dan tandai tinjauan selesai setelah diverifikasi.' ?></p></div>
        <span class="live-badge"><i></i> Perubahan langsung ke website</span>
      </section>
      <?php if ($flash !== ''): ?><div class="notice notice-success" role="status"><?= $escape($flash) ?></div><?php endif; ?>
      <?php foreach ($errors as $error): ?><div class="notice notice-error" role="alert"><?= $escape($error) ?></div><?php endforeach; ?>
      <section class="stat-grid" aria-label="Ringkasan kelengkapan">
        <article class="stat-card"><span class="stat-icon">⇩</span><div><small>Data dalam antrean</small><strong><?= number_format($dashboardStats['pending']) ?></strong><span>Perlu ditinjau admin</span></div></article>
        <article class="stat-card"><span class="stat-icon">▧</span><div><small>Belum ada foto</small><strong><?= number_format($dashboardStats['photo']) ?></strong><span>Perlu foto sebelum tampil</span></div></article>
        <article class="stat-card"><span class="stat-icon">☎</span><div><small>Kurang kontak / jam</small><strong><?= number_format($dashboardStats['contact']) ?></strong><span>Informasi pendukung</span></div></article>
        <article class="stat-card"><span class="stat-icon">⌖</span><div><small>Kurang alamat / koordinat</small><strong><?= number_format($dashboardStats['location']) ?></strong><span>Wajib untuk lokasi akurat</span></div></article>
      </section>
      <form class="admin-filters" method="get" action="./">
        <input type="hidden" name="view" value="<?= $escape($view) ?>">
        <input type="hidden" name="filter" value="<?= $escape($filter) ?>">
        <input type="hidden" name="page" value="1">
        <nav class="filter-tabs" aria-label="Filter kelengkapan">
          <?php foreach (['all' => 'Semua', 'photo' => 'Kurang Foto', 'contact' => 'Kurang Kontak/Jam', 'location' => 'Alamat/Koordinat', 'description' => 'Deskripsi'] as $key => $label): ?>
            <a class="<?= $filter === $key ? 'active' : '' ?>" href="?<?= http_build_query(['view' => $view, 'filter' => $key, 'kind' => $kindFilter, 'q' => $search, 'page' => 1]) ?>"><?= $escape($label) ?><?= $key === 'all' && $view === 'review' ? ' (' . number_format($dashboardStats['pending']) . ')' : '' ?></a>
          <?php endforeach; ?>
        </nav>
        <div class="filter-controls">
          <select name="kind" aria-label="Jenis data" onchange="this.form.requestSubmit()">
            <option value="">Semua jenis</option>
            <option value="wisata" <?= $kindFilter === 'wisata' ? 'selected' : '' ?>>Tempat wisata</option>
            <option value="toko" <?= $kindFilter === 'toko' ? 'selected' : '' ?>>Toko & UMKM</option>
          </select>
          <input type="search" name="q" value="<?= $escape($search) ?>" placeholder="Cari nama, kategori, wilayah...">
          <button class="button button-light" type="submit">Cari</button>
        </div>
      </form>
      <?php
        $selectedItemUrl = static fn(array $row): string => './?' . http_build_query([
            'type' => $row['place_type'], 'id' => $row['id'], 'view' => $view, 'filter' => $filter,
            'kind' => $kindFilter, 'q' => $search, 'page' => $page,
        ]);
      ?>
      <section class="review-layout">
        <div class="record-list" aria-label="Daftar lokasi">
          <?php if (!$visibleItems): ?>
            <div class="empty-state"><span>✓</span><strong>Tidak ada data pada filter ini</strong><p>Coba ubah filter atau kata kunci pencarian.</p></div>
          <?php endif; ?>
          <?php foreach ($visibleItems as $row):
            $isSelected = $row['place_type'] === $type && (int) $row['id'] === $selectedId;
            $filled = 1 + (trim((string) $row['category']) !== '' ? 1 : 0)
                + (trim((string) $row['region']) !== '' ? 1 : 0)
                + (trim((string) $row['address']) !== '' ? 1 : 0)
                + ($row['lintang'] !== null && $row['bujur'] !== null ? 1 : 0)
                + ((int) $row['photo_count'] > 0 ? 1 : 0);
            $percent = (int) round($filled / 6 * 100);
            $cardMissing = $row['missing'];
          ?>
            <a class="record-card <?= $isSelected ? 'selected' : '' ?>" href="<?= $escape($selectedItemUrl($row)) ?>">
              <span class="record-image">
                <?php if ($row['photo_url'] && isPlacePhotoUrl((string) $row['photo_url'])): ?><img src="<?= $escape($row['photo_url']) ?>" alt="" loading="lazy"><?php else: ?><span><?= $row['place_type'] === 'wisata' ? '⌖' : '◇' ?></span><?php endif; ?>
              </span>
              <span class="record-copy"><strong><?= $escape($row['name']) ?></strong><small><?= $row['place_type'] === 'wisata' ? 'Wisata' : 'Toko / UMKM' ?> · <?= $escape($row['category'] ?: 'Kategori belum diisi') ?> · <?= $escape($row['region'] ?: 'Wilayah belum diisi') ?></small>
                <span class="missing-tags"><?php if ($row['status_tinjauan'] === 'pending'): ?><i>Menunggu tinjauan</i><?php endif; ?><i><?= $row['status_publikasi'] === 'published' ? 'Tampil di web' : 'Perlu foto agar tampil' ?></i><?php foreach (array_slice($cardMissing, 0, 3) as $missing): ?><i><?= $escape($missing) ?></i><?php endforeach; ?></span>
              </span>
              <span class="record-progress"><small><?= $row['status_tinjauan'] === 'reviewed' ? 'Ditinjau' : 'Kelengkapan' ?></small><strong><?= $row['status_tinjauan'] === 'reviewed' ? '✓' : $percent . '%' ?></strong><span class="progress-track"><i style="width:<?= $percent ?>%"></i></span></span>
            </a>
          <?php endforeach; ?>
          <?php if ($pages > 1): ?>
            <nav class="admin-pagination" aria-label="Halaman data">
              <?php if ($page > 1): ?><a class="pagination-step" href="<?= $escape($paginationUrl($page - 1)) ?>" aria-label="Halaman sebelumnya">‹</a><?php endif; ?>
              <?php if ($startPage > 1): ?><a href="<?= $escape($paginationUrl(1)) ?>">1</a><?php if ($startPage > 2): ?><span class="pagination-ellipsis" aria-hidden="true">…</span><?php endif; ?><?php endif; ?>
              <?php for ($pageNumber = $startPage; $pageNumber <= $endPage; $pageNumber++): ?>
                <a class="<?= $pageNumber === $page ? 'active' : '' ?>" href="<?= $escape($paginationUrl($pageNumber)) ?>" <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a>
              <?php endfor; ?>
              <?php if ($endPage < $pages): ?><?php if ($endPage < $pages - 1): ?><span class="pagination-ellipsis" aria-hidden="true">…</span><?php endif; ?><a href="<?= $escape($paginationUrl($pages)) ?>"><?= $pages ?></a><?php endif; ?>
              <?php if ($page < $pages): ?><a class="pagination-step" href="<?= $escape($paginationUrl($page + 1)) ?>" aria-label="Halaman berikutnya">›</a><?php endif; ?>
            </nav>
          <?php endif; ?>
        </div>
        <div class="editor-panel">
          <?php if (!$selected): ?>
            <div class="empty-editor"><span>✦</span><h2>Pilih data untuk ditinjau</h2><p>Pilih lokasi dari daftar untuk mengisi atau memperbaiki informasinya.</p></div>
          <?php else: ?>
            <form method="post" enctype="multipart/form-data" action="./?type=<?= $escape($type) ?>&id=<?= $selectedId ?>&view=<?= $escape($view) ?>&filter=<?= $escape($filter) ?>&kind=<?= $escape($kindFilter) ?>&q=<?= rawurlencode($search) ?>&page=<?= $page ?>">
              <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
              <div class="editor-heading"><div><span class="admin-eyebrow"><?= $type === 'wisata' ? 'Tempat wisata' : 'Toko & UMKM' ?> · <?= $escape($selected['sumber_data'] === 'pengguna' ? 'Kontribusi pengguna' : 'Dataset utama') ?></span><h2>Lengkapi Informasi</h2></div><div class="status-pair"><span class="status-chip status-<?= $escape($selected['status_tinjauan']) ?>"><?= $escape($selected['status_tinjauan'] === 'reviewed' ? 'Sudah ditinjau' : ($selected['status_tinjauan'] === 'rejected' ? 'Diarsipkan' : 'Menunggu tinjauan')) ?></span><span class="status-chip status-<?= $selected['status_publikasi'] === 'published' ? 'published' : 'pending' ?>"><?= $selected['status_publikasi'] === 'published' ? 'Tampil di web' : 'Belum tayang · perlu foto' ?></span></div></div>
              <div class="selected-summary"><strong><?= $escape($selectedName) ?></strong><span><?= $escape($selectedCategory ?: 'Kategori belum diisi') ?> · <?= $escape($selectedRegion ?: 'Wilayah belum diisi') ?></span><?php if ($selected['created_at']): ?><small>Ditambahkan <?= $escape(date('d M Y', strtotime((string) $selected['created_at']))) ?></small><?php endif; ?></div>
              <p class="required-note"><b>Aturan:</b> minimal satu foto diperlukan agar data tampil. Data dengan foto tetap terlihat meski informasi lokasi belum lengkap; lengkapi nama, kategori, kabupaten/kota, alamat, dan koordinat untuk menyelesaikan tinjauan.</p>
              <?php if ($type === 'wisata'): ?>
                <div class="editor-fields">
                  <label>Nama tempat <em>*</em><input name="nama_wisata" maxlength="255" required value="<?= $escape($selected['nama_wisata']) ?>"></label>
                  <div class="field-pair"><label>Kategori <em>*</em><input name="kategori" maxlength="100" value="<?= $escape($selected['kategori']) ?>" placeholder="Pantai, air terjun, budaya..."></label><label>Kelompok kategori<input name="kelompok_kategori" maxlength="100" value="<?= $escape($selected['kelompok_kategori']) ?>"></label></div>
                  <div class="field-pair"><label>Kabupaten / kota <em>*</em><input name="kabupaten_kota" maxlength="120" value="<?= $escape($selected['kabupaten_kota']) ?>"></label><label>Kecamatan<input name="kecamatan" maxlength="120" value="<?= $escape($selected['kecamatan']) ?>"></label></div>
                  <label>Desa / kelurahan<input name="desa_kelurahan" maxlength="120" value="<?= $escape($selected['desa_kelurahan']) ?>"></label>
                  <label>Alamat lengkap <em>*</em><textarea name="alamat_lengkap" rows="2"><?= $escape($selected['alamat_lengkap']) ?></textarea></label>
                  <div class="field-pair"><label>Lintang <em>*</em><input name="lintang" type="number" step="any" min="-90" max="90" value="<?= $escape($selected['lintang']) ?>"></label><label>Bujur <em>*</em><input name="bujur" type="number" step="any" min="-180" max="180" value="<?= $escape($selected['bujur']) ?>"></label></div>
                  <label>Deskripsi / daya tarik<textarea name="daya_tarik" rows="3"><?= $escape($selected['daya_tarik']) ?></textarea></label>
                  <div class="field-pair"><label>Jam operasional<input name="jam_operasional" maxlength="150" value="<?= $escape($selected['jam_operasional']) ?>"></label><label>Harga tiket<input name="harga_tiket" maxlength="150" value="<?= $escape($selected['harga_tiket']) ?>"></label></div>
                  <div class="field-pair"><label>Rating (0-5)<input name="rating" type="number" min="0" max="5" step="0.01" value="<?= $escape($selected['rating']) ?>"></label><label>Jumlah ulasan<input name="jumlah_ulasan" type="number" min="0" max="2147483647" step="1" value="<?= $escape($selected['jumlah_ulasan']) ?>"></label></div>
                  <label>Link Google Maps<input name="url_gmaps" type="url" maxlength="2048" value="<?= $escape($selected['url_gmaps']) ?>" placeholder="https://maps.google.com/..."><small>Lintang dan bujur terisi otomatis jika URL memuat koordinat.</small></label>
                  <input type="hidden" name="link_gmaps" value="<?= $escape($selected['link_gmaps']) ?>">
                </div>
              <?php else: ?>
                <div class="editor-fields">
                  <label>Nama toko / UMKM <em>*</em><input name="nama_toko" maxlength="255" required value="<?= $escape($selected['nama_toko']) ?>"></label>
                  <div class="field-pair"><label>Kategori <input name="kategori" maxlength="120" value="<?= $escape($selected['kategori']) ?>" placeholder="Kuliner, kerajinan..."></label><label>Tipe toko <input name="tipe_toko" maxlength="120" value="<?= $escape($selected['tipe_toko']) ?>"></label></div>
                  <div class="field-pair"><label>Kabupaten / kota <em>*</em><input name="kota_kabupaten" maxlength="120" value="<?= $escape($selected['kota_kabupaten']) ?>"></label><label>Kecamatan / area<input name="kecamatan_area" maxlength="150" value="<?= $escape($selected['kecamatan_area']) ?>"></label></div>
                  <label>Alamat lengkap <em>*</em><textarea name="alamat" rows="2"><?= $escape($selected['alamat']) ?></textarea></label>
                  <div class="field-pair"><label>Lintang <em>*</em><input name="lintang" type="number" step="any" min="-90" max="90" value="<?= $escape($selected['lintang']) ?>"></label><label>Bujur <em>*</em><input name="bujur" type="number" step="any" min="-180" max="180" value="<?= $escape($selected['bujur']) ?>"></label></div>
                  <div class="field-pair"><label>Telepon<input name="telepon" maxlength="50" inputmode="tel" value="<?= $escape($selected['telepon']) ?>"></label><label>Jam buka<input name="jam_buka" value="<?= $escape($selected['jam_buka']) ?>" placeholder="Setiap hari, 08.00-17.00"></label></div>
                  <div class="field-pair"><label>Website<input name="website" type="url" maxlength="2048" value="<?= $escape($selected['website']) ?>" placeholder="https://..."></label><label>Kisaran harga<input name="kisaran_harga" maxlength="150" value="<?= $escape($selected['kisaran_harga']) ?>"></label></div>
                  <div class="field-pair"><label>Rating<input name="rating" type="number" min="0" max="5" step="0.01" value="<?= $escape($selected['rating']) ?>"></label><label>Jumlah ulasan<input name="jumlah_ulasan" type="number" min="0" step="1" value="<?= $escape($selected['jumlah_ulasan']) ?>"></label></div>
                  <label>Deskripsi<textarea name="deskripsi" rows="3"><?= $escape($selected['deskripsi']) ?></textarea></label>
                  <label>Link Google Maps<input name="link_gmaps" type="url" maxlength="2048" value="<?= $escape($selected['link_gmaps']) ?>" placeholder="https://maps.google.com/..."><small>Lintang dan bujur terisi otomatis jika URL memuat koordinat.</small></label>
                </div>
              <?php endif; ?>
              <div class="photo-manager">
                <strong>Foto tempat <em>* minimal satu agar tampil</em></strong>
                <span><?= count($selectedPhotos) ?> foto tersimpan · maks. 5 foto per lokasi</span>
                <div class="photo-thumbnails">
                  <?php foreach ($selectedPhotoRecords as $photo): ?>
                    <label class="photo-thumbnail">
                      <input type="checkbox" name="remove_photo_ids[]" value="<?= $photo['id'] ?>" aria-label="Tandai foto untuk dihapus" <?= in_array($photo['id'], $removePhotoIds, true) ? 'checked' : '' ?>>
                      <img src="<?= $escape($photo['url']) ?>" alt="Foto lokasi" loading="lazy">
                      <span class="photo-remove-icon" aria-hidden="true"></span>
                    </label>
                  <?php endforeach; ?>
                </div>
                <input name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
                <label>URL foto baru (opsional, satu URL per baris)
                  <textarea name="photo_urls" rows="3" maxlength="10244" placeholder="https://contoh.com/foto.jpg"><?= $escape($formValues['photo_urls'] ?? '') ?></textarea>
                </label>
                <small>URL disimpan sebagai tautan eksternal, bukan disalin ke server; gunakan URL gambar publik langsung. Tekan ikon × untuk menghapus foto tersimpan. Foto baru dari file dan URL digabung, maksimal 5 foto per lokasi.</small>
              </div>
              <?php if ($selectedMissing): ?><div class="required-warning"><strong>Masih perlu dilengkapi untuk menyelesaikan tinjauan:</strong> <?= $escape(implode(', ', $selectedMissing)) ?>. Data berfoto tetap terlihat selama proses ini.</div><?php else: ?><div class="complete-note">✓ Informasi wajib sudah tersedia dan dapat ditandai selesai ditinjau.</div><?php endif; ?>
              <div class="editor-actions"><button class="button button-primary" type="submit" name="action" value="review">✓ Simpan & Tandai Ditinjau</button><button class="button button-light" type="submit" name="action" value="save">Simpan, Tetap Tinjau</button><button class="button button-danger" type="submit" name="action" value="reject" formnovalidate onclick="return confirm('Arsipkan data ini? Data tidak akan tampil di website.')">Arsipkan</button></div>
              <p class="real-time-note">Perubahan informasi langsung terlihat di website. Data baru tetap tampil selama menunggu tinjauan.</p>
            </form>
          <?php endif; ?>
        </div>
      </section>
    </main>
  </div>
  <script src="../assets/js/google-maps-coordinates.js?v=<?= filemtime(__DIR__ . '/../assets/js/google-maps-coordinates.js') ?>" defer></script>
</body>
</html>
