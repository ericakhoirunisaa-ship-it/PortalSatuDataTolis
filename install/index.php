<?php
/**
 * install/index.php — Web-based database installer for Satu Data Toli-Toli
 *
 * DELETE THIS FILE AND THE install/ DIRECTORY after setup is complete!
 */

declare(strict_types=1);

$step    = 1;
$errors  = [];
$success = false;
$message = '';

// ── PROCESS FORM ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dbHost     = trim($_POST['db_host']     ?? 'localhost');
    $dbName     = trim($_POST['db_name']     ?? '');
    $dbUser     = trim($_POST['db_user']     ?? '');
    $dbPass     = $_POST['db_pass']          ?? '';
    $appUrl     = rtrim(trim($_POST['app_url'] ?? 'http://localhost'), '/');
    $adminUser  = trim($_POST['admin_user']  ?? 'admin');
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPass  = $_POST['admin_pass']       ?? '';
    $adminName  = trim($_POST['admin_name']  ?? 'Administrator');

    // Validate
    if (!$dbName)     $errors[] = 'Database name is required.';
    if (!$dbUser)     $errors[] = 'Database user is required.';
    if (!$adminEmail || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL))
                      $errors[] = 'Valid admin email is required.';
    if (strlen($adminPass) < 8)
                      $errors[] = 'Admin password must be at least 8 characters.';

    if (empty($errors)) {
        try {
            // Connect without selecting DB first
            $pdo = new PDO(
                "mysql:host={$dbHost};charset=utf8mb4",
                $dbUser,
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            // Create database if not exists
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$dbName}`");

            // Run schema
            $sql = file_get_contents(__DIR__ . '/install.sql');
            // Split by statement (naive but works for clean SQL)
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
                if ($stmt !== '') $pdo->exec($stmt);
            }

            // Seed organizations
            seedOrganizations($pdo);
            seedCategories($pdo);
            seedDatasets($pdo);

            // Create admin user
            $hash = password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 12]);
            $pdo->prepare(
                "INSERT INTO users (username, email, password_hash, full_name, role)
                 VALUES (:u, :e, :h, :n, 'super_admin')
                 ON DUPLICATE KEY UPDATE password_hash = :h, full_name = :n, role = 'super_admin'"
            )->execute([':u' => $adminUser, ':e' => $adminEmail, ':h' => $hash, ':n' => $adminName]);

            // Write config file
            $configContent = generateConfig($dbHost, $dbName, $dbUser, $dbPass, $appUrl);
            $configPath    = dirname(__DIR__) . '/api/config/config.php';
            if (!file_put_contents($configPath, $configContent)) {
                $errors[] = "Warning: Could not write config.php automatically. Please create it manually (see below).";
                $message  = $configContent;
            }

            $success = true;
            $step    = 3;

        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . htmlspecialchars($e->getMessage());
        }
    }

    if (!empty($errors)) $step = 2;
} else {
    // Show initial form with defaults
    $dbHost     = 'localhost';
    $dbName     = 'satu_data_tolitoli';
    $dbUser     = 'root';
    $dbPass     = '';
    $appUrl     = 'http://localhost';
    $adminUser  = 'admin';
    $adminEmail = '';
    $adminPass  = '';
    $adminName  = 'Administrator';
    $step       = 2;
}

// ── HELPERS ──────────────────────────────────────────────────────────────────

function generateConfig(string $h, string $n, string $u, string $p, string $url): string
{
    $p   = addslashes($p);
    $url = addslashes($url);
    return <<<PHP
<?php
define('DB_HOST', '{$h}');
define('DB_NAME', '{$n}');
define('DB_USER', '{$u}');
define('DB_PASS', '{$p}');
define('APP_URL',  '{$url}');

define('UPLOAD_DIR', dirname(__DIR__, 2) . '/uploads/datasets/');
define('UPLOAD_URL', APP_URL . '/uploads/datasets/');
define('MAX_UPLOAD_SIZE', 50 * 1024 * 1024);
define('ALLOWED_FORMATS', ['csv', 'xls', 'xlsx', 'pdf', 'json', 'ods']);

define('SESSION_NAME', 'satu_data_session');
define('SECRET_KEY',   bin2hex(random_bytes(32)));

define('LOGIN_MAX_ATTEMPTS',  5);
define('LOGIN_WINDOW_SECONDS', 900);
define('CORS_ORIGIN', '*');
PHP;
}

function seedOrganizations(PDO $pdo): void
{
    $orgs = [
        ['BPS Kabupaten Toli-Toli',         'bps',         'Badan Pusat Statistik Kabupaten Toli-Toli',                                          'fas fa-chart-bar',       18],
        ['Dinas Kesehatan',                  'dinkes',      'Dinas Kesehatan Kabupaten Toli-Toli',                                                 'fas fa-heartbeat',       24],
        ['Dinas Pendidikan & Kebudayaan',    'disdikbud',   'Dinas Pendidikan dan Kebudayaan Kabupaten Toli-Toli',                                 'fas fa-graduation-cap',  19],
        ['Dinas PU & Penataan Ruang',        'dpupr',       'Dinas Pekerjaan Umum dan Penataan Ruang Kabupaten Toli-Toli',                         'fas fa-road',            15],
        ['Bappeda',                          'bappeda',     'Badan Perencanaan Pembangunan Daerah Kabupaten Toli-Toli',                            'fas fa-map',             21],
        ['Dinas Dukcapil',                   'disdukcapil', 'Dinas Kependudukan dan Catatan Sipil Kabupaten Toli-Toli',                            'fas fa-id-card',         12],
        ['Dinas Pertanian',                  'distani',     'Dinas Pertanian Kabupaten Toli-Toli',                                                 'fas fa-seedling',        16],
        ['Dinas Perikanan',                  'diskan',      'Dinas Perikanan Kabupaten Toli-Toli',                                                 'fas fa-fish',            14],
        ['Dinas Perhubungan',                'dishub',      'Dinas Perhubungan Kabupaten Toli-Toli',                                               'fas fa-truck',            9],
        ['BPKAD Kabupaten Toli-Toli',        'bpkad',       'Badan Pengelolaan Keuangan dan Aset Daerah Kabupaten Toli-Toli',                     'fas fa-coins',           17],
        ['Dinas Sosial',                     'dinsos',      'Dinas Sosial Kabupaten Toli-Toli',                                                    'fas fa-hands-helping',   11],
        ['Dinas Kominfo',                    'diskominfo',  'Dinas Komunikasi dan Informatika Kabupaten Toli-Toli',                                'fas fa-network-wired',    8],
        ['RSUD Kabupaten Toli-Toli',         'rsud',        'Rumah Sakit Umum Daerah Kabupaten Toli-Toli',                                        'fas fa-hospital',        13],
        ['Badan Kepegawaian Daerah',         'bkd',         'Badan Kepegawaian Daerah Kabupaten Toli-Toli',                                       'fas fa-users',            7],
        ['Dinas Penanaman Modal',            'dpmptsp',     'Dinas Penanaman Modal dan Pelayanan Terpadu Satu Pintu Kabupaten Toli-Toli',         'fas fa-briefcase',       10],
        ['Sekretariat Daerah (Setda)',        'setda',       'Sekretariat Daerah Kabupaten Toli-Toli',                                             'fas fa-landmark',        14],
        ['DPRD Kabupaten Toli-Toli',         'dprd',        'Dewan Perwakilan Rakyat Daerah Kabupaten Toli-Toli',                                 'fas fa-balance-scale',    5],
        ['Dinas Pariwisata',                 'disparbud',   'Dinas Pariwisata Kabupaten Toli-Toli',                                               'fas fa-umbrella-beach',   9],
        ['Dinas Perdagangan',                'disdag',      'Dinas Perdagangan Kabupaten Toli-Toli',                                              'fas fa-store',           11],
        ['Dinas Lingkungan Hidup',           'dlh',         'Dinas Lingkungan Hidup Kabupaten Toli-Toli',                                         'fas fa-leaf',            10],
        ['Dinas Perindustrian',              'disperin',    'Dinas Perindustrian Kabupaten Toli-Toli',                                            'fas fa-industry',         8],
        ['Dinas Tenaga Kerja',               'disnaker',    'Dinas Tenaga Kerja Kabupaten Toli-Toli',                                             'fas fa-hard-hat',         7],
    ];

    $stmt = $pdo->prepare(
        "INSERT IGNORE INTO organizations (name, slug, description, icon, dataset_count)
         VALUES (:name, :slug, :desc, :icon, :cnt)"
    );
    foreach ($orgs as [$name, $slug, $desc, $icon, $cnt]) {
        $stmt->execute([':name' => $name, ':slug' => $slug, ':desc' => $desc, ':icon' => $icon, ':cnt' => $cnt]);
    }
}

function seedCategories(PDO $pdo): void
{
    $cats = [
        ['Ekonomi & Keuangan',          'ekonomi-keuangan',          'fas fa-chart-line',      '#1565C0', 42],
        ['Kependudukan & Catatan Sipil', 'kependudukan',              'fas fa-users',            '#2E7D32', 35],
        ['Pendidikan',                   'pendidikan',                'fas fa-graduation-cap',   '#6A1B9A', 28],
        ['Kesehatan',                    'kesehatan',                 'fas fa-heartbeat',        '#C62828', 31],
        ['Infrastruktur & Transportasi', 'infrastruktur-transportasi','fas fa-road',             '#37474F', 24],
        ['Pertanian & Perikanan',        'pertanian-perikanan',       'fas fa-seedling',         '#558B2F', 29],
        ['Pemerintahan',                 'pemerintahan',              'fas fa-landmark',         '#1565C0', 19],
        ['Hukum & Keamanan',             'hukum-keamanan',            'fas fa-balance-scale',    '#4527A0', 12],
        ['Lingkungan Hidup',             'lingkungan-hidup',          'fas fa-leaf',             '#2E7D32', 15],
        ['Pariwisata',                   'pariwisata',                'fas fa-umbrella-beach',   '#E65100', 10],
        ['Sosial & Ketenagakerjaan',     'sosial-ketenagakerjaan',    'fas fa-hands-helping',    '#00838F', 18],
        ['Energi',                       'energi',                    'fas fa-bolt',             '#F9A825',  8],
        ['Statistik Daerah',             'statistik-daerah',          'fas fa-chart-bar',        '#1565C0', 22],
        ['Teknologi Informasi',          'teknologi-informasi',       'fas fa-network-wired',    '#00695C',  7],
        ['Pembangunan Daerah',           'pembangunan-daerah',        'fas fa-hard-hat',         '#BF360C', 16],
    ];

    $stmt = $pdo->prepare(
        "INSERT IGNORE INTO categories (name, slug, icon, color, dataset_count)
         VALUES (:name, :slug, :icon, :color, :cnt)"
    );
    foreach ($cats as [$name, $slug, $icon, $color, $cnt]) {
        $stmt->execute([':name' => $name, ':slug' => $slug, ':icon' => $icon, ':color' => $color, ':cnt' => $cnt]);
    }
}

function seedDatasets(PDO $pdo): void
{
    // org_slug => id
    $orgMap = [];
    foreach ($pdo->query('SELECT id, slug FROM organizations')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $orgMap[$r['slug']] = (int)$r['id'];
    }
    // cat_slug => id
    $catMap = [];
    foreach ($pdo->query('SELECT id, slug FROM categories')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $catMap[$r['slug']] = (int)$r['id'];
    }

    $datasets = [
        [
            'title'       => 'Jumlah Penduduk Kabupaten Toli-Toli Menurut Kecamatan 2023',
            'slug'        => 'jumlah-penduduk-tolitoli-kecamatan-2023',
            'description' => 'Data jumlah penduduk Kabupaten Toli-Toli yang dirinci berdasarkan kecamatan, meliputi jumlah penduduk laki-laki, perempuan, dan total per kecamatan tahun 2023.',
            'org'         => 'bps',
            'cat'         => 'kependudukan',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 1523,
            'views'       => 4210,
            'date'        => '2024-03-15',
            'tags'        => 'penduduk,kecamatan,demografi,2023',
            'featured'    => 1,
        ],
        [
            'title'       => 'APBD Kabupaten Toli-Toli Tahun Anggaran 2024',
            'slug'        => 'apbd-tolitoli-2024',
            'description' => 'Data Anggaran Pendapatan dan Belanja Daerah (APBD) Kabupaten Toli-Toli Tahun Anggaran 2024, mencakup pendapatan daerah, belanja daerah, dan pembiayaan.',
            'org'         => 'bpkad',
            'cat'         => 'ekonomi-keuangan',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 892,
            'views'       => 2340,
            'date'        => '2024-01-10',
            'tags'        => 'apbd,anggaran,keuangan daerah',
            'featured'    => 1,
        ],
        [
            'title'       => 'Angka Partisipasi Sekolah Kabupaten Toli-Toli 2022/2023',
            'slug'        => 'angka-partisipasi-sekolah-tolitoli-2022-2023',
            'description' => 'Data angka partisipasi sekolah (APS) tingkat SD, SMP, SMA sederajat di Kabupaten Toli-Toli tahun ajaran 2022/2023 berdasarkan kecamatan.',
            'org'         => 'disdikbud',
            'cat'         => 'pendidikan',
            'formats'     => ['CSV', 'XLS'],
            'downloads'   => 741,
            'views'       => 1890,
            'date'        => '2023-10-20',
            'tags'        => 'pendidikan,sekolah,aps,partisipasi',
            'featured'    => 1,
        ],
        [
            'title'       => 'Profil Kesehatan Kabupaten Toli-Toli 2023',
            'slug'        => 'profil-kesehatan-tolitoli-2023',
            'description' => 'Data profil kesehatan meliputi angka kematian ibu, angka kematian bayi, cakupan imunisasi, jumlah puskesmas, posyandu, dan tenaga kesehatan di Kabupaten Toli-Toli.',
            'org'         => 'dinkes',
            'cat'         => 'kesehatan',
            'formats'     => ['CSV', 'XLS', 'PDF', 'JSON'],
            'downloads'   => 1105,
            'views'       => 3012,
            'date'        => '2024-02-28',
            'tags'        => 'kesehatan,puskesmas,imunisasi,aki,akb',
            'featured'    => 1,
        ],
        [
            'title'       => 'Data Jalan Kabupaten Toli-Toli Per Kondisi 2023',
            'slug'        => 'data-jalan-tolitoli-kondisi-2023',
            'description' => 'Rekapitulasi data panjang jalan kabupaten berdasarkan kondisi (baik, sedang, rusak ringan, rusak berat) per kecamatan tahun 2023.',
            'org'         => 'dpupr',
            'cat'         => 'infrastruktur-transportasi',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 634,
            'views'       => 1456,
            'date'        => '2024-01-25',
            'tags'        => 'jalan,infrastruktur,kondisi jalan',
            'featured'    => 1,
        ],
        [
            'title'       => 'Produksi Tanaman Pangan Kabupaten Toli-Toli 2023',
            'slug'        => 'produksi-tanaman-pangan-tolitoli-2023',
            'description' => 'Data produksi tanaman pangan meliputi padi, jagung, ubi kayu, ubi jalar, kacang tanah, dan kedelai per kecamatan di Kabupaten Toli-Toli tahun 2023.',
            'org'         => 'distani',
            'cat'         => 'pertanian-perikanan',
            'formats'     => ['CSV', 'XLS'],
            'downloads'   => 589,
            'views'       => 1230,
            'date'        => '2024-02-10',
            'tags'        => 'pertanian,padi,produksi,tanaman pangan',
            'featured'    => 1,
        ],
        [
            'title'       => 'Data Kepegawaian ASN Kabupaten Toli-Toli 2024',
            'slug'        => 'data-kepegawaian-asn-tolitoli-2024',
            'description' => 'Rekapitulasi data pegawai ASN Kabupaten Toli-Toli berdasarkan golongan, jenis kelamin, pendidikan, dan unit kerja per Januari 2024.',
            'org'         => 'bkd',
            'cat'         => 'pemerintahan',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 418,
            'views'       => 987,
            'date'        => '2024-02-01',
            'tags'        => 'asn,pegawai,kepegawaian',
            'featured'    => 0,
        ],
        [
            'title'       => 'Produksi Perikanan Tangkap Kabupaten Toli-Toli 2023',
            'slug'        => 'produksi-perikanan-tangkap-tolitoli-2023',
            'description' => 'Data produksi perikanan tangkap laut dan perairan umum Kabupaten Toli-Toli berdasarkan jenis ikan dan kecamatan pesisir tahun 2023.',
            'org'         => 'diskan',
            'cat'         => 'pertanian-perikanan',
            'formats'     => ['CSV', 'XLS', 'JSON'],
            'downloads'   => 672,
            'views'       => 1543,
            'date'        => '2024-03-01',
            'tags'        => 'perikanan,tangkap,nelayan,produksi ikan',
            'featured'    => 0,
        ],
        [
            'title'       => 'Realisasi Investasi Kabupaten Toli-Toli 2023',
            'slug'        => 'realisasi-investasi-tolitoli-2023',
            'description' => 'Data realisasi investasi Penanaman Modal Dalam Negeri (PMDN) dan Penanaman Modal Asing (PMA) di Kabupaten Toli-Toli berdasarkan sektor usaha tahun 2023.',
            'org'         => 'dpmptsp',
            'cat'         => 'ekonomi-keuangan',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 356,
            'views'       => 890,
            'date'        => '2024-02-15',
            'tags'        => 'investasi,pmdn,pma,modal',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Penerima Bantuan Sosial Kabupaten Toli-Toli 2023',
            'slug'        => 'data-penerima-bansos-tolitoli-2023',
            'description' => 'Rekapitulasi data penerima manfaat program bantuan sosial (PKH, BPNT, BST) berdasarkan kecamatan dan kelurahan/desa di Kabupaten Toli-Toli.',
            'org'         => 'dinsos',
            'cat'         => 'sosial-ketenagakerjaan',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 934,
            'views'       => 2210,
            'date'        => '2024-01-20',
            'tags'        => 'bansos,pkh,bpnt,kemiskinan',
            'featured'    => 0,
        ],
        [
            'title'       => 'Indeks Pembangunan Manusia (IPM) Kabupaten Toli-Toli 2018-2023',
            'slug'        => 'ipm-tolitoli-2018-2023',
            'description' => 'Data time series Indeks Pembangunan Manusia Kabupaten Toli-Toli dari tahun 2018 sampai 2023 beserta komponen pembentuknya.',
            'org'         => 'bappeda',
            'cat'         => 'statistik-daerah',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 1241,
            'views'       => 3450,
            'date'        => '2024-03-10',
            'tags'        => 'ipm,pembangunan manusia,statistik',
            'featured'    => 0,
        ],
        [
            'title'       => 'Jumlah Wisatawan Kabupaten Toli-Toli 2023',
            'slug'        => 'jumlah-wisatawan-tolitoli-2023',
            'description' => 'Data kunjungan wisatawan domestik dan mancanegara ke obyek wisata Kabupaten Toli-Toli berdasarkan bulan dan destinasi wisata tahun 2023.',
            'org'         => 'disparbud',
            'cat'         => 'pariwisata',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 445,
            'views'       => 1120,
            'date'        => '2024-02-20',
            'tags'        => 'pariwisata,wisatawan,destinasi wisata',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Kualitas Udara dan Air Kabupaten Toli-Toli 2023',
            'slug'        => 'data-kualitas-udara-air-tolitoli-2023',
            'description' => 'Hasil pemantauan kualitas udara ambien dan kualitas air sungai di Kabupaten Toli-Toli berdasarkan titik pantau dan parameter pengukuran tahun 2023.',
            'org'         => 'dlh',
            'cat'         => 'lingkungan-hidup',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 312,
            'views'       => 780,
            'date'        => '2024-01-30',
            'tags'        => 'lingkungan,kualitas udara,kualitas air,pencemaran',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Pasar dan Harga Komoditas Kabupaten Toli-Toli 2024',
            'slug'        => 'data-pasar-harga-komoditas-tolitoli-2024',
            'description' => 'Data harga komoditas bahan pokok di pasar-pasar Kabupaten Toli-Toli berdasarkan minggu dan jenis komoditas sepanjang tahun 2024.',
            'org'         => 'disdag',
            'cat'         => 'ekonomi-keuangan',
            'formats'     => ['CSV', 'XLS', 'JSON'],
            'downloads'   => 528,
            'views'       => 1340,
            'date'        => '2024-03-20',
            'tags'        => 'pasar,harga,komoditas,bahan pokok',
            'featured'    => 0,
        ],
        [
            'title'       => 'Kepemilikan Dokumen Kependudukan Kabupaten Toli-Toli 2023',
            'slug'        => 'kepemilikan-dokumen-kependudukan-tolitoli-2023',
            'description' => 'Data kepemilikan dokumen kependudukan meliputi KTP-el, KK, Akta Kelahiran, dan Akta Perkawinan per kecamatan di Kabupaten Toli-Toli tahun 2023.',
            'org'         => 'disdukcapil',
            'cat'         => 'kependudukan',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 876,
            'views'       => 1987,
            'date'        => '2024-02-05',
            'tags'        => 'kependudukan,ktp,akta,catatan sipil',
            'featured'    => 0,
        ],
        [
            'title'       => 'Panjang Jembatan Kabupaten Toli-Toli 2023',
            'slug'        => 'panjang-jembatan-tolitoli-2023',
            'description' => 'Data inventarisasi jembatan kabupaten meliputi panjang, lebar, kondisi, dan lokasi jembatan per kecamatan di Kabupaten Toli-Toli tahun 2023.',
            'org'         => 'dpupr',
            'cat'         => 'infrastruktur-transportasi',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 289,
            'views'       => 670,
            'date'        => '2024-01-15',
            'tags'        => 'jembatan,infrastruktur,jalan',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Tingkat Pengangguran Terbuka Kabupaten Toli-Toli 2023',
            'slug'        => 'data-tpt-tolitoli-2023',
            'description' => 'Data tingkat pengangguran terbuka (TPT) dan angkatan kerja Kabupaten Toli-Toli berdasarkan kecamatan dan kelompok umur tahun 2023.',
            'org'         => 'disnaker',
            'cat'         => 'sosial-ketenagakerjaan',
            'formats'     => ['CSV', 'XLS'],
            'downloads'   => 467,
            'views'       => 1120,
            'date'        => '2024-02-25',
            'tags'        => 'pengangguran,tpt,tenaga kerja,angkatan kerja',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Perda dan Perkada Kabupaten Toli-Toli 2019-2023',
            'slug'        => 'data-perda-perkada-tolitoli-2019-2023',
            'description' => 'Daftar Peraturan Daerah (Perda) dan Peraturan Kepala Daerah (Perkada) yang telah ditetapkan di Kabupaten Toli-Toli dari tahun 2019 sampai 2023.',
            'org'         => 'setda',
            'cat'         => 'hukum-keamanan',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 234,
            'views'       => 560,
            'date'        => '2024-01-05',
            'tags'        => 'perda,peraturan daerah,hukum',
            'featured'    => 0,
        ],
        [
            'title'       => 'Realisasi Belanja APBD Per OPD Kabupaten Toli-Toli 2023',
            'slug'        => 'realisasi-belanja-apbd-opd-tolitoli-2023',
            'description' => 'Data realisasi belanja APBD per Organisasi Perangkat Daerah (OPD) Kabupaten Toli-Toli sampai akhir Desember 2023.',
            'org'         => 'bpkad',
            'cat'         => 'ekonomi-keuangan',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 723,
            'views'       => 1890,
            'date'        => '2024-02-15',
            'tags'        => 'apbd,realisasi belanja,opd,keuangan',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Desa dan Kelurahan Kabupaten Toli-Toli 2024',
            'slug'        => 'data-desa-kelurahan-tolitoli-2024',
            'description' => 'Daftar lengkap desa dan kelurahan di Kabupaten Toli-Toli beserta kode wilayah, kecamatan induk, luas wilayah, dan status desa/kelurahan.',
            'org'         => 'bps',
            'cat'         => 'pemerintahan',
            'formats'     => ['CSV', 'XLS', 'JSON'],
            'downloads'   => 1089,
            'views'       => 2780,
            'date'        => '2024-03-05',
            'tags'        => 'desa,kelurahan,wilayah administrasi',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data Jaringan Irigasi Kabupaten Toli-Toli 2023',
            'slug'        => 'data-jaringan-irigasi-tolitoli-2023',
            'description' => 'Inventarisasi jaringan irigasi teknis, semi teknis, dan sederhana di Kabupaten Toli-Toli beserta luas daerah irigasi dan kondisi bangunan air.',
            'org'         => 'dpupr',
            'cat'         => 'pertanian-perikanan',
            'formats'     => ['CSV', 'XLS', 'PDF'],
            'downloads'   => 318,
            'views'       => 798,
            'date'        => '2024-01-28',
            'tags'        => 'irigasi,pertanian,infrastruktur pertanian',
            'featured'    => 0,
        ],
        [
            'title'       => 'Data IKM dan UKM Kabupaten Toli-Toli 2023',
            'slug'        => 'data-ikm-ukm-tolitoli-2023',
            'description' => 'Data Industri Kecil Menengah (IKM) dan Usaha Kecil Menengah (UKM) di Kabupaten Toli-Toli berdasarkan sektor, jumlah tenaga kerja, dan nilai produksi.',
            'org'         => 'disperin',
            'cat'         => 'ekonomi-keuangan',
            'formats'     => ['XLS', 'PDF'],
            'downloads'   => 391,
            'views'       => 920,
            'date'        => '2024-02-18',
            'tags'        => 'ikm,ukm,industri,usaha kecil',
            'featured'    => 0,
        ],
    ];

    $dsStmt = $pdo->prepare(
        "INSERT IGNORE INTO datasets
            (title, slug, description, organization_id, category_id, tags,
             views, total_downloads, featured, status, published_at)
         VALUES
            (:title, :slug, :desc, :org, :cat, :tags,
             :views, :dl, :feat, 'published', :pub_at)"
    );
    $fileStmt = $pdo->prepare(
        "INSERT IGNORE INTO dataset_files (dataset_id, format, file_path, file_size, download_count)
         VALUES (:did, :fmt, :path, 0, :dlc)"
    );

    foreach ($datasets as $ds) {
        $orgId = $orgMap[$ds['org']] ?? null;
        $catId = $catMap[$ds['cat']] ?? null;
        if (!$orgId || !$catId) continue;

        $dsStmt->execute([
            ':title'  => $ds['title'],
            ':slug'   => $ds['slug'],
            ':desc'   => $ds['description'],
            ':org'    => $orgId,
            ':cat'    => $catId,
            ':tags'   => $ds['tags'],
            ':views'  => $ds['views'],
            ':dl'     => $ds['downloads'],
            ':feat'   => $ds['featured'],
            ':pub_at' => $ds['date'],
        ]);

        $newId = (int)$pdo->lastInsertId();
        if ($newId === 0) continue;  // already existed

        $perFormat = (int)round($ds['downloads'] / count($ds['formats']));
        foreach ($ds['formats'] as $fmt) {
            $fileStmt->execute([
                ':did'  => $newId,
                ':fmt'  => $fmt,
                ':path' => $newId . '_' . strtolower($fmt) . '_seed.' . strtolower($fmt),
                ':dlc'  => $perFormat,
            ]);
        }
    }
}

// ── HTML ─────────────────────────────────────────────────────────────────────
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Installer — Satu Data Toli-Toli</title>
<style>
  *{box-sizing:border-box;margin:0;padding:0}
  body{font-family:system-ui,sans-serif;background:#f0f4f8;min-height:100vh;display:flex;align-items:flex-start;justify-content:center;padding:2rem 1rem}
  .card{background:#fff;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.12);width:100%;max-width:580px;overflow:hidden}
  .card-header{background:#1565C0;color:#fff;padding:1.5rem 2rem}
  .card-header h1{font-size:1.4rem;font-weight:700}
  .card-header p{font-size:.88rem;opacity:.85;margin-top:.25rem}
  .card-body{padding:2rem}
  .form-group{margin-bottom:1.1rem}
  label{display:block;font-weight:600;font-size:.85rem;margin-bottom:.4rem;color:#333}
  input[type=text],input[type=password],input[type=url],input[type=email]{width:100%;padding:.55rem .75rem;border:1px solid #d1d5db;border-radius:6px;font-size:.9rem;transition:border-color .2s}
  input:focus{outline:none;border-color:#1565C0;box-shadow:0 0 0 3px rgba(21,101,192,.15)}
  .btn{display:inline-block;background:#1565C0;color:#fff;border:none;border-radius:6px;padding:.65rem 1.5rem;font-size:.95rem;font-weight:600;cursor:pointer;transition:background .2s}
  .btn:hover{background:#0d47a1}
  .alert{padding:.85rem 1rem;border-radius:6px;margin-bottom:1rem;font-size:.88rem}
  .alert-danger{background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c}
  .alert-success{background:#f0fdf4;border:1px solid #86efac;color:#166534}
  .alert-warning{background:#fffbeb;border:1px solid #fcd34d;color:#92400e}
  .section-title{font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;border-bottom:1px solid #e5e7eb;padding-bottom:.4rem;margin:1.2rem 0 .8rem}
  pre{background:#f8f8f8;border:1px solid #ddd;border-radius:6px;padding:1rem;font-size:.78rem;overflow-x:auto;white-space:pre-wrap}
  .steps{display:flex;gap:.5rem;margin-bottom:1.5rem}
  .step{flex:1;text-align:center;padding:.4rem;border-radius:6px;font-size:.8rem;font-weight:600;background:#f3f4f6;color:#6b7280}
  .step.active{background:#1565C0;color:#fff}
  .step.done{background:#16a34a;color:#fff}
</style>
</head>
<body>
<div class="card">
  <div class="card-header">
    <h1>Installer Satu Data Toli-Toli</h1>
    <p>Siapkan database dan konfigurasi awal portal</p>
  </div>
  <div class="card-body">
    <div class="steps">
      <div class="step done">1. Mulai</div>
      <div class="step <?= $step >= 2 ? ($step > 2 ? 'done' : 'active') : '' ?>">2. Konfigurasi</div>
      <div class="step <?= $step >= 3 ? 'active' : '' ?>">3. Selesai</div>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger">
        <strong>Terjadi kesalahan:</strong>
        <ul style="margin:.4rem 0 0 1.2rem"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach ?></ul>
      </div>
    <?php endif ?>

    <?php if ($success): ?>
      <div class="alert alert-success">
        <strong>Instalasi berhasil!</strong> Database dan data awal telah dibuat.
      </div>
      <div class="alert alert-warning">
        <strong>Penting:</strong> Hapus folder <code>install/</code> segera setelah setup selesai untuk keamanan.
      </div>
      <p style="margin-top:1rem">
        <a href="../admin/" class="btn">Buka Panel Admin &rarr;</a>
        &nbsp;
        <a href="../" class="btn" style="background:#374151">Buka Portal</a>
      </p>
      <?php if ($message): ?>
        <div class="section-title" style="margin-top:1.5rem">config.php (salin secara manual)</div>
        <pre><?= htmlspecialchars($message) ?></pre>
      <?php endif ?>

    <?php else: ?>
      <form method="POST">
        <div class="section-title">Koneksi Database</div>
        <div class="form-group">
          <label>Host Database</label>
          <input type="text" name="db_host" value="<?= htmlspecialchars($dbHost ?? 'localhost') ?>" required>
        </div>
        <div class="form-group">
          <label>Nama Database</label>
          <input type="text" name="db_name" value="<?= htmlspecialchars($dbName ?? 'satu_data_tolitoli') ?>" required>
        </div>
        <div class="form-group">
          <label>Username Database</label>
          <input type="text" name="db_user" value="<?= htmlspecialchars($dbUser ?? 'root') ?>" required>
        </div>
        <div class="form-group">
          <label>Password Database</label>
          <input type="password" name="db_pass" value="">
        </div>
        <div class="form-group">
          <label>URL Aplikasi</label>
          <input type="text" name="app_url" value="<?= htmlspecialchars($appUrl ?? 'http://localhost') ?>" required>
        </div>

        <div class="section-title">Akun Admin</div>
        <div class="form-group">
          <label>Username Admin</label>
          <input type="text" name="admin_user" value="<?= htmlspecialchars($adminUser ?? 'admin') ?>" required>
        </div>
        <div class="form-group">
          <label>Nama Lengkap</label>
          <input type="text" name="admin_name" value="<?= htmlspecialchars($adminName ?? 'Administrator') ?>" required>
        </div>
        <div class="form-group">
          <label>Email Admin</label>
          <input type="email" name="admin_email" value="<?= htmlspecialchars($adminEmail ?? '') ?>" required>
        </div>
        <div class="form-group">
          <label>Password Admin (min. 8 karakter)</label>
          <input type="password" name="admin_pass" required minlength="8">
        </div>

        <button type="submit" class="btn" style="width:100%;margin-top:.5rem">Jalankan Instalasi</button>
      </form>
    <?php endif ?>
  </div>
</div>
</body>
</html>
