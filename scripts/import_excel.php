<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

class SimpleXlsxReader
{
    private ZipArchive $zip;

    public function __construct(string $file)
    {
        $this->zip = new ZipArchive();
        if ($this->zip->open($file) !== true) throw new RuntimeException("Tidak dapat membuka $file");
    }

    public function rows(string $sheet = 'xl/worksheets/sheet1.xml'): array
    {
        $strings = [];
        if (($index = $this->zip->locateName('xl/sharedStrings.xml')) !== false) {
            $xml = simplexml_load_string($this->zip->getFromIndex($index));
            if ($xml) foreach ($xml->si as $si) {
                $text = '';
                foreach ($si->t as $t) $text .= (string) $t;
                if (!isset($si->t)) foreach ($si->r as $r) $text .= (string) $r->t;
                $strings[] = $text;
            }
        }
        $xml = simplexml_load_string($this->zip->getFromName($sheet));
        if (!$xml) throw new RuntimeException('Sheet Excel tidak dapat dibaca');
        $result = [];
        foreach ($xml->sheetData->row as $row) {
            $values = [];
            foreach ($row->c as $cell) {
                $reference = (string) $cell['r'];
                preg_match('/([A-Z]+)/', $reference, $match);
                $col = $match[1] ?? '';
                $value = (string) $cell->v;
                $type = (string) $cell['t'];
                if ($type === 's') $value = $strings[(int) $value] ?? '';
                elseif ($type === 'inlineStr') $value = (string) $cell->is->t;
                $values[$col] = trim($value);
            }
            $result[] = $values;
        }
        $this->zip->close();
        return $result;
    }
}

function columnLetterMap(array $headerRow): array
{
    $map = [];
    foreach ($headerRow as $column => $name) {
        $map[strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $name)))] = $column;
    }
    return $map;
}

function byName(array $row, array $map, array $names, $default = null)
{
    foreach ($names as $name) {
        $key = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $name)));
        if (isset($map[$key]) && array_key_exists($map[$key], $row)) return $row[$map[$key]] ?: $default;
    }
    return $default;
}

function decimalOrNull($value): ?float
{
    $value = str_replace(',', '.', trim((string) $value));
    return is_numeric($value) ? (float) $value : null;
}

function intOrNull($value): ?int
{
    $value = preg_replace('/[^0-9.-]/', '', (string) $value);
    return is_numeric($value) ? (int) $value : null;
}

function coordsFromGoogleUrl(string $url): array
{
    if (preg_match('/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/', $url, $m)) return [(float)$m[1], (float)$m[2]];
    if (preg_match('/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/', $url, $m)) return [(float)$m[1], (float)$m[2]];
    return [null, null];
}

$pdo = db();
$root = dirname(__DIR__);
$result = ['wisata' => 0, 'toko' => 0, 'errors' => []];

try {
    $pdo->exec("DELETE FROM wisata WHERE sumber_data <> 'pengguna'");
    $wisataRows = (new SimpleXlsxReader($root . '/tempat_wisata_lombok.xlsx'))->rows();
    $wisataMap = columnLetterMap($wisataRows[0] ?? []);
    $wisataInsert = $pdo->prepare("INSERT INTO wisata
      (sumber_data,no_urut,nama_wisata,kategori,kelompok_kategori,desa_kelurahan,kecamatan,kabupaten_kota,
       alamat_lengkap,jam_operasional,daya_tarik,lintang,bujur,link_gmaps,url_gmaps,harga_tiket,gambar_url)
      VALUES ('excel',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach (array_slice($wisataRows, 1) as $row) {
        $nama = byName($row, $wisataMap, ['Nama Destinasi Wisata']);
        if (!$nama) continue;
        $url = (string) byName($row, $wisataMap, ['URL Google Maps (Teks)'], '');
        $lat = decimalOrNull(byName($row, $wisataMap, ['Lintang']));
        $lon = decimalOrNull(byName($row, $wisataMap, ['Bujur']));
        if (!$lat && !$lon) [$lat, $lon] = coordsFromGoogleUrl($url);
        $kategori = (string) byName($row, $wisataMap, ['Kategori'], '');
        $kelompok = (string) byName($row, $wisataMap, ['Kelompok Kategori'], '');
        $gambar = 'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=900&q=80';
        $wisataInsert->execute([
            intOrNull(byName($row, $wisataMap, ['No'])),
            $nama, $kelompok ?: $kategori, $kelompok,
            byName($row, $wisataMap, ['Desa / Kelurahan']),
            byName($row, $wisataMap, ['Kecamatan']),
            byName($row, $wisataMap, ['Kabupaten / Kota']),
            byName($row, $wisataMap, ['Alamat Lengkap']),
            byName($row, $wisataMap, ['Jam Operasional']),
            byName($row, $wisataMap, ['Daya Tarik & Aktivitas Utama']),
            $lat, $lon,
            byName($row, $wisataMap, ['Link Google Maps']),
            $url,
            byName($row, $wisataMap, ['Harga Tiket Masuk (jika diketahui)']),
            $gambar
        ]);
        $result['wisata']++;
    }

    $pdo->exec("DELETE FROM toko WHERE sumber_data <> 'pengguna'");
    $tokoRows = (new SimpleXlsxReader($root . '/data_toko_dilombok.xlsx'))->rows();
    $tokoMap = columnLetterMap($tokoRows[0] ?? []);
    $tokoInsert = $pdo->prepare("INSERT INTO toko
      (sumber_data,query_pencarian,nama_toko,subtypes,kategori,tipe_toko,telepon,website,alamat,jalan,
       kota_kabupaten,kecamatan_area,provinsi,kode_pos,negara,lintang,bujur,rating,jumlah_ulasan,
       status_bisnis,jam_buka,deskripsi,foto_url,link_gmaps,place_id,raw_json)
      VALUES ('excel',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach (array_slice($tokoRows, 1) as $row) {
        $headerNames = $tokoRows[0];
        $raw = [];
        foreach ($row as $column => $value) {
            $title = $headerNames[$column] ?? $column;
            $raw[$title] = $value;
        }
        $nama = byName($row, $tokoMap, ['name']);
        $lat = decimalOrNull(byName($row, $tokoMap, ['latitude']));
        $lon = decimalOrNull(byName($row, $tokoMap, ['longitude']));
        if (!$nama || !$lat || !$lon) continue;
        $foto = byName($row, $tokoMap, ['photo'], '');
        $tokoInsert->execute([
            byName($row, $tokoMap, ['query']),
            $nama,
            byName($row, $tokoMap, ['subtypes']),
            byName($row, $tokoMap, ['category']),
            byName($row, $tokoMap, ['type']),
            byName($row, $tokoMap, ['phone']),
            byName($row, $tokoMap, ['website']),
            byName($row, $tokoMap, ['address']),
            byName($row, $tokoMap, ['street']),
            byName($row, $tokoMap, ['city']),
            byName($row, $tokoMap, ['county']),
            byName($row, $tokoMap, ['state']),
            byName($row, $tokoMap, ['postal_code']),
            byName($row, $tokoMap, ['country']),
            $lat, $lon,
            decimalOrNull(byName($row, $tokoMap, ['rating'])),
            intOrNull(byName($row, $tokoMap, ['reviews'])),
            byName($row, $tokoMap, ['business_status']),
            byName($row, $tokoMap, ['working_hours_csv_compatible']),
            byName($row, $tokoMap, ['description']),
            $foto,
            byName($row, $tokoMap, ['location_link']),
            byName($row, $tokoMap, ['place_id']),
            json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ]);
        $result['toko']++;
    }
} catch (Throwable $e) {
    $result['errors'][] = $e->getMessage();
}

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<meta name="viewport" content="width=device-width"><style>body{font-family:system-ui;padding:40px} .ok{color:#1b4332}</style>';
    echo '<h1>Impor Data Lombok Jelajah</h1>';
    echo '<p class="ok"><strong>' . $result['wisata'] . '</strong> destinasi wisata berhasil diimpor.</p>';
    echo '<p class="ok"><strong>' . $result['toko'] . '</strong> toko berhasil diimpor.</p>';
    foreach ($result['errors'] as $error) echo '<p style="color:#b91c1c">' . htmlspecialchars($error) . '</p>';
    if (!$result['errors']) echo '<p><a href="../">Buka aplikasi</a></p>';
} else {
    echo "Wisata: {$result['wisata']} baris\n";
    echo "Toko: {$result['toko']} baris\n";
    foreach ($result['errors'] as $error) fwrite(STDERR, "Error: $error\n");
    exit($result['errors'] ? 1 : 0);
}
