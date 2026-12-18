<?php
require_once 'includes/db.php';
require_once 'includes/operating-hours.php';
require_once 'includes/store-photos.php';
$pageTitle='Toko & UMKM';
include 'includes/header.php';
$q=trim((string)($_GET['q']??''));$requestedPage=max(1,(int)($_GET['page']??1));$per=15;
$where=$q?' WHERE status_publikasi=\'published\' AND (nama_toko LIKE ? OR kategori LIKE ? OR alamat LIKE ?)':" WHERE status_publikasi='published'";$params=$q?["%$q%","%$q%","%$q%"]:[];
$count=db()->prepare('SELECT COUNT(*) FROM toko'.$where);$count->execute($params);$total=(int)$count->fetchColumn();
$pages=max(1,(int)ceil($total/$per));$page=min($requestedPage,$pages);$offset=($page-1)*$per;
$stmt=db()->prepare('SELECT * FROM toko'.$where.' ORDER BY rating DESC, nama_toko ASC LIMIT ? OFFSET ?');
foreach ($params as $index => $param) $stmt->bindValue($index + 1, $param, PDO::PARAM_STR);
$stmt->bindValue(count($params) + 1, $per, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();$items=$stmt->fetchAll();
$photoMap=loadPlacePhotos('toko',array_column($items,'id'));
?>
<main class="inner-main">
  <section class="page-hero"><span class="eyebrow">Dukung usaha lokal</span><h1>Toko & UMKM Lokal</h1></section>
  <form class="filter-bar"><input name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari nama toko, kategori, atau alamat"><button class="btn btn-primary">Cari</button></form>
  <p class="result-count"><?= $total ?> toko ditemukan</p>
  <div class="store-grid">
    <?php foreach ($items as $s):
      $websiteUrl = trim((string) ($s['website'] ?? ''));
      $websiteScheme = strtolower((string) parse_url($websiteUrl, PHP_URL_SCHEME));
      $websiteHost = filter_var($websiteUrl, FILTER_VALIDATE_URL) !== false
          && in_array($websiteScheme, ['http', 'https'], true)
          ? parse_url($websiteUrl, PHP_URL_HOST)
          : '';
      $websiteName = preg_replace('/^www\./i', '', (string) $websiteHost);
      $operatingHours = formatStoreOperatingHours((string) ($s['jam_buka'] ?? ''));
      $priceRange = trim((string) ($s['kisaran_harga'] ?? ''));
      $photoGallery = storePhotoGalleryData($s + ['jam_buka_ringkas' => $operatingHours],$photoMap[(int)$s['id']]??[]);
      $photoJson = json_encode($photoGallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    ?>
      <article class="store-card">
        <div class="store-photo">
          <?php if ($photoGallery['urls']): ?>
            <img src="<?= htmlspecialchars($photoGallery['urls'][0], ENT_QUOTES, 'UTF-8') ?>" alt="Foto <?= htmlspecialchars($s['nama_toko'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
          <?php else: ?>
            <span class="store-photo-placeholder" aria-label="Foto belum tersedia">Foto belum tersedia</span>
          <?php endif; ?>
        </div>
        <div class="store-card-content">
          <h3><?= htmlspecialchars($s['nama_toko']) ?></h3>
          <p class="store-category"><?= htmlspecialchars($s['kategori'] ?: $s['tipe_toko']) ?></p>
          <p class="store-address"><?= htmlspecialchars($s['alamat']) ?></p>
          <?php if ($operatingHours !== ''): ?><p class="store-hours">Jam operasional · <?= htmlspecialchars($operatingHours, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
          <?php if ($priceRange !== ''): ?><p class="store-price">Kisaran harga · <?= htmlspecialchars($priceRange, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
          <?php if ($websiteHost): ?>
            <p><a class="text-link store-website" target="_blank" rel="noopener noreferrer" href="<?= htmlspecialchars($websiteUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($websiteName) ?></a></p>
          <?php endif; ?>
          <div class="store-meta">
            <?php if ($s['rating'] !== null): ?><span>★ <?= number_format((float) $s['rating'], 1) ?></span><?php else: ?><span>Belum dinilai</span><?php endif; ?>
            <span><?= (int) $s['jumlah_ulasan'] > 0 ? (int) $s['jumlah_ulasan'] . ' ulasan' : 'Belum ada ulasan' ?></span>
          </div>
        </div>
        <div class="store-actions">
          <button class="btn btn-photo store-detail-trigger" type="button" data-store-name="<?= htmlspecialchars($s['nama_toko'], ENT_QUOTES, 'UTF-8') ?>" data-photos="<?= htmlspecialchars($photoJson, ENT_QUOTES, 'UTF-8') ?>">Detail</button>
          <a class="btn btn-outline" target="_blank" rel="noopener" href="<?= htmlspecialchars($s['link_gmaps'] ?: 'https://www.google.com/maps/search/?api=1&query=' . urlencode($s['nama_toko'] . ' Lombok')) ?>">Petunjuk arah</a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <?php if($pages>1):
    $start=max(1,min($page-2,$pages-4));$end=min($pages,$start+4);
  ?>
    <nav class="pagination" aria-label="Navigasi halaman toko">
      <?php if($page>1): ?><a href="?<?= http_build_query(['q'=>$q,'page'=>$page-1]) ?>" aria-label="Halaman sebelumnya">&laquo;</a><?php endif;?>
      <?php if($start>1): ?><a href="?<?= http_build_query(['q'=>$q,'page'=>1]) ?>">1</a><?php if($start>2): ?><span class="pagination-ellipsis">...</span><?php endif;?><?php endif;?>
      <?php for($i=$start;$i<=$end;$i++): ?><a class="<?= $i==$page?'active':'' ?>" href="?<?= http_build_query(['q'=>$q,'page'=>$i]) ?>" <?= $i==$page?'aria-current="page"':'' ?>><?= $i ?></a><?php endfor;?>
      <?php if($end<$pages): ?><?php if($end<$pages-1): ?><span class="pagination-ellipsis">...</span><?php endif;?><a href="?<?= http_build_query(['q'=>$q,'page'=>$pages]) ?>"><?= $pages ?></a><?php endif;?>
      <?php if($page<$pages): ?><a href="?<?= http_build_query(['q'=>$q,'page'=>$page+1]) ?>" aria-label="Halaman berikutnya">&raquo;</a><?php endif;?>
    </nav>
  <?php endif;?>
</main>
<?php include 'includes/footer.php'; ?>
