<?php
require_once 'includes/db.php';
$pageTitle = 'Eksplorasi Destinasi';
include 'includes/header.php';
$q = trim((string)($_GET['q'] ?? ''));
$kab = trim((string)($_GET['kabupaten'] ?? ''));
$kat = trim((string)($_GET['kategori'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1)); $perPage = 12; $offset = ($page - 1)*$perPage;
$where=[];$params=[];
if($q){$where[]='(nama_wisata LIKE ? OR alamat_lengkap LIKE ? OR daya_tarik LIKE ?)';$params[]="%$q%";$params[]="%$q%";$params[]="%$q%";}
if($kab){$where[]='kabupaten_kota LIKE ?';$params[]="%$kab%";}
if($kat){$where[]='(kategori LIKE ? OR kelompok_kategori LIKE ?)';$params[]="%$kat%";$params[]="%$kat%";}
$whereSql=$where?' WHERE '.implode(' AND ', $where):'';
$count=db()->prepare("SELECT COUNT(*) FROM wisata".$whereSql);$count->execute($params);$total=(int)$count->fetchColumn();
$stmt=db()->prepare("SELECT * FROM wisata".$whereSql." ORDER BY no_urut ASC LIMIT $perPage OFFSET $offset");$stmt->execute($params);$items=$stmt->fetchAll();
$kabupatens=db()->query("SELECT DISTINCT kabupaten_kota FROM wisata WHERE kabupaten_kota IS NOT NULL AND kabupaten_kota<>'' ORDER BY kabupaten_kota")->fetchAll(PDO::FETCH_COLUMN);
$kategori=db()->query("SELECT DISTINCT kelompok_kategori FROM wisata WHERE kelompok_kategori IS NOT NULL AND kelompok_kategori<>'' ORDER BY kelompok_kategori")->fetchAll(PDO::FETCH_COLUMN);
$pages=ceil($total/$perPage);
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
      <article class="destination-card"><a class="card-image" href="detail-wisata.php?id=<?= (int)$w['id'] ?>"><img src="<?= htmlspecialchars($w['gambar_url']) ?>" alt="<?= htmlspecialchars($w['nama_wisata']) ?>"><span class="category-badge"><?= htmlspecialchars($w['kelompok_kategori']?:$w['kategori']) ?></span></a><div class="card-body"><p class="location"><?= htmlspecialchars($w['kabupaten_kota']) ?></p><h3><a href="detail-wisata.php?id=<?= (int)$w['id'] ?>"><?= htmlspecialchars($w['nama_wisata']) ?></a></h3></div></article>
    <?php endforeach;?>
  </div>
  <?php if($pages>1): ?><nav class="pagination"><?php for($i=1;$i<=min($pages,10);$i++): ?><a class="<?= $i==$page?'active':'' ?>" href="?<?= http_build_query(['q'=>$q,'kabupaten'=>$kab,'kategori'=>$kat,'page'=>$i]) ?>"><?= $i ?></a><?php endfor;?></nav><?php endif;?>
</main>
<?php include 'includes/footer.php'; ?>
