<?php
require_once 'includes/db.php';
require_once 'includes/haversine.php';
$pageTitle = 'Beranda';
include 'includes/header.php';

$popular = db()->query("SELECT * FROM wisata ORDER BY no_urut ASC LIMIT 8")->fetchAll();
$kabupatens = db()->query("SELECT DISTINCT kabupaten_kota FROM wisata WHERE kabupaten_kota IS NOT NULL AND kabupaten_kota<>'' ORDER BY kabupaten_kota")->fetchAll(PDO::FETCH_COLUMN);
$kategori = db()->query("SELECT DISTINCT kelompok_kategori FROM wisata WHERE kelompok_kategori IS NOT NULL AND kelompok_kategori<>'' ORDER BY kelompok_kategori")->fetchAll(PDO::FETCH_COLUMN);
$mapItems = db()->query("SELECT * FROM wisata WHERE lintang IS NOT NULL AND bujur IS NOT NULL ORDER BY no_urut LIMIT 100")->fetchAll();
?>
<main>
  <section class="hero">
    <div class="hero-overlay"></div>
    <div class="hero-content">
      <span class="eyebrow">Eksplorasi Lombok</span>
      <h1>Pecahkan rasa penasaran<br>di setiap sudut Lombok.</h1>
      <p>Temukan destinasi pilihan, petunjuk arah, dan toko lokal terdekat dalam satu perjalanan.</p>
    </div>
  </section>

  <form class="hero-search" id="homeSearch" action="destinasi.php" method="get">
    <label><span>Kata kunci</span><input name="q" placeholder="Pantai, air terjun, desa..." value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"></label>
    <label><span>Kabupaten / Kota</span><select name="kabupaten"><option value="">Semua wilayah</option><?php foreach ($kabupatens as $k): ?><option><?= htmlspecialchars($k) ?></option><?php endforeach; ?></select></label>
    <label><span>Kategori wisata</span><select name="kategori"><option value="">Semua kategori</option><?php foreach ($kategori as $k): ?><option><?= htmlspecialchars($k) ?></option><?php endforeach; ?></select></label>
    <label><span>Radius toko</span><select name="radius"><option value="">Semua jarak</option><option value="1">1 km</option><option value="3">3 km</option><option value="5">5 km</option><option value="10">10 km</option></select></label>
    <button class="btn btn-primary" type="submit">Cari Wisata</button>
  </form>

  <section class="value-strip" aria-label="Keunggulan">
    <article><span>01</span><div><strong>Destinasi Terkurasi</strong><small>Pilihan terbaik di Lombok</small></div></article>
    <article><span>02</span><div><strong>Toko Terdekat Akurat</strong><small>Rekomendasi berbasis jarak</small></div></article>
    <article><span>03</span><div><strong>Peta Interaktif</strong><small>Jelajahi langsung di peta</small></div></article>
    <article><span>04</span><div><strong>Dukung UMKM Lokal</strong><small>Temukan bisnis sekitar</small></div></article>
  </section>

  <section class="section">
    <div class="section-heading"><div><span class="eyebrow">Pilihan untukmu</span><h2>Destinasi Populer</h2></div><a class="text-link" href="destinasi.php">Lihat semua &rarr;</a></div>
    <div class="card-grid">
      <?php foreach ($popular as $w): ?>
        <article class="destination-card">
          <a href="detail-wisata.php?id=<?= (int)$w['id'] ?>" class="card-image">
            <img src="<?= htmlspecialchars($w['gambar_url'] ?: 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=900&q=80') ?>" alt="<?= htmlspecialchars($w['nama_wisata']) ?>">
            <span class="category-badge"><?= htmlspecialchars($w['kelompok_kategori'] ?: $w['kategori']) ?></span>
          </a>
          <div class="card-body">
            <p class="location"><?= htmlspecialchars($w['kabupaten_kota']) ?></p>
            <h3><a href="detail-wisata.php?id=<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['nama_wisata']) ?></a></h3>
            <div class="card-meta"><span>◆ Lokasi destinasi</span><span class="distance-badge">Toko terdekat</span></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section category-section">
    <div class="section-heading"><div><span class="eyebrow">Mulai dari minatmu</span><h2>Jelajahi Berdasarkan Kategori</h2></div></div>
    <div class="category-pills">
      <?php foreach (['Pantai','Air Terjun','Gunung & Bukit','Desa Adat','Kuliner','Gili'] as $cat): ?>
        <a href="destinasi.php?kategori=<?= urlencode($cat) ?>"><span><?= substr($cat,0,1) ?></span><?= htmlspecialchars($cat) ?></a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section map-section">
    <div class="section-heading"><div><span class="eyebrow">Lihat dari atas</span><h2>Eksplorasi Peta Lombok</h2></div></div>
    <div class="split-map">
      <div id="homeMap" data-wisata='<?= htmlspecialchars(json_encode($mapItems, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>'></div>
      <aside id="mapPanel" class="map-panel"><span class="eyebrow">Pilih destinasi</span><h3>Eksplorasi titik di peta</h3><p>Klik pin wisata untuk melihat ringkasan dan toko terdekat.</p></aside>
    </div>
  </section>
</main>
<?php include 'includes/footer.php'; ?>
