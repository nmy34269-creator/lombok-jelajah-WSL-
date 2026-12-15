<?php
$pageTitle = $pageTitle ?? 'Lombok Jelajah';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle) ?> - Lombok Jelajah</title>
  <meta name="description" content="Jelajahi destinasi wisata Lombok dan temukan toko serta UMKM terdekat.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <header class="site-header">
    <a class="brand" href="index.php" aria-label="Beranda Lombok Jelajah">
      <span class="brand-mark">LJ</span><span>Lombok <strong>Jelajah</strong></span>
    </a>
    <button class="nav-toggle" type="button" aria-label="Buka menu" aria-expanded="false"><span></span><span></span><span></span></button>
    <nav class="main-nav" aria-label="Navigasi utama">
      <a href="index.php">Beranda</a>
      <a href="destinasi.php">Destinasi</a>
      <a href="toko.php">Toko & UMKM</a>
      <a href="tambah-data.php">Tambah Data</a>
    </nav>
  </header>
