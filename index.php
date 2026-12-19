<?php
require_once 'includes/db.php';
require_once 'includes/haversine.php';
require_once 'includes/operating-hours.php';
require_once 'includes/store-photos.php';
session_start();
$submissionNotice = (string) ($_SESSION['submission_success'] ?? '');
unset($_SESSION['submission_success']);
$pageTitle = 'Beranda';
include 'includes/header.php';

$popular = db()->query("SELECT * FROM wisata WHERE status_publikasi='published' ORDER BY no_urut IS NULL ASC,no_urut ASC,id DESC LIMIT 8")->fetchAll();
$popularPhotos = loadPlacePhotos('wisata', array_column($popular, 'id'));
$kabupatens = db()->query("SELECT DISTINCT kabupaten_kota FROM wisata WHERE status_publikasi='published' AND kabupaten_kota IS NOT NULL AND kabupaten_kota<>'' ORDER BY kabupaten_kota")->fetchAll(PDO::FETCH_COLUMN);
$kategori = db()->query("SELECT DISTINCT kelompok_kategori FROM wisata WHERE status_publikasi='published' AND kelompok_kategori IS NOT NULL AND kelompok_kategori<>'' ORDER BY kelompok_kategori")->fetchAll(PDO::FETCH_COLUMN);
$mapItems = db()->query("SELECT id,nama_wisata,kategori,kelompok_kategori,kabupaten_kota,kecamatan,alamat_lengkap,daya_tarik,lintang,bujur FROM wisata WHERE status_publikasi='published' AND lintang IS NOT NULL AND bujur IS NOT NULL ORDER BY no_urut,id")->fetchAll();
$mapStores = db()->query("SELECT id,nama_toko,kategori,tipe_toko,alamat,kota_kabupaten,lintang,bujur,rating,link_gmaps,website,jam_buka,kisaran_harga FROM toko WHERE status_publikasi='published' AND lintang IS NOT NULL AND bujur IS NOT NULL ORDER BY nama_toko")->fetchAll();
foreach ($mapStores as &$store) {
    $store['jam_buka_ringkas'] = formatStoreOperatingHours((string) ($store['jam_buka'] ?? ''));
}
unset($store);
$tourismTotal = (int) db()->query("SELECT COUNT(*) FROM wisata WHERE status_publikasi='published'")->fetchColumn();
$storeTotal = (int) db()->query("SELECT COUNT(*) FROM toko WHERE status_publikasi='published'")->fetchColumn();
?>
<main>
  <section class="hero">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="eyebrow">Eksplorasi Wisata</span>
      <h1>Pecahkan rasa penasaran<br>di setiap sudut NTB.</h1>
      <p>Temukan destinasi pilihan, petunjuk arah, dan toko lokal terdekat dalam satu perjalanan.</p>
      <div class="hero-stats" aria-label="Jumlah data di NTB Jelajah">
        <article><span class="hero-stat-icon" aria-hidden="true">⊙</span><div><strong><?= number_format($tourismTotal, 0, ',', '.') ?></strong><small>Destinasi Wisata</small></div></article>
        <article><span class="hero-stat-icon" aria-hidden="true">☗</span><div><strong><?= number_format($storeTotal, 0, ',', '.') ?></strong><small>UMKM & Toko Lokal</small></div></article>
      </div>
    </div>
  </section>

  <form class="hero-search" id="homeSearch" action="destinasi" method="get">
    <label><span>Kata kunci</span><input name="q" placeholder="Pantai, air terjun, desa..." value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"></label>
    <label><span>Kabupaten / Kota</span><select name="kabupaten"><option value="">Semua wilayah</option><?php foreach ($kabupatens as $k): ?><option><?= htmlspecialchars($k) ?></option><?php endforeach; ?></select></label>
    <label><span>Kategori wisata</span><select name="kategori"><option value="">Semua kategori</option><?php foreach ($kategori as $k): ?><option><?= htmlspecialchars($k) ?></option><?php endforeach; ?></select></label>
    <label><span>Radius toko</span><select name="radius"><option value="">Semua jarak</option><option value="1">1 km</option><option value="3">3 km</option><option value="5">5 km</option><option value="10">10 km</option></select></label>
    <button class="btn btn-primary" type="submit">Cari Wisata</button>
  </form>

  <section class="value-strip" aria-label="Keunggulan">
    <article><span>01</span><div><strong>Destinasi Wisata</strong><small>Pilihan terbaik di Lombok</small></div></article>
    <article><span>02</span><div><strong>Toko Terdekat</strong><small>Rekomendasi berbasis jarak</small></div></article>
    <article><span>03</span><div><strong>Peta Interaktif</strong><small>Jelajahi langsung di peta</small></div></article>
    <article><span>04</span><div><strong>Dukung UMKM Lokal</strong><small>Temukan bisnis sekitar</small></div></article>
  </section>

  <section class="section">
    <div class="section-heading"><div><span class="eyebrow">Pilihan untukmu</span><h2>Destinasi Populer</h2></div><a class="text-link" href="destinasi">Lihat semua &rarr;</a></div>
    <div class="card-grid">
      <?php foreach ($popular as $w): ?>
        <?php $photoUrl = $popularPhotos[(int) $w['id']][0] ?? 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=900&q=80'; ?>
        <article class="destination-card">
          <a href="wisata?id=<?= (int)$w['id'] ?>" class="card-image">
            <img src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($w['nama_wisata']) ?>">
            <span class="category-badge"><?= htmlspecialchars($w['kelompok_kategori'] ?: $w['kategori']) ?></span>
          </a>
          <div class="card-body">
            <p class="location"><?= htmlspecialchars($w['kabupaten_kota']) ?></p>
            <h3><a href="wisata?id=<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['nama_wisata']) ?></a></h3>
            <div class="destination-rating destination-rating-card"><span class="rating-score"><?= $w['rating'] !== null ? '★ ' . number_format((float) $w['rating'], 1) : 'Belum dinilai' ?></span><span><?= (int) ($w['jumlah_ulasan'] ?? 0) > 0 ? (int) $w['jumlah_ulasan'] . ' ulasan' : 'Belum ada ulasan' ?></span></div>
            <div class="card-meta"><span>◆ Lokasi destinasi</span><span class="distance-badge">Toko terdekat</span></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section category-section">
    <div class="section-heading"><div><span class="eyebrow">Mulai dari minatmu</span><h2>Jelajahi Berdasarkan Kategori</h2></div></div>
    <div class="category-pills">
      <?php foreach ($kategori as $cat): ?>
        <a href="destinasi?kategori=<?= urlencode($cat) ?>"><span><?= htmlspecialchars(mb_substr($cat, 0, 1, 'UTF-8')) ?></span><?= htmlspecialchars($cat) ?></a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section map-section" id="map-section">
    <div class="section-heading"><div><span class="eyebrow">Lihat dari atas</span><h2>Eksplorasi Peta Wilayah NTB</h2></div></div>
    <?php if ($submissionNotice !== ''): ?><p class="submission-message success" role="status"><?= htmlspecialchars($submissionNotice, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <div class="split-map">
      <div class="home-map-wrap">
        <div class="map-layer-controls" role="group" aria-label="Pilih lokasi yang ditampilkan">
          <label><input id="showWisataLayer" type="checkbox" checked> Wisata (<?= count($mapItems) ?>)</label>
          <label><input id="showTokoLayer" type="checkbox"> Toko & UMKM (<?= count($mapStores) ?>)</label>
        </div>
        <div id="homeMap"
          data-wisata='<?= htmlspecialchars(json_encode($mapItems, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
          data-toko='<?= htmlspecialchars(json_encode($mapStores, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'></div>
      </div>
      <aside id="mapPanel" class="map-panel"><span class="eyebrow">Pilih lokasi</span><h3>Eksplorasi titik di peta</h3><p>Klik pin wisata untuk melihat ringkasan dan toko terdekat, atau aktifkan layer toko untuk melihat titik yang tersimpan di database.</p></aside>
    </div>
    <p class="map-data-note">Peta memakai koordinat dari database: <?= count($mapItems) ?> dari <?= $tourismTotal ?> lokasi wisata memiliki koordinat. Lokasi tanpa koordinat tidak diberi pin perkiraan.</p>
  </section>
</main>
<?php include 'includes/footer.php'; ?>
