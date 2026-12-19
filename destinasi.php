<?php
require_once 'includes/db.php';
require_once 'includes/store-photos.php';
$pageTitle = 'Eksplorasi Destinasi';
include 'includes/header.php';
$q = trim((string)($_GET['q'] ?? ''));
$kab = trim((string)($_GET['kabupaten'] ?? ''));
$kat = trim((string)($_GET['kategori'] ?? ''));
$requestedPage = max(1, (int)($_GET['page'] ?? 1)); $perPage = 12;
$where=["status_publikasi='published'"];$params=[];
if($q){$where[]='(nama_wisata LIKE ? OR alamat_lengkap LIKE ? OR daya_tarik LIKE ?)';$params[]="%$q%";$params[]="%$q%";$params[]="%$q%";}
if($kab){$where[]='kabupaten_kota LIKE ?';$params[]="%$kab%";}
if($kat){$where[]='(kategori = ? OR kelompok_kategori = ?)';$params[]=$kat;$params[]=$kat;}
$whereSql=$where?' WHERE '.implode(' AND ', $where):'';
$count=db()->prepare("SELECT COUNT(*) FROM wisata".$whereSql);$count->execute($params);$total=(int)$count->fetchColumn();
$pages=max(1,(int)ceil($total/$perPage));$page=min($requestedPage,$pages);$offset=($page-1)*$perPage;
$stmt=db()->prepare("SELECT * FROM wisata".$whereSql." ORDER BY no_urut IS NULL ASC,no_urut ASC,id DESC LIMIT ? OFFSET ?");
foreach ($params as $index => $param) $stmt->bindValue($index + 1, $param, PDO::PARAM_STR);
$stmt->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
$stmt->execute();$items=$stmt->fetchAll();
$photoMap = loadPlacePhotos('wisata', array_column($items, 'id'));
$kabupatens=db()->query("SELECT DISTINCT kabupaten_kota FROM wisata WHERE status_publikasi='published' AND kabupaten_kota IS NOT NULL AND kabupaten_kota<>'' ORDER BY kabupaten_kota")->fetchAll(PDO::FETCH_COLUMN);
$kategori=db()->query("SELECT DISTINCT kelompok_kategori FROM wisata WHERE status_publikasi='published' AND kelompok_kategori IS NOT NULL AND kelompok_kategori<>'' ORDER BY kelompok_kategori")->fetchAll(PDO::FETCH_COLUMN);
?>
<main class="inner-main">
  <section class="page-hero"><span class="eyebrow">Direktori lengkap</span><h1>Temukan Destinasi</h1></section>
  <form class="filter-bar" method="get">
    <input name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari nama atau aktivitas...">
    <select name="kabupaten"><option value="">Semua kabupaten</option><?php foreach($kabupatens as$v): ?><option <?= $kab===trim($v)?'selected':'' ?>><?= htmlspecialchars($v) ?></option><?php endforeach;?></select>
    <select name="kategori"><option value="">Semua kategori</option><?php foreach($kategori as$v): ?><option <?= $kat===trim($v)?'selected':'' ?>><?= htmlspecialchars($v) ?></option><?php endforeach;?></select>
    <button class="btn btn-primary" type="submit">Terapkan</button>
  </form>
  <p class="result-count"><?= $total ?> destinasi ditemukan</p>
  <div class="card-grid">
    <?php foreach($items as$w): ?>
      <?php $photoUrl = $photoMap[(int) $w['id']][0] ?? 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=900&q=80'; ?>
      <article class="destination-card"><a class="card-image" href="wisata?id=<?= (int)$w['id'] ?>"><img src="<?= htmlspecialchars($photoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($w['nama_wisata']) ?>"><span class="category-badge"><?= htmlspecialchars($w['kelompok_kategori']?:$w['kategori']) ?></span></a><div class="card-body"><p class="location"><?= htmlspecialchars($w['kabupaten_kota']) ?></p><h3><a href="wisata?id=<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['nama_wisata']) ?></a></h3><div class="destination-rating destination-rating-card"><span class="rating-score"><?= $w['rating'] !== null ? '★ ' . number_format((float) $w['rating'], 1) : 'Belum dinilai' ?></span><span><?= (int) ($w['jumlah_ulasan'] ?? 0) > 0 ? (int) $w['jumlah_ulasan'] . ' ulasan' : 'Belum ada ulasan' ?></span></div></div></article>
    <?php endforeach;?>
  </div>
  <?php if($pages>1):
    $start=max(1,min($page-2,$pages-4));$end=min($pages,$start+4);
  ?>
    <nav class="pagination" aria-label="Navigasi halaman destinasi">
      <?php if($page>1): ?><a href="?<?= http_build_query(['q'=>$q,'kabupaten'=>$kab,'kategori'=>$kat,'page'=>$page-1]) ?>" aria-label="Halaman sebelumnya">&laquo;</a><?php endif;?>
      <?php if($start>1): ?><a href="?<?= http_build_query(['q'=>$q,'kabupaten'=>$kab,'kategori'=>$kat,'page'=>1]) ?>">1</a><?php if($start>2): ?><span class="pagination-ellipsis">...</span><?php endif;?><?php endif;?>
      <?php for($i=$start;$i<=$end;$i++): ?><a class="<?= $i==$page?'active':'' ?>" href="?<?= http_build_query(['q'=>$q,'kabupaten'=>$kab,'kategori'=>$kat,'page'=>$i]) ?>" <?= $i==$page?'aria-current="page"':'' ?>><?= $i ?></a><?php endfor;?>
      <?php if($end<$pages): ?><?php if($end<$pages-1): ?><span class="pagination-ellipsis">...</span><?php endif;?><a href="?<?= http_build_query(['q'=>$q,'kabupaten'=>$kab,'kategori'=>$kat,'page'=>$pages]) ?>"><?= $pages ?></a><?php endif;?>
      <?php if($page<$pages): ?><a href="?<?= http_build_query(['q'=>$q,'kabupaten'=>$kab,'kategori'=>$kat,'page'=>$page+1]) ?>" aria-label="Halaman berikutnya">&raquo;</a><?php endif;?>
    </nav>
  <?php endif;?>
</main>
<?php include 'includes/footer.php'; ?>
