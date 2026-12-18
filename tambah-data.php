<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/store-photos.php';

session_start();
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

$errors = [];
$old = [
    'jenis' => 'wisata',
    'nama' => '',
    'kategori' => '',
    'wilayah' => '',
    'alamat' => '',
    'jam_operasional' => '',
    'jam_buka' => '',
    'kisaran_harga' => '',
    'harga_tiket' => '',
    'telepon' => '',
    'website_url' => '',
    'rating' => '',
    'jumlah_ulasan' => '',
    'photo_urls' => '',
    'lintang' => '',
    'bujur' => '',
    'url_gmaps' => '',
];
$postValue = static function (string $key, string $default = ''): string {
    $value = $_POST[$key] ?? $default;
    return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $key => $default) {
        $old[$key] = $postValue($key, $default);
    }

    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        http_response_code(400);
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman lalu kirim kembali.';
    } elseif ($postValue('website') !== '') {
        http_response_code(400);
        $errors[] = 'Kiriman tidak dapat diproses.';
    } else {
        $jenis = $old['jenis'];
        $nama = $old['nama'];
        $kategori = $old['kategori'];
        $wilayah = $old['wilayah'];
        $alamat = $old['alamat'];
        $operatingHours = $old['jam_operasional'];
        $storeOperatingHours = $old['jam_buka'];
        $storePriceRange = $old['kisaran_harga'];
        $ticketPrice = $old['harga_tiket'];
        $telepon = $old['telepon'];
        $websiteUrl = $old['website_url'];
        $ratingValue = null;
        $reviewCountValue = null;
        $mapUrl = $old['url_gmaps'];
        $latitudeRaw = $old['lintang'];
        $longitudeRaw = $old['bujur'];
        $validatedPhotos = [];
        $externalPhotoUrls = [];
        try {
            $validatedPhotos = validateUploadedPhotos($_FILES['photos'] ?? []);
            $externalPhotoUrls = validateExternalPhotoUrls($old['photo_urls']);
        } catch (RuntimeException $exception) {
            $errors[] = $exception->getMessage();
        }
        if (count($validatedPhotos) + count($externalPhotoUrls) > 5) {
            $errors[] = 'Maksimal 5 foto dapat disimpan untuk satu lokasi.';
        }

        if (!in_array($jenis, ['wisata', 'toko'], true)) $errors[] = 'Pilih jenis data yang valid.';
        if ($nama === '' || mb_strlen($nama) > 255) $errors[] = 'Nama wajib diisi dan maksimal 255 karakter.';
        $categoryLimit = $jenis === 'wisata' ? 100 : 120;
        if (mb_strlen($kategori) > $categoryLimit) $errors[] = "Kategori maksimal $categoryLimit karakter.";
        if (mb_strlen($wilayah) > 120) $errors[] = 'Kabupaten/kota maksimal 120 karakter.';
        if ($jenis === 'wisata' && mb_strlen($operatingHours) > 150) $errors[] = 'Jam operasional maksimal 150 karakter.';
        if ($jenis === 'toko' && mb_strlen($storeOperatingHours) > 500) $errors[] = 'Jam operasional toko maksimal 500 karakter.';
        if ($jenis === 'toko' && mb_strlen($storePriceRange) > 150) $errors[] = 'Kisaran harga UMKM maksimal 150 karakter.';
        if ($jenis === 'wisata' && mb_strlen($ticketPrice) > 150) $errors[] = 'Informasi harga tiket maksimal 150 karakter.';
        if (mb_strlen($telepon) > 50) $errors[] = 'Nomor telepon maksimal 50 karakter.';
        if ($jenis === 'toko' && $websiteUrl !== '') {
            $websiteScheme = strtolower((string) parse_url($websiteUrl, PHP_URL_SCHEME));
            if (strlen($websiteUrl) > 2048 || filter_var($websiteUrl, FILTER_VALIDATE_URL) === false
                || !in_array($websiteScheme, ['http', 'https'], true)) {
                $errors[] = 'Website toko harus berupa URL HTTP atau HTTPS yang valid.';
            }
        }
        if ($old['rating'] !== '') {
            $ratingValue = filter_var($old['rating'], FILTER_VALIDATE_FLOAT);
            if ($ratingValue === false || $ratingValue < 0 || $ratingValue > 5
                || !preg_match('/^\d+(?:\.\d{1,2})?$/', $old['rating'])) {
                $errors[] = 'Rating harus berupa angka 0 sampai 5 dengan maksimal 2 angka desimal.';
            }
        }
        if ($old['jumlah_ulasan'] !== '') {
            $reviewCountValue = filter_var($old['jumlah_ulasan'], FILTER_VALIDATE_INT);
            if ($reviewCountValue === false || $reviewCountValue < 0 || $reviewCountValue > 2147483647) {
                $errors[] = 'Jumlah ulasan harus berupa bilangan bulat positif atau nol.';
            }
        }

        if ($mapUrl !== '') {
            $parts = parse_url($mapUrl);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $allowedHosts = ['google.com', 'www.google.com', 'maps.google.com', 'maps.app.goo.gl', 'goo.gl'];
            if (!filter_var($mapUrl, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https' || !in_array($host, $allowedHosts, true)) {
                $errors[] = 'Link lokasi harus berupa URL Google Maps yang valid.';
            } elseif ($latitudeRaw === '' && $longitudeRaw === '') {
                if (preg_match('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $mapUrl, $coordinates)
                    || preg_match('/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $mapUrl, $coordinates)) {
                    $latitudeRaw = $old['lintang'] = $coordinates[1];
                    $longitudeRaw = $old['bujur'] = $coordinates[2];
                } else {
                    $query = [];
                    parse_str((string) ($parts['query'] ?? ''), $query);
                    $coordinateQuery = (string) ($query['q'] ?? $query['query'] ?? '');
                    if (preg_match('/(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', $coordinateQuery, $coordinates)) {
                        $latitudeRaw = $old['lintang'] = $coordinates[1];
                        $longitudeRaw = $old['bujur'] = $coordinates[2];
                    }
                }
            }
        }

        $latitude = null;
        $longitude = null;
        if ($latitudeRaw !== '' || $longitudeRaw !== '') {
            $latitude = filter_var($latitudeRaw, FILTER_VALIDATE_FLOAT);
            $longitude = filter_var($longitudeRaw, FILTER_VALIDATE_FLOAT);
            if ($latitude === false || $longitude === false
                || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                $errors[] = 'Lintang dan bujur harus diisi berpasangan dengan koordinat yang valid.';
            }
        }

        if (!$errors) {
            try {
                $table = $jenis === 'wisata' ? 'wisata' : 'toko';
                $nameColumn = $jenis === 'wisata' ? 'nama_wisata' : 'nama_toko';
                $isDuplicate = false;
                if ($latitude !== null && $longitude !== null) {
                    $duplicate = db()->prepare(
                        "SELECT id FROM $table WHERE $nameColumn = ? AND lintang = ? AND bujur = ? LIMIT 1"
                    );
                    $duplicate->execute([$nama, $latitude, $longitude]);
                    $isDuplicate = (bool) $duplicate->fetchColumn();
                }
                if ($isDuplicate) {
                    $errors[] = 'Lokasi dengan nama dan koordinat yang sama sudah terdaftar.';
                } else {
                    $publicationStatus = ($validatedPhotos || $externalPhotoUrls) ? 'published' : 'pending';
                    $uploadedPhotos = [];
                    db()->beginTransaction();
                    if ($jenis === 'wisata') {
                        $insert = db()->prepare(
                            "INSERT INTO wisata (sumber_data,status_publikasi,status_tinjauan,nama_wisata,kategori,kelompok_kategori,kabupaten_kota,alamat_lengkap,jam_operasional,lintang,bujur,link_gmaps,url_gmaps,harga_tiket,rating,jumlah_ulasan)
                             VALUES ('pengguna',?,'pending',?,?,?,?,?,?,?,?,?,?,?,?,?)"
                        );
                        $insert->execute([
                            $publicationStatus,
                            $nama,
                            $kategori ?: null,
                            $kategori ?: null,
                            $wilayah ?: null,
                            $alamat ?: null,
                            $operatingHours !== '' ? $operatingHours : null,
                            $latitude,
                            $longitude,
                            $mapUrl !== '' && strlen($mapUrl) <= 255 ? $mapUrl : null,
                            $mapUrl ?: null,
                            $ticketPrice !== '' ? $ticketPrice : null,
                            $ratingValue,
                            $reviewCountValue,
                        ]);
                    } else {
                        $insert = db()->prepare(
                            "INSERT INTO toko (sumber_data,status_publikasi,status_tinjauan,query_pencarian,nama_toko,kategori,tipe_toko,telepon,website,alamat,kota_kabupaten,provinsi,negara,lintang,bujur,rating,jumlah_ulasan,jam_buka,kisaran_harga,link_gmaps)
                             VALUES ('pengguna',?,'pending',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                        );
                        $insert->execute([
                            $publicationStatus,
                            'Kiriman pengguna',
                            $nama,
                            $kategori ?: null,
                            $kategori ?: null,
                            $telepon ?: null,
                            $websiteUrl ?: null,
                            $alamat ?: null,
                            $wilayah ?: null,
                            'Nusa Tenggara Barat',
                            'Indonesia',
                            $latitude,
                            $longitude,
                            $ratingValue,
                            $reviewCountValue,
                            $storeOperatingHours !== '' ? $storeOperatingHours : null,
                            $storePriceRange !== '' ? $storePriceRange : null,
                            $mapUrl ?: null,
                        ]);
                    }

                    try {
                        $uploadedPhotos = moveUploadedPhotos($validatedPhotos);
                        $photoInsert = db()->prepare(
                            'INSERT INTO place_photos (place_type, place_id, photo_url) VALUES (?, ?, ?)'
                        );
                        $placeId = (int) db()->lastInsertId();
                        foreach ($uploadedPhotos as $photo) {
                            $photoInsert->execute([$jenis, $placeId, $photo['url']]);
                        }
                        foreach ($externalPhotoUrls as $photoUrl) {
                            $photoInsert->execute([$jenis, $placeId, $photoUrl]);
                        }
                        db()->commit();
                    } catch (RuntimeException $exception) {
                        if (db()->inTransaction()) {
                            db()->rollBack();
                        }
                        foreach ($uploadedPhotos as $photo) {
                            if (is_file($photo['path']) && !unlink($photo['path'])) {
                                error_log('Unable to remove photo after failed submission: ' . $photo['path']);
                            }
                        }
                        throw $exception;
                    }

                    session_regenerate_id(true);
                    $_SESSION['submission_success'] = $publicationStatus === 'published'
                        ? 'Terima kasih. Data sudah tampil di website dan masuk antrean tinjauan admin untuk dilengkapi.'
                        : 'Data diterima untuk ditinjau. Tambahkan minimal satu foto agar data mulai tampil di website.';
                    header('Location: ./#map-section', true, 303);
                    exit;
                }
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            } catch (PDOException $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                foreach ($uploadedPhotos ?? [] as $photo) {
                    if (is_file($photo['path']) && !unlink($photo['path'])) {
                        error_log('Unable to remove photo after failed submission: ' . $photo['path']);
                    }
                }
                error_log('Submission insert failed: ' . $exception->getMessage());
                $errors[] = 'Data gagal disimpan. Periksa kembali isian dan coba lagi.';
            }
        }
    }
}

$pageTitle = 'Tambah Data';
include __DIR__ . '/includes/header.php';
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>
<main class="inner-main">
  <section class="page-hero">
    <span class="eyebrow">Kontribusi komunitas</span>
    <h1>Tambahkan Data Lokasi</h1>
    <p>Kiriman yang memiliki foto langsung tampil di website dan masuk antrean tinjauan. Informasi lokasi yang belum diketahui boleh dikosongkan agar dapat dilengkapi.</p>
  </section>
  <?php if ($errors): ?>
    <div class="submission-message error" role="alert">
      <strong>Data belum dapat disimpan:</strong>
      <ul><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>
  <form class="submission-form" method="post" action="tambah-data" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['csrf_token']) ?>">
    <div class="honeypot" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
    <label>Jenis data
      <select name="jenis">
        <option value="wisata" <?= $old['jenis'] === 'wisata' ? 'selected' : '' ?>>Tempat wisata</option>
        <option value="toko" <?= $old['jenis'] === 'toko' ? 'selected' : '' ?>>Toko / UMKM</option>
      </select>
    </label>
    <label>Nama tempat / toko <span aria-hidden="true">*</span>
      <input name="nama" maxlength="255" value="<?= $escape($old['nama']) ?>" required>
    </label>
    <label>Kategori
      <input name="kategori" maxlength="120" value="<?= $escape($old['kategori']) ?>" placeholder="Contoh: Pantai, Kuliner, Kerajinan">
    </label>
    <label>Kabupaten / kota
      <input name="wilayah" maxlength="120" value="<?= $escape($old['wilayah']) ?>" placeholder="Contoh: Lombok Barat">
    </label>
    <label>Alamat
      <textarea name="alamat" rows="3"><?= $escape($old['alamat']) ?></textarea>
    </label>
    <label>Foto tempat (minimal satu agar tampil)
      <input name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
      <small>Pilih foto JPEG, PNG, atau WebP (maksimal 5 MB per file), atau isi URL langsung di bawah. Maksimal 5 foto gabungan.</small>
    </label>
    <label>URL foto (opsional, satu URL per baris)
      <textarea name="photo_urls" rows="3" maxlength="10244" placeholder="https://contoh.com/foto.jpg"><?= $escape($old['photo_urls']) ?></textarea>
      <small>URL disimpan sebagai tautan eksternal, bukan disalin ke server. Gunakan URL gambar publik langsung; gambar bisa tidak tampil jika situs sumber memblokir hotlink atau menghapusnya.</small>
    </label>
    <label data-wisata-only>Jam operasional (opsional)
      <input name="jam_operasional" maxlength="150" value="<?= $escape($old['jam_operasional']) ?>" placeholder="Contoh: Setiap hari, 08.00-17.00">
    </label>
    <label data-wisata-only>Harga tiket (opsional)
      <input name="harga_tiket" maxlength="150" value="<?= $escape($old['harga_tiket']) ?>" placeholder="Contoh: Rp 10.000 atau Gratis">
    </label>
    <label data-store-only>Jam operasional toko (opsional)
      <input name="jam_buka" maxlength="500" value="<?= $escape($old['jam_buka']) ?>" placeholder="Contoh: Senin-Jumat, 08.00-17.00">
    </label>
    <label data-store-only>Kisaran harga produk/layanan (opsional)
      <input name="kisaran_harga" maxlength="150" value="<?= $escape($old['kisaran_harga']) ?>" placeholder="Contoh: Rp 10.000-50.000">
    </label>
    <label data-store-only>Telepon (khusus toko/UMKM)
      <input name="telepon" maxlength="50" value="<?= $escape($old['telepon']) ?>" inputmode="tel">
    </label>
    <label data-store-only>Website toko (opsional)
      <input name="website_url" type="url" maxlength="2048" value="<?= $escape($old['website_url']) ?>" placeholder="https://contoh.com">
    </label>
    <label>Rating (0-5, opsional)
      <input name="rating" type="number" min="0" max="5" step="0.01" value="<?= $escape($old['rating']) ?>" placeholder="Contoh: 4.5">
      <small>Gunakan rating yang tertera; biarkan kosong jika belum diketahui.</small>
    </label>
    <label>Jumlah ulasan (opsional)
      <input name="jumlah_ulasan" type="number" min="0" max="2147483647" step="1" value="<?= $escape($old['jumlah_ulasan']) ?>" placeholder="Contoh: 120">
      <small>Biarkan kosong jika jumlahnya belum diketahui.</small>
    </label>
    <div class="coordinate-fields">
      <label>Lintang
        <input name="lintang" type="number" step="any" min="-90" max="90" value="<?= $escape($old['lintang']) ?>">
      </label>
      <label>Bujur
        <input name="bujur" type="number" step="any" min="-180" max="180" value="<?= $escape($old['bujur']) ?>">
      </label>
    </div>
    <label>Link Google Maps (opsional)
      <input name="url_gmaps" type="url" value="<?= $escape($old['url_gmaps']) ?>" placeholder="https://maps.google.com/...">
      <small>Koordinat dapat diisi manual atau diambil otomatis dari link Google Maps yang memuat koordinat. Di Google Maps, klik kanan atau tekan lama titik lokasi untuk menyalin koordinat.</small>
    </label>
    <p class="submission-note">Nama wajib diisi. Minimal satu foto diperlukan agar kiriman tampil. Lokasi yang belum lengkap tetap dapat tampil jika sudah ada foto, dan tetap masuk antrean tinjauan admin.</p>
    <button class="btn btn-primary" type="submit">Kirim untuk ditinjau</button>
  </form>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
