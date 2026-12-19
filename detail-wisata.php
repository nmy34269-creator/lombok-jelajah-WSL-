<?php
require_once 'includes/db.php';
require_once 'includes/haversine.php';
require_once 'includes/maps.php';
require_once 'includes/operating-hours.php';
require_once 'includes/store-photos.php';
$id=(int)($_GET['id']??0);
$stmt=db()->prepare("SELECT * FROM wisata WHERE id=? AND status_publikasi='published'");$stmt->execute([$id]);$w=$stmt->fetch();
if(!$w){http_response_code(404);$pageTitle='Tidak Ditemukan';include 'includes/header.php';echo '<main class="inner-main"><h1>Destinasi tidak ditemukan</h1><a class="btn btn-primary" href="destinasi">Lihat destinasi</a></main>';include 'includes/footer.php';exit;}
$wisataPhotos=loadPlacePhotos('wisata',[(int)$w['id']]);
$wisataGallery=storePhotoGalleryData([],$wisataPhotos[(int)$w['id']]??[]);
$wisataPhoto=$wisataGallery['urls'][0]??'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=900&q=80';
$wisataPhotoJson=json_encode($wisataGallery,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);
$pageTitle=$w['nama_wisata'];include 'includes/header.php';
$storeCategoryRows=db()->query("SELECT tipe_toko,kategori,subtypes,nama_toko FROM toko WHERE status_publikasi='published' AND tipe_toko IS NOT NULL AND tipe_toko<>'' ORDER BY tipe_toko")->fetchAll();
$storeCategories=[];
foreach($storeCategoryRows as $storeCategoryRow){if(isTourismRelevantStore($storeCategoryRow))$storeCategories[]=$storeCategoryRow['tipe_toko'];}
$storeCategories=array_values(array_unique($storeCategories));
$stores=[];$nearest=[];$radiusMaxKm=10.0;
if($w['lintang']&&$w['bujur']){$stores=db()->query("SELECT * FROM toko WHERE status_publikasi='published' AND lintang IS NOT NULL AND bujur IS NOT NULL")->fetchAll();$nearest=nearestStores((float)$w['lintang'],(float)$w['bujur'],$stores,$radiusMaxKm,5);}
else{$stores=db()->query("SELECT * FROM toko WHERE status_publikasi='published' AND lintang IS NOT NULL AND bujur IS NOT NULL")->fetchAll();$nearest=storesByArea($stores,(string)$w['kecamatan'],(string)$w['kabupaten_kota'],5);$areaLabel=$w['kecamatan']?'Kecamatan '.$w['kecamatan']:'Area '.$w['kabupaten_kota'];foreach($nearest as &$store)$store['jarak_label']=$areaLabel;unset($store);}
$hasCoordinates=$w['lintang']!==null&&$w['bujur']!==null;
$storePhotoMap=loadPlacePhotos('toko',array_column($nearest,'id'));
?>
<main class="detail-main">
  <section class="detail-hero" style="background-image:linear-gradient(90deg,rgba(18,39,30,.82),rgba(18,39,30,.15)),url('<?= htmlspecialchars($wisataPhoto,ENT_QUOTES,'UTF-8') ?>')">
    <a class="detail-back" href="destinasi" aria-label="Kembali ke halaman sebelumnya"><span class="detail-back-icon" aria-hidden="true">&larr;</span><span class="detail-back-label">Kembali</span></a>
    <div><span class="category-badge"><?= htmlspecialchars($w['kelompok_kategori']?:$w['kategori']) ?></span><h1><?= htmlspecialchars($w['nama_wisata']) ?></h1><p>◆ <?= htmlspecialchars($w['kabupaten_kota']) ?><?php if($w['kecamatan']): ?> · <?= htmlspecialchars($w['kecamatan']) ?><?php endif;?></p><div class="destination-rating destination-rating-hero"><span class="rating-score"><?= $w['rating'] !== null ? '★ ' . number_format((float) $w['rating'], 1) : 'Belum dinilai' ?></span><span><?= (int) ($w['jumlah_ulasan'] ?? 0) > 0 ? (int) $w['jumlah_ulasan'] . ' ulasan' : 'Belum ada ulasan' ?></span></div></div>
    <?php if($wisataGallery['urls']): ?><button class="btn btn-primary store-photo-trigger detail-hero-gallery" type="button" data-store-name="<?= htmlspecialchars($w['nama_wisata'],ENT_QUOTES,'UTF-8') ?>" data-photos="<?= htmlspecialchars($wisataPhotoJson,ENT_QUOTES,'UTF-8') ?>">Lihat <?= count($wisataGallery['urls']) ?> foto</button><?php endif;?>
  </section>
  <div class="detail-layout">
    <div class="detail-content">
      <section class="info-card"><span class="eyebrow">Tentang destinasi</span><h2>Rasakan pengalaman Lombok</h2><p><?= nl2br(htmlspecialchars($w['daya_tarik']?:'Nikmati keindahan alam dan pengalaman lokal di destinasi ini.')) ?></p><dl><div><dt>Alamat</dt><dd><?= htmlspecialchars($w['alamat_lengkap']?:'-') ?></dd></div><div><dt>Jam operasional</dt><dd><?= htmlspecialchars($w['jam_operasional']?:'-') ?></dd></div><div><dt>Harga tiket</dt><dd><?= htmlspecialchars($w['harga_tiket']?:'Informasi belum tersedia') ?></dd></div></dl><div class="map-actions"><?php if($w['url_gmaps']): ?><a class="btn btn-outline" target="_blank" rel="noopener" href="<?= htmlspecialchars($w['url_gmaps']) ?>">Lihat lokasi di Google Maps</a><?php endif; ?><a class="btn btn-primary" target="_blank" rel="noopener" href="<?= htmlspecialchars(googleMapsDirectionsUrl($w)) ?>">Rute ke destinasi</a></div></section>
      <section class="detail-map-card">
        <div class="section-heading"><div><span class="eyebrow">Lokasi & rekomendasi</span><h2>Peta wisata & rute toko</h2></div></div>
        <?php if(!$hasCoordinates): ?><p class="map-fallback-note">Jarak pasti belum dapat dihitung karena koordinat wisata belum tersedia. Toko ditampilkan berdasarkan area <?= htmlspecialchars($w['kecamatan']?:$w['kabupaten_kota']) ?>.</p><?php endif; ?>
        <div id="detailMap" data-wisata='<?= htmlspecialchars(json_encode($w,JSON_UNESCAPED_UNICODE),ENT_QUOTES) ?>'><iframe class="google-map-frame" title="Lokasi <?= htmlspecialchars($w['nama_wisata']) ?>" src="<?= htmlspecialchars(googleMapsEmbedUrl($w)) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div>
      </section>
      <section>
        <div class="radius-controls">
          <label><span>Radius:</span><select id="radiusSelect" aria-describedby="radiusHelp" <?= $hasCoordinates ? '' : 'disabled' ?>><option value="1">1 km</option><option value="3">3 km</option><option value="5">5 km</option><option value="10" selected>10 km (maks.)</option></select>
            <?php if (!$hasCoordinates): ?><small id="radiusHelp" class="radius-help">Koordinat wisata belum tersedia atau belum terverifikasi; toko berdasarkan area ditampilkan tanpa jarak/radius akurat.</small><?php else: ?><small id="radiusHelp" class="radius-help">Radius maksimal 10 km. Toko di luar radius tidak ditampilkan.</small><?php endif; ?>
          </label>
          <label><span>Jenis toko:</span><select id="storeCategory"><option value="">Semua jenis</option><?php foreach ($storeCategories as $category): ?><option value="<?= htmlspecialchars($category) ?>"><?= htmlspecialchars($category) ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="store-list" id="storeList">
          <?php foreach ($nearest as $s):
            $websiteUrl = trim((string) ($s['website'] ?? ''));
            $websiteScheme = strtolower((string) parse_url($websiteUrl, PHP_URL_SCHEME));
            $websiteHost = filter_var($websiteUrl, FILTER_VALIDATE_URL) !== false
                && in_array($websiteScheme, ['http', 'https'], true)
                ? parse_url($websiteUrl, PHP_URL_HOST)
                : '';
            $websiteName = preg_replace('/^www\./i', '', (string) $websiteHost);
            $operatingHours = formatStoreOperatingHours((string) ($s['jam_buka'] ?? ''));
            $priceRange = trim((string) ($s['kisaran_harga'] ?? ''));
            $photoGallery = storePhotoGalleryData($s + ['jam_buka_ringkas' => $operatingHours],$storePhotoMap[(int)$s['id']]??[]);
            $photoJson = json_encode($photoGallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
          ?>
            <article class="store-card compact">
              <div class="store-photo">
                <?php if ($photoGallery['urls']): ?>
                  <img src="<?= htmlspecialchars($photoGallery['urls'][0], ENT_QUOTES, 'UTF-8') ?>" alt="Foto <?= htmlspecialchars($s['nama_toko'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
                <?php else: ?>
                  <span class="store-photo-placeholder" aria-label="Foto belum tersedia">Foto belum tersedia</span>
                <?php endif; ?>
              </div>
              <div class="store-card-content">
                <div class="store-card-heading">
                  <h3><?= htmlspecialchars($s['nama_toko']) ?></h3>
                  <?php if (isset($s['jarak_km']) && $s['jarak_km'] !== null && is_numeric($s['jarak_km']) && !empty($s['jarak_label'])): ?><span class="store-distance"><?= htmlspecialchars($s['jarak_label']) ?></span><?php endif; ?>
                </div>
                <p class="store-category"><?= htmlspecialchars($s['kategori'] ?: $s['tipe_toko']) ?></p>
                <p class="store-address"><?= htmlspecialchars($s['alamat']) ?></p>
                <?php if ($operatingHours !== ''): ?><p class="store-hours">Jam operasional · <?= htmlspecialchars($operatingHours, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                <?php if ($priceRange !== ''): ?><p class="store-price">Kisaran harga · <?= htmlspecialchars($priceRange, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                <?php if ($websiteHost): ?><p><a class="text-link store-website" target="_blank" rel="noopener noreferrer" href="<?= htmlspecialchars($websiteUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($websiteName) ?></a></p><?php endif; ?>
                <div class="store-meta">
                  <?php if ($s['rating'] !== null): ?><span>★ <?= number_format((float) $s['rating'], 1) ?></span><?php else: ?><span>Belum dinilai</span><?php endif; ?>
                  <span><?= (int) ($s['jumlah_ulasan'] ?? 0) > 0 ? (int) $s['jumlah_ulasan'] . ' ulasan' : 'Belum ada ulasan' ?></span>
                </div>
              </div>
              <div class="store-actions">
                <button class="btn btn-photo store-detail-trigger" type="button" data-store-name="<?= htmlspecialchars($s['nama_toko'], ENT_QUOTES, 'UTF-8') ?>" data-photos="<?= htmlspecialchars($photoJson, ENT_QUOTES, 'UTF-8') ?>">Detail</button>
                <a class="btn btn-primary map-route-link" target="_blank" rel="noopener" data-route-url="<?= htmlspecialchars(googleMapsDirectionsEmbedUrl($w, $s)) ?>" href="<?= htmlspecialchars(googleMapsStoreDirectionsUrl($w, $s)) ?>">Rute</a>
              </div>
            </article>
          <?php endforeach; ?>
          <?php if (!$nearest): ?><p class="empty-state">Belum ada toko dalam radius atau area yang dipilih.</p><?php endif; ?>
        </div>
      </section>
    </div>
  </div>
</main>
<?php include 'includes/footer.php'; ?>
