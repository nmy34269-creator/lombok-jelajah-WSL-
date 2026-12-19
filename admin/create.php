<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/store-photos.php';
requireAdmin();

$db = db();
$csrfToken = adminCsrfToken();
$validTypes = ['wisata', 'toko'];
$type = is_string($_POST['jenis'] ?? $_GET['jenis'] ?? null)
    && in_array($_POST['jenis'] ?? $_GET['jenis'], $validTypes, true)
    ? (string) ($_POST['jenis'] ?? $_GET['jenis'])
    : 'wisata';
$fields = [
    'jenis', 'nama', 'kategori', 'kelompok_kategori', 'tipe_toko', 'wilayah', 'kecamatan',
    'desa_kelurahan', 'kecamatan_area', 'alamat', 'jam_operasional', 'harga_tiket', 'daya_tarik',
    'jam_buka', 'kisaran_harga', 'telepon', 'website', 'rating', 'jumlah_ulasan', 'deskripsi',
    'lintang', 'bujur', 'url_gmaps', 'photo_urls',
];
$old = array_fill_keys($fields, '');
$old['jenis'] = $type;
$errors = [];
$escape = static fn(mixed $value): string => adminEscape((string) ($value ?? ''));
$uploadedPhotos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $field) {
        $value = $_POST[$field] ?? '';
        $old[$field] = is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }

    try {
        verifyAdminCsrfToken($_POST['csrf_token'] ?? null);
        if (!in_array($old['jenis'], $validTypes, true)) {
            throw new RuntimeException('Pilih jenis data yang valid.');
        }
        $type = $old['jenis'];

        $name = $old['nama'];
        $category = $old['kategori'];
        $region = $old['wilayah'];
        if ($name === '' || mb_strlen($name) > 255) {
            throw new RuntimeException('Nama wajib diisi dan maksimal 255 karakter.');
        }
        if (mb_strlen($category) > ($type === 'wisata' ? 100 : 120)) {
            throw new RuntimeException('Kategori terlalu panjang.');
        }
        if (mb_strlen($region) > 120) {
            throw new RuntimeException('Kabupaten/kota maksimal 120 karakter.');
        }
        if (mb_strlen($old['alamat']) > 10000) {
            throw new RuntimeException('Alamat terlalu panjang.');
        }
        if ($type === 'wisata') {
            if (mb_strlen($old['kelompok_kategori']) > 100) {
                throw new RuntimeException('Kelompok kategori maksimal 100 karakter.');
            }
            if (mb_strlen($old['jam_operasional']) > 150 || mb_strlen($old['harga_tiket']) > 150) {
                throw new RuntimeException('Jam operasional dan harga tiket maksimal 150 karakter.');
            }
        } else {
            if (mb_strlen($old['tipe_toko']) > 120 || mb_strlen($old['telepon']) > 50) {
                throw new RuntimeException('Tipe toko maksimal 120 karakter dan telepon maksimal 50 karakter.');
            }
            if (mb_strlen($old['jam_buka']) > 500 || mb_strlen($old['kisaran_harga']) > 150) {
                throw new RuntimeException('Jam buka maksimal 500 karakter dan kisaran harga maksimal 150 karakter.');
            }
            if ($old['website'] !== '') {
                $websiteScheme = strtolower((string) parse_url($old['website'], PHP_URL_SCHEME));
                if (strlen($old['website']) > 2048 || filter_var($old['website'], FILTER_VALIDATE_URL) === false
                    || !in_array($websiteScheme, ['http', 'https'], true)) {
                    throw new RuntimeException('Website toko harus berupa URL HTTP atau HTTPS yang valid.');
                }
            }
        }

        if ($old['rating'] !== '') {
            $rating = filter_var($old['rating'], FILTER_VALIDATE_FLOAT);
            if ($rating === false || $rating < 0 || $rating > 5
                || !preg_match('/^\d+(?:\.\d{1,2})?$/', $old['rating'])) {
                throw new RuntimeException('Rating harus berupa angka 0 sampai 5 dengan maksimal 2 desimal.');
            }
        }
        if ($old['jumlah_ulasan'] !== '') {
            $reviewCount = filter_var($old['jumlah_ulasan'], FILTER_VALIDATE_INT);
            if ($reviewCount === false || $reviewCount < 0 || $reviewCount > 2147483647) {
                throw new RuntimeException('Jumlah ulasan harus berupa bilangan bulat positif atau nol.');
            }
        }

        $latitude = null;
        $longitude = null;
        if ($old['lintang'] !== '' || $old['bujur'] !== '') {
            $latitude = filter_var($old['lintang'], FILTER_VALIDATE_FLOAT);
            $longitude = filter_var($old['bujur'], FILTER_VALIDATE_FLOAT);
            if ($latitude === false || $longitude === false
                || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                throw new RuntimeException('Lintang dan bujur harus diisi berpasangan dengan koordinat yang valid.');
            }
        }

        $mapUrl = $old['url_gmaps'];
        if ($mapUrl !== '') {
            $parts = parse_url($mapUrl);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $allowedHosts = ['google.com', 'www.google.com', 'maps.google.com', 'maps.app.goo.gl', 'goo.gl'];
            if (strlen($mapUrl) > 2048 || filter_var($mapUrl, FILTER_VALIDATE_URL) === false
                || ($parts['scheme'] ?? '') !== 'https' || !in_array($host, $allowedHosts, true)) {
                throw new RuntimeException('Link lokasi harus berupa URL Google Maps yang valid.');
            }
        }

        $photoInput = $_FILES['photos'] ?? [];
        $validatedPhotos = validateUploadedPhotos(is_array($photoInput) ? $photoInput : []);
        $externalPhotoUrls = validateExternalPhotoUrls($old['photo_urls']);
        if (count($validatedPhotos) + count($externalPhotoUrls) > 5) {
            throw new RuntimeException('Maksimal 5 foto dapat disimpan untuk satu lokasi.');
        }
        $table = $type === 'wisata' ? 'wisata' : 'toko';
        $nameColumn = $type === 'wisata' ? 'nama_wisata' : 'nama_toko';
        if ($latitude !== null && $longitude !== null) {
            $duplicate = $db->prepare(
                "SELECT id FROM $table WHERE $nameColumn = ? AND lintang = ? AND bujur = ? LIMIT 1"
            );
            $duplicate->execute([$name, $latitude, $longitude]);
            if ($duplicate->fetchColumn()) {
                throw new RuntimeException('Lokasi dengan nama dan koordinat yang sama sudah terdaftar.');
            }
        }

        $publicationStatus = ($validatedPhotos || $externalPhotoUrls) ? 'published' : 'pending';
        $db->beginTransaction();
        if ($type === 'wisata') {
            $statement = $db->prepare(
                'INSERT INTO wisata
                    (sumber_data, status_publikasi, status_tinjauan, nama_wisata, kategori,
                     kelompok_kategori, kabupaten_kota, kecamatan, desa_kelurahan, alamat_lengkap,
                     jam_operasional, lintang, bujur, link_gmaps, url_gmaps, harga_tiket, rating,
                     jumlah_ulasan, daya_tarik)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                'admin',
                $publicationStatus,
                'pending',
                $name,
                $category ?: null,
                $old['kelompok_kategori'] ?: ($category ?: null),
                $region ?: null,
                $old['kecamatan'] ?: null,
                $old['desa_kelurahan'] ?: null,
                $old['alamat'] ?: null,
                $old['jam_operasional'] ?: null,
                $latitude,
                $longitude,
                strlen($mapUrl) <= 255 ? ($mapUrl ?: null) : null,
                $mapUrl ?: null,
                $old['harga_tiket'] ?: null,
                $old['rating'] !== '' ? $old['rating'] : null,
                $old['jumlah_ulasan'] !== '' ? $old['jumlah_ulasan'] : null,
                $old['daya_tarik'] ?: null,
            ]);
        } else {
            $statement = $db->prepare(
                'INSERT INTO toko
                    (sumber_data, status_publikasi, status_tinjauan, query_pencarian, nama_toko,
                     kategori, tipe_toko, telepon, website, alamat, kota_kabupaten, kecamatan_area,
                     provinsi, negara, lintang, bujur, rating, jumlah_ulasan, jam_buka, kisaran_harga,
                     deskripsi, link_gmaps)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                'admin',
                $publicationStatus,
                'pending',
                'Input admin',
                $name,
                $category ?: null,
                $old['tipe_toko'] ?: ($category ?: null),
                $old['telepon'] ?: null,
                $old['website'] ?: null,
                $old['alamat'] ?: null,
                $region ?: null,
                $old['kecamatan_area'] ?: null,
                'Nusa Tenggara Barat',
                'Indonesia',
                $latitude,
                $longitude,
                $old['rating'] !== '' ? $old['rating'] : null,
                $old['jumlah_ulasan'] !== '' ? $old['jumlah_ulasan'] : null,
                $old['jam_buka'] ?: null,
                $old['kisaran_harga'] ?: null,
                $old['deskripsi'] ?: null,
                $mapUrl ?: null,
            ]);
        }

        $placeId = (int) $db->lastInsertId();
        $appPath = dirname(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/admin/create.php')));
        $uploadedPhotos = moveUploadedPhotos($validatedPhotos, $appPath);
        if ($uploadedPhotos || $externalPhotoUrls) {
            $photoInsert = $db->prepare(
                'INSERT INTO place_photos (place_type, place_id, photo_url) VALUES (?, ?, ?)'
            );
            foreach ($uploadedPhotos as $photo) {
                $photoInsert->execute([$type, $placeId, $photo['url']]);
            }
            foreach ($externalPhotoUrls as $photoUrl) {
                $photoInsert->execute([$type, $placeId, $photoUrl]);
            }
        }
        $db->commit();

        $_SESSION['admin_flash'] = $publicationStatus === 'published'
            ? 'Data berhasil ditambahkan dan langsung tampil di website. Data masuk antrean tinjauan admin.'
            : 'Data berhasil ditambahkan. Unggah foto dari halaman tinjauan agar data tampil di website.';
        header('Location: ./?' . http_build_query([
            'view' => 'review',
            'kind' => $type,
            'q' => $name,
        ]), true, 303);
        exit;
    } catch (RuntimeException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($uploadedPhotos as $photo) {
            if (is_file($photo['path']) && !unlink($photo['path'])) {
                error_log('Unable to remove admin photo after failed creation: ' . $photo['path']);
            }
        }
        $errors[] = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($uploadedPhotos as $photo) {
            if (is_file($photo['path']) && !unlink($photo['path'])) {
                error_log('Unable to remove admin photo after failed creation: ' . $photo['path']);
            }
        }
        error_log('Admin place creation failed: ' . $exception->getMessage());
        $errors[] = 'Data gagal disimpan. Periksa koneksi database lalu coba lagi.';
    }
}

$pageTitle = 'Tambah Data';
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
    <span class="admin-context">Admin · Tambah Data Lokasi</span>
    <div class="admin-user"><span class="admin-avatar">A</span><span><strong><?= $escape($_SESSION['admin_username'] ?? 'Admin') ?></strong><small>Pengelola data</small></span>
      <form method="post" action="logout"><input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>"><button class="button button-quiet" type="submit">Keluar</button></form>
    </div>
  </header>
  <div class="admin-shell">
    <aside class="admin-sidebar">
      <a href="./"><span>◷</span> Data Belum Lengkap</a>
      <a href="./?view=published"><span>▤</span> Data Sudah Terbit</a>
      <a class="active" href="create"><span>＋</span> Tambah Data</a>
      <a href="../"><span>⌂</span> Lihat Website</a>
      <div class="sidebar-note"><strong>Tambah lokasi</strong><p>Data dengan foto akan langsung tampil dan masuk antrean tinjauan. Tanpa foto, data tersimpan di antrean sampai foto ditambahkan.</p></div>
    </aside>
    <main class="admin-main">
      <section class="admin-heading">
        <div><span class="admin-eyebrow">Kelola lokasi website</span><h1>Tambah Data Wisata & UMKM</h1>
          <p>Isi informasi lokasi dan pilih foto agar data dapat langsung tampil di website.</p></div>
        <a class="button button-light" href="./">Kembali ke daftar</a>
      </section>
      <?php foreach ($errors as $error): ?><div class="notice notice-error" role="alert"><?= $escape($error) ?></div><?php endforeach; ?>
      <section class="admin-create-card">
        <form class="admin-create-form" method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
          <div class="create-fields">
            <label>Jenis data
              <select name="jenis" id="createType">
                <option value="wisata" <?= $type === 'wisata' ? 'selected' : '' ?>>Tempat wisata</option>
                <option value="toko" <?= $type === 'toko' ? 'selected' : '' ?>>Toko / UMKM</option>
              </select>
            </label>
            <label>Nama tempat / toko <em>*</em>
              <input name="nama" maxlength="255" value="<?= $escape($old['nama']) ?>" required>
            </label>
            <label>Kategori
              <input name="kategori" maxlength="<?= $type === 'wisata' ? '100' : '120' ?>" value="<?= $escape($old['kategori']) ?>" placeholder="Contoh: Pantai, kuliner, kerajinan">
            </label>
            <label>Kabupaten / kota
              <input name="wilayah" maxlength="120" value="<?= $escape($old['wilayah']) ?>" placeholder="Contoh: Lombok Barat">
            </label>
          </div>
          <div class="create-fields" data-create-wisata>
            <label>Kelompok kategori wisata
              <input name="kelompok_kategori" maxlength="100" value="<?= $escape($old['kelompok_kategori']) ?>" placeholder="Contoh: Alam, budaya">
            </label>
            <label>Kecamatan
              <input name="kecamatan" maxlength="120" value="<?= $escape($old['kecamatan']) ?>">
            </label>
            <label>Desa / kelurahan
              <input name="desa_kelurahan" maxlength="120" value="<?= $escape($old['desa_kelurahan']) ?>">
            </label>
            <label>Jam operasional
              <input name="jam_operasional" maxlength="150" value="<?= $escape($old['jam_operasional']) ?>" placeholder="Contoh: Setiap hari, 08.00-17.00">
            </label>
            <label>Harga tiket
              <input name="harga_tiket" maxlength="150" value="<?= $escape($old['harga_tiket']) ?>" placeholder="Contoh: Rp 10.000 atau Gratis">
            </label>
            <label>Rating (0-5)
              <input name="rating" type="number" min="0" max="5" step="0.01" value="<?= $escape($old['rating']) ?>" placeholder="Contoh: 4.5">
            </label>
            <label>Jumlah ulasan
              <input name="jumlah_ulasan" type="number" min="0" max="2147483647" step="1" value="<?= $escape($old['jumlah_ulasan']) ?>" placeholder="Contoh: 120">
            </label>
            <label class="create-field-wide">Deskripsi / daya tarik
              <textarea name="daya_tarik" rows="3"><?= $escape($old['daya_tarik']) ?></textarea>
            </label>
          </div>
          <div class="create-fields" data-create-toko hidden>
            <label>Tipe toko
              <input name="tipe_toko" maxlength="120" value="<?= $escape($old['tipe_toko']) ?>">
            </label>
            <label>Kecamatan / area
              <input name="kecamatan_area" maxlength="150" value="<?= $escape($old['kecamatan_area']) ?>">
            </label>
            <label>Telepon
              <input name="telepon" maxlength="50" value="<?= $escape($old['telepon']) ?>" inputmode="tel">
            </label>
            <label>Website toko
              <input name="website" type="url" maxlength="2048" value="<?= $escape($old['website']) ?>" placeholder="https://contoh.com">
            </label>
            <label>Jam operasional
              <input name="jam_buka" maxlength="500" value="<?= $escape($old['jam_buka']) ?>" placeholder="Contoh: Senin-Jumat, 08.00-17.00">
            </label>
            <label>Kisaran harga
              <input name="kisaran_harga" maxlength="150" value="<?= $escape($old['kisaran_harga']) ?>" placeholder="Contoh: Rp 10.000-50.000">
            </label>
            <label>Rating (0-5)
              <input name="rating" type="number" min="0" max="5" step="0.01" value="<?= $escape($old['rating']) ?>">
            </label>
            <label>Jumlah ulasan
              <input name="jumlah_ulasan" type="number" min="0" max="2147483647" step="1" value="<?= $escape($old['jumlah_ulasan']) ?>">
            </label>
            <label class="create-field-wide">Deskripsi toko
              <textarea name="deskripsi" rows="3"><?= $escape($old['deskripsi']) ?></textarea>
            </label>
          </div>
          <div class="create-fields">
            <label class="create-field-wide">Alamat lengkap
              <textarea name="alamat" rows="3"><?= $escape($old['alamat']) ?></textarea>
            </label>
            <label>Lintang
              <input name="lintang" type="number" step="any" min="-90" max="90" value="<?= $escape($old['lintang']) ?>">
            </label>
            <label>Bujur
              <input name="bujur" type="number" step="any" min="-180" max="180" value="<?= $escape($old['bujur']) ?>">
            </label>
            <label class="create-field-wide">Link Google Maps
              <input name="url_gmaps" id="createMapUrl" type="url" maxlength="2048" value="<?= $escape($old['url_gmaps']) ?>" placeholder="https://maps.google.com/...">
              <small>Lintang dan bujur terisi otomatis jika URL memuat koordinat.</small>
            </label>
            <label class="create-field-wide">Foto lokasi
              <input name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
              <small>Pilih foto JPEG, PNG, atau WebP (maksimal 5 MB per file), atau isi URL langsung di bawah. Maksimal 5 foto gabungan.</small>
            </label>
            <label class="create-field-wide">URL foto (opsional, satu URL per baris)
              <textarea name="photo_urls" rows="3" maxlength="10244" placeholder="https://contoh.com/foto.jpg"><?= $escape($old['photo_urls']) ?></textarea>
              <small>URL disimpan sebagai tautan eksternal, bukan disalin ke server. Gunakan URL gambar publik langsung.</small>
            </label>
          </div>
          <p class="create-note">Nama wajib diisi. Minimal satu foto agar data langsung tampil. Foto dan informasi lokasi yang belum tersedia dapat dilengkapi kemudian dari halaman tinjauan admin.</p>
          <div class="editor-actions">
            <button class="button button-primary" type="submit">Simpan data</button>
            <a class="button button-light" href="./">Batal</a>
          </div>
        </form>
      </section>
    </main>
  </div>
  <script src="../assets/js/google-maps-coordinates.js?v=<?= filemtime(__DIR__ . '/../assets/js/google-maps-coordinates.js') ?>" defer></script>
  <script src="../assets/js/admin-create.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin-create.js') ?>" defer></script>
</body>
</html>
