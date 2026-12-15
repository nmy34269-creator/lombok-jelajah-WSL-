<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';

session_start();
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

$errors = [];
$old = [
    'jenis' => 'wisata',
    'nama' => '',
    'kategori' => '',
    'wilayah' => '',
    'alamat' => '',
    'telepon' => '',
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
        $telepon = $old['telepon'];
        $mapUrl = $old['url_gmaps'];
        $latitudeRaw = $old['lintang'];
        $longitudeRaw = $old['bujur'];

        if (!in_array($jenis, ['wisata', 'toko'], true)) $errors[] = 'Pilih jenis data yang valid.';
        if ($nama === '' || mb_strlen($nama) > 255) $errors[] = 'Nama wajib diisi dan maksimal 255 karakter.';
        $categoryLimit = $jenis === 'wisata' ? 100 : 120;
        if (mb_strlen($kategori) > $categoryLimit) $errors[] = "Kategori maksimal $categoryLimit karakter.";
        if ($wilayah === '' || mb_strlen($wilayah) > 120) $errors[] = 'Kabupaten/kota wajib diisi dan maksimal 120 karakter.';
        if ($alamat === '') $errors[] = 'Alamat wajib diisi.';
        if (mb_strlen($telepon) > 50) $errors[] = 'Nomor telepon maksimal 50 karakter.';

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

        $latitude = filter_var($latitudeRaw, FILTER_VALIDATE_FLOAT);
        $longitude = filter_var($longitudeRaw, FILTER_VALIDATE_FLOAT);
        if ($latitude === false || $longitude === false
            || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            $errors[] = 'Koordinat lintang dan bujur wajib valid. Isi manual atau gunakan link Google Maps yang memuat koordinat.';
        }

        if (!$errors) {
            try {
                $table = $jenis === 'wisata' ? 'wisata' : 'toko';
                $nameColumn = $jenis === 'wisata' ? 'nama_wisata' : 'nama_toko';
                $duplicate = db()->prepare(
                    "SELECT id FROM $table WHERE $nameColumn = ? AND lintang = ? AND bujur = ? LIMIT 1"
                );
                $duplicate->execute([$nama, $latitude, $longitude]);
                if ($duplicate->fetchColumn()) {
                    $errors[] = 'Lokasi dengan nama dan koordinat yang sama sudah terdaftar.';
                } else {
                    if ($jenis === 'wisata') {
                        $insert = db()->prepare(
                            "INSERT INTO wisata (sumber_data,nama_wisata,kategori,kelompok_kategori,kabupaten_kota,alamat_lengkap,lintang,bujur,link_gmaps,url_gmaps)
                             VALUES ('pengguna',?,?,?,?,?,?,?,?,?)"
                        );
                        $insert->execute([
                            $nama,
                            $kategori ?: null,
                            $kategori ?: null,
                            $wilayah,
                            $alamat,
                            $latitude,
                            $longitude,
                            $mapUrl !== '' && strlen($mapUrl) <= 255 ? $mapUrl : null,
                            $mapUrl ?: null,
                        ]);
                    } else {
                        $insert = db()->prepare(
                            "INSERT INTO toko (sumber_data,query_pencarian,nama_toko,kategori,tipe_toko,telepon,alamat,kota_kabupaten,provinsi,negara,lintang,bujur,link_gmaps)
                             VALUES ('pengguna',?,?,?,?,?,?,?,?,?,?,?,?)"
                        );
                        $insert->execute([
                            'Kiriman pengguna',
                            $nama,
                            $kategori ?: null,
                            $kategori ?: null,
                            $telepon ?: null,
                            $alamat,
                            $wilayah,
                            'Nusa Tenggara Barat',
                            'Indonesia',
                            $latitude,
                            $longitude,
                            $mapUrl ?: null,
                        ]);
                    }

                    session_regenerate_id(true);
                    $_SESSION['submission_success'] = $jenis === 'wisata'
                        ? 'Lokasi wisata berhasil ditambahkan. Pin terbaru tersedia di peta beranda.'
                        : 'Toko berhasil ditambahkan. Aktifkan layer Toko & UMKM pada peta beranda untuk melihat pin lokasinya.';
                    header('Location: index.php#map-section', true, 303);
                    exit;
                }
            } catch (PDOException $exception) {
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
    <h1>Tambahkan Lokasi</h1>
    <p>Data akan langsung tersimpan dan tampil di direktori. Lokasi harus memiliki koordinat yang benar agar pin peta tepat.</p>
  </section>
  <?php if ($errors): ?>
    <div class="submission-message error" role="alert">
      <strong>Data belum dapat disimpan:</strong>
      <ul><?php foreach ($errors as $error): ?><li><?= $escape($error) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>
  <form class="submission-form" method="post" action="tambah-data.php">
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
    <label>Kabupaten / kota <span aria-hidden="true">*</span>
      <input name="wilayah" maxlength="120" value="<?= $escape($old['wilayah']) ?>" placeholder="Contoh: Lombok Barat" required>
    </label>
    <label>Alamat <span aria-hidden="true">*</span>
      <textarea name="alamat" rows="3" required><?= $escape($old['alamat']) ?></textarea>
    </label>
    <label data-store-only>Telepon (khusus toko/UMKM)
      <input name="telepon" maxlength="50" value="<?= $escape($old['telepon']) ?>" inputmode="tel">
    </label>
    <div class="coordinate-fields">
      <label>Lintang <span aria-hidden="true">*</span>
        <input name="lintang" type="number" step="any" min="-90" max="90" value="<?= $escape($old['lintang']) ?>">
      </label>
      <label>Bujur <span aria-hidden="true">*</span>
        <input name="bujur" type="number" step="any" min="-180" max="180" value="<?= $escape($old['bujur']) ?>">
      </label>
    </div>
    <label>Link Google Maps (opsional)
      <input name="url_gmaps" type="url" value="<?= $escape($old['url_gmaps']) ?>" placeholder="https://maps.google.com/...">
      <small>Koordinat dapat diisi manual atau diambil otomatis dari link Google Maps yang memuat koordinat. Di Google Maps, klik kanan atau tekan lama titik lokasi untuk menyalin koordinat.</small>
    </label>
    <p class="submission-note">Pastikan nama, alamat, dan pin lokasi akurat. Kiriman langsung dipublikasikan.</p>
    <button class="btn btn-primary" type="submit">Simpan & tampilkan lokasi</button>
  </form>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
