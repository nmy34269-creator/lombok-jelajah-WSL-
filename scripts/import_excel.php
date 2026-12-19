<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Importer hanya dapat dijalankan dari terminal.');
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/store-photos.php';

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

function photoUrlsFromRow(array $row, array $map): array
{
    $urls = [];
    foreach ($map as $name => $column) {
        if (
            preg_match('/(?:^|_)(?:photos?|images?)(?:_|$)/', $name)
            && !preg_match('/(?:photos?|images?)_count$/', $name)
        ) {
            $urls = array_merge($urls, extractPhotoUrls($row[$column] ?? ''));
        }
    }
    return array_values(array_unique($urls));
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
    $pdo->exec("DELETE pp FROM place_photos pp
                INNER JOIN wisata w ON w.id = pp.place_id AND pp.place_type = 'wisata'
                WHERE w.sumber_data <> 'pengguna'");
    $pdo->exec("DELETE FROM wisata WHERE sumber_data <> 'pengguna'");
    $wisataRows = (new SimpleXlsxReader($root . '/tempat_wisata_lombok.xlsx'))->rows();
    $wisataMap = columnLetterMap($wisataRows[0] ?? []);
    $wisataInsert = $pdo->prepare("INSERT INTO wisata
      (sumber_data,status_publikasi,status_tinjauan,no_urut,nama_wisata,kategori,kelompok_kategori,desa_kelurahan,kecamatan,kabupaten_kota,
       alamat_lengkap,jam_operasional,daya_tarik,lintang,bujur,link_gmaps,url_gmaps,harga_tiket)
      VALUES ('excel','pending','pending',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $photoInsert = $pdo->prepare(
        'INSERT INTO place_photos (place_type, place_id, photo_url) VALUES (?, ?, ?)'
    );
    foreach (array_slice($wisataRows, 1) as $row) {
        $nama = trim((string) byName($row, $wisataMap, ['Nama Destinasi Wisata'], ''));
        if ($nama === '') continue;
        $url = (string) byName($row, $wisataMap, ['URL Google Maps (Teks)'], '');
        $lat = decimalOrNull(byName($row, $wisataMap, ['Lintang']));
        $lon = decimalOrNull(byName($row, $wisataMap, ['Bujur']));
        if ($lat === null || $lon === null) {
            [$mapLat, $mapLon] = coordsFromGoogleUrl($url);
            $lat ??= $mapLat;
            $lon ??= $mapLon;
        }
        $kategori = (string) byName($row, $wisataMap, ['Kategori'], '');
        $kelompok = (string) byName($row, $wisataMap, ['Kelompok Kategori'], '');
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
        ]);
        $wisataId = (int) $pdo->lastInsertId();
        foreach (photoUrlsFromRow($row, $wisataMap) as $photoUrl) {
            $photoInsert->execute(['wisata', $wisataId, $photoUrl]);
        }
        $result['wisata']++;
    }

    $pdo->exec("DELETE pp FROM place_photos pp
                INNER JOIN toko t ON t.id = pp.place_id AND pp.place_type = 'toko'
                WHERE t.sumber_data <> 'pengguna'");
    $pdo->exec("DELETE FROM toko WHERE sumber_data <> 'pengguna'");
    $tokoRows = (new SimpleXlsxReader($root . '/data_toko_dilombok.xlsx'))->rows();
    $tokoMap = columnLetterMap($tokoRows[0] ?? []);
    $tokoInsert = $pdo->prepare("INSERT INTO toko
      (sumber_data,status_publikasi,status_tinjauan,query_pencarian,nama_toko,subtypes,kategori,tipe_toko,telepon,website,alamat,jalan,
       kota_kabupaten,kecamatan_area,provinsi,kode_pos,negara,lintang,bujur,rating,jumlah_ulasan,
       status_bisnis,jam_buka,deskripsi,link_gmaps,place_id)
      VALUES ('excel','pending','pending',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach (array_slice($tokoRows, 1) as $row) {
        $nama = trim((string) byName($row, $tokoMap, ['name'], ''));
        $lat = decimalOrNull(byName($row, $tokoMap, ['latitude']));
        $lon = decimalOrNull(byName($row, $tokoMap, ['longitude']));
        if ($nama === '') continue;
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
            byName($row, $tokoMap, ['location_link']),
            byName($row, $tokoMap, ['place_id']),
        ]);
        $storeId = (int) $pdo->lastInsertId();
        foreach (photoUrlsFromRow($row, $tokoMap) as $photoUrl) {
            $photoInsert->execute(['toko', $storeId, $photoUrl]);
        }
        $result['toko']++;
    }

    $pdo->exec("UPDATE wisata
                SET status_publikasi = CASE WHEN EXISTS (
                      SELECT 1 FROM place_photos p WHERE p.place_type='wisata' AND p.place_id=wisata.id
                    ) THEN 'published' ELSE 'pending' END,
                    status_tinjauan = CASE WHEN
                    COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(kelompok_kategori), ''), '') <> ''
                    AND COALESCE(TRIM(kabupaten_kota), '') <> ''
                    AND COALESCE(TRIM(alamat_lengkap), '') <> ''
                    AND EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type='wisata' AND p.place_id=wisata.id)
                    AND lintang IS NOT NULL AND bujur IS NOT NULL
                    AND lintang BETWEEN -90 AND 90 AND bujur BETWEEN -180 AND 180
                    THEN 'reviewed' ELSE 'pending' END
                WHERE sumber_data = 'excel'");
    $pdo->exec("UPDATE toko
                SET status_publikasi = CASE WHEN EXISTS (
                      SELECT 1 FROM place_photos p WHERE p.place_type='toko' AND p.place_id=toko.id
                    ) THEN 'published' ELSE 'pending' END,
                    status_tinjauan = CASE WHEN
                    COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(tipe_toko), ''), '') <> ''
                    AND COALESCE(TRIM(kota_kabupaten), '') <> ''
                    AND COALESCE(TRIM(alamat), '') <> ''
                    AND EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type='toko' AND p.place_id=toko.id)
                    AND lintang IS NOT NULL AND bujur IS NOT NULL
                    AND lintang BETWEEN -90 AND 90 AND bujur BETWEEN -180 AND 180
                    THEN 'reviewed' ELSE 'pending' END
                WHERE sumber_data = 'excel'");
} catch (Throwable $e) {
    $result['errors'][] = $e->getMessage();
}

echo "Wisata: {$result['wisata']} baris\n";
echo "Toko: {$result['toko']} baris\n";
foreach ($result['errors'] as $error) fwrite(STDERR, "Error: $error\n");
exit($result['errors'] ? 1 : 0);
