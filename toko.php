<?php
require_once 'includes/db.php';
$pageTitle='Toko & UMKM';
include 'includes/header.php';
$q=trim((string)($_GET['q']??''));$page=max(1,(int)($_GET['page']??1));$per=15;$offset=($page-1)*$per;
$where=$q?' WHERE (nama_toko LIKE ? OR kategori LIKE ? OR alamat LIKE ?)':'';$params=$q?["%$q%","%$q%","%$q%"]:[];
$count=db()->prepare('SELECT COUNT(*) FROM toko'.$where);$count->execute($params);$total=(int)$count->fetchColumn();
$stmt=db()->prepare('SELECT * FROM toko'.$where.' ORDER BY rating DESC, nama_toko ASC LIMIT '.$per.' OFFSET '.$offset);$stmt->execute($params);$items=$stmt->fetchAll();$pages=ceil($total/$per);
?>
<main class="inner-main">
  <section class="page-hero"><span class="eyebrow">Dukung usaha lokal</span><h1>Toko & UMKM Lombok</h1></section>
  <form class="filter-bar"><input name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cari nama toko, kategori, atau alamat"><button class="btn btn-primary">Cari</button></form>
  <p class="result-count"><?= $total ?> toko ditemukan</p>
  <div class="store-grid">
    <?php foreach($items as$s): ?><article class="store-card"><div class="store-icon"><?= mb_substr($s['nama_toko'],0,1,'UTF-8') ?></div><div><h3><?= htmlspecialchars($s['nama_toko']) ?></h3><p class="store-category"><?= htmlspecialchars($s['kategori']?:$s['tipe_toko']) ?></p><p><?= htmlspecialchars($s['alamat']) ?></p><div class="store-meta"><span>★ <?= number_format((float)$s['rating'],1) ?></span><span><?= (int)$s['jumlah_ulasan'] ?> ulasan</span></div></div><a class="btn btn-outline" target="_blank" href="<?= htmlspecialchars($s['link_gmaps']?:'https://www.google.com/maps/search/?api=1&query='.urlencode($s['nama_toko'].' Lombok')) ?>">Petunjuk arah</a></article><?php endforeach;?>
  </div>
  <?php if($pages>1): ?><nav class="pagination"><?php for($i=1;$i<=min($pages,10);$i++): ?><a class="<?= $i==$page?'active':'' ?>" href="?<?= http_build_query(['q'=>$q,'page'=>$i]) ?>"><?= $i ?></a><?php endfor;?></nav><?php endif;?>
</main>
<?php include 'includes/footer.php'; ?>
