<?php
session_start();
include '../config/koneksi.php';
 
if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], ['piket', 'admin'])) {
    header("Location: ../login.php");
    exit;
}

// ===================== FILTER =====================
$tanggal       = isset($_GET['tanggal']) ? $_GET['tanggal'] : date('Y-m-d');
$filterJurusan = isset($_GET['jurusan']) ? (int)$_GET['jurusan'] : 0;
$filterKelas   = isset($_GET['kelas'])   ? (int)$_GET['kelas']   : 0;
$filterTop     = isset($_GET['top'])     ? (int)$_GET['top']     : 10;

// helper filter
$filterWhereExtra = "";
if ($filterJurusan > 0) $filterWhereExtra .= " AND k.id_jurusan = " . (int)$filterJurusan;
if ($filterKelas   > 0) $filterWhereExtra .= " AND s.id_kelas   = " . (int)$filterKelas;

// ===================== DAFTAR KELAS & JURUSAN =====================
$kelasOptions=[]; $kelasNamaById=[];
$resK = $conn->query("SELECT id_kelas,nama_kelas,id_jurusan FROM tb_kelas ORDER BY nama_kelas ASC");
if ($resK) {
    while ($row = $resK->fetch_assoc()) {
        $kelasOptions[] = ['id_kelas'=>$row['id_kelas'],'nama_kelas'=>$row['nama_kelas'],'id_jurusan'=>$row['id_jurusan']];
        $kelasNamaById[$row['id_kelas']] = $row['nama_kelas'];
    }
}
$jurusanOptions=[];
foreach ($kelasOptions as $kopt) $jurusanOptions[] = $kopt['id_jurusan'];
$jurusanOptions = array_values(array_unique($jurusanOptions));
sort($jurusanOptions);
function namaJurusan($id){ return "Jurusan $id"; }

if (!isset($_POST['hadir'])) {
    $_POST['hadir'] = null;
}
$hadir = isset($_POST['hadir']) ? $_POST['hadir'] : null;

// ===================== REKAP UMUM (HARI INI) =====================
$rekapUmum = [];
$sqlUmum = "
SELECT 
    SUM(CASE WHEN a.status IS NULL THEN 1 ELSE 0 END) AS belum_diabsen,
    SUM(CASE WHEN a.status = 'Hadir' THEN 1 ELSE 0 END) AS hadir,
    SUM(CASE WHEN a.status = 'Izin' THEN 1 ELSE 0 END) AS izin,
    SUM(CASE WHEN a.status = 'Sakit' THEN 1 ELSE 0 END) AS sakit,
    SUM(CASE WHEN a.status = 'Alfa' THEN 1 ELSE 0 END) AS alfa,
    SUM(CASE WHEN a.status = 'PKL' THEN 1 ELSE 0 END) AS pkl
FROM tb_siswa s
LEFT JOIN absensi a ON s.id_siswa = a.id_siswa AND a.tanggal = '".$conn->real_escape_string($tanggal)."'
JOIN tb_kelas k ON s.id_kelas = k.id_kelas
WHERE 1=1";
$sqlUmum .= $filterWhereExtra;
$res = $conn->query($sqlUmum);
$totalKehadiran = 0;
if ($res) {
    $r = $res->fetch_assoc();
    $rekapUmum = [
        'Belum Diabsen' => (int)$r['belum_diabsen'],
        'Hadir' => (int)$r['hadir'],
        'Izin' => (int)$r['izin'],
        'Sakit' => (int)$r['sakit'],
        'Alfa' => (int)$r['alfa'],
        'PKL' => (int)$r['pkl']
    ];
    $totalKehadiran = array_sum($rekapUmum);
}

// ===================== Ambil daftar jurusan dari tabel jurusan jika tersedia =====================
$jurusanList = [];
$resJ = $conn->query("SELECT id_jurusan, nama_jurusan FROM jurusan ORDER BY nama_jurusan ASC");
if ($resJ) {
    while ($r = $resJ->fetch_assoc()) {
        $jurusanList[$r['id_jurusan']] = $r['nama_jurusan'];
    }
}

// ===================== REKAP PERIODES: HARI / MINGGU / BULAN / TAHUN =====================
$periods = ['hari','minggu','bulan','tahun'];
$rekapPeriod = [];
foreach ($periods as $p) $rekapPeriod[$p] = ['Hadir'=>0,'Izin'=>0,'Sakit'=>0,'Alfa'=>0,'PKL'=>0];
$rekapPeriod['hari'] = $rekapUmum;

// Minggu
$sqlWeek = "SELECT a.status, COUNT(*) AS jumlah
            FROM absensi a
            JOIN tb_siswa s ON a.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            WHERE YEARWEEK(a.tanggal,1) = YEARWEEK('".$conn->real_escape_string($tanggal)."',1)";
$sqlWeek .= $filterWhereExtra . " GROUP BY a.status";
if ($res = $conn->query($sqlWeek)) while ($r = $res->fetch_assoc()) $rekapPeriod['minggu'][$r['status']] = (int)$r['jumlah'];

// Bulan
$sqlMonth = "SELECT a.status, COUNT(*) AS jumlah
             FROM absensi a
             JOIN tb_siswa s ON a.id_siswa = s.id_siswa
             JOIN tb_kelas k ON s.id_kelas = k.id_kelas
             WHERE YEAR(a.tanggal)=YEAR('".$conn->real_escape_string($tanggal)."')
               AND MONTH(a.tanggal)=MONTH('".$conn->real_escape_string($tanggal)."')";
$sqlMonth .= $filterWhereExtra . " GROUP BY a.status";
if ($res = $conn->query($sqlMonth)) while ($r = $res->fetch_assoc()) $rekapPeriod['bulan'][$r['status']] = (int)$r['jumlah'];

// Tahun
$sqlYear = "SELECT a.status, COUNT(*) AS jumlah
            FROM absensi a
            JOIN tb_siswa s ON a.id_siswa = s.id_siswa
            JOIN tb_kelas k ON s.id_kelas = k.id_kelas
            WHERE YEAR(a.tanggal) = YEAR('".$conn->real_escape_string($tanggal)."')";
$sqlYear .= $filterWhereExtra . " GROUP BY a.status";
if ($res = $conn->query($sqlYear)) while ($r = $res->fetch_assoc()) $rekapPeriod['tahun'][$r['status']] = (int)$r['jumlah'];

// ===================== REKAP TAHUNAN (LINE CHART DAILY FOR SCHOOL YEAR) =====================
$currentYear = date('Y');
$currentMonth = date('m');
if ($currentMonth >= 7) {
    $schoolYearStart = $currentYear . '-07-01';
    $schoolYearEnd = ($currentYear + 1) . '-06-30';
    $schoolYearLabel = $currentYear . '/' . ($currentYear + 1);
} else {
    $schoolYearStart = ($currentYear - 1) . '-07-01';
    $schoolYearEnd = $currentYear . '-06-30';
    $schoolYearLabel = ($currentYear - 1) . '/' . $currentYear;
}
$yearlyLabels = []; $yearlyHadir = []; $yearlyIzin = []; $yearlySakit = []; $yearlyAlfa = [];
$sqlTahunan = "
SELECT tanggal AS hari,
    SUM(CASE WHEN a.status = 'Hadir' THEN 1 ELSE 0 END) AS hadir,
    SUM(CASE WHEN a.status = 'Izin' THEN 1 ELSE 0 END) AS izin,
    SUM(CASE WHEN a.status = 'Sakit' THEN 1 ELSE 0 END) AS sakit,
    SUM(CASE WHEN a.status = 'Alfa' THEN 1 ELSE 0 END) AS alfa
FROM absensi a
JOIN tb_siswa s ON a.id_siswa = s.id_siswa
JOIN tb_kelas k ON s.id_kelas = k.id_kelas
WHERE a.tanggal BETWEEN '".$conn->real_escape_string($schoolYearStart)."' AND '".$conn->real_escape_string($schoolYearEnd)."'";
$sqlTahunan .= $filterWhereExtra;
$sqlTahunan .= " GROUP BY tanggal ORDER BY tanggal ASC";
if ($res = $conn->query($sqlTahunan)) {
    while ($r = $res->fetch_assoc()) {
        $dayOfWeek = date('N', strtotime($r['hari']));
        if ($dayOfWeek == 6 || $dayOfWeek == 7) continue; // Skip Saturday and Sunday
        $yearlyLabels[] = $r['hari'];
        $yearlyHadir[] = (int)$r['hadir'];
        $yearlyIzin[] = (int)$r['izin'];
        $yearlySakit[] = (int)$r['sakit'];
        $yearlyAlfa[] = (int)$r['alfa'];
    }
}

// ===================== STATUS ABSENSI PER KELAS (STACKED BAR) =====================
$kelasAbsensi = [];
$sqlKelasAll = "SELECT id_kelas, nama_kelas FROM tb_kelas WHERE 1=1";
if ($filterJurusan > 0) $sqlKelasAll .= " AND id_jurusan = ".(int)$filterJurusan;
$sqlKelasAll .= " ORDER BY nama_kelas ASC";
if ($resKA = $conn->query($sqlKelasAll)) {
    while ($row = $resKA->fetch_assoc()) {
        $kid = (int)$row['id_kelas'];
        $kelasAbsensi[$kid] = ['nama'=>$row['nama_kelas'],'Hadir'=>0,'Izin'=>0,'Sakit'=>0,'Alfa'=>0,'PKL'=>0];
    }
}
$sqlAbs = "SELECT s.id_kelas,
              COUNT(s.id_siswa) as total_siswa,
              SUM(CASE WHEN a.status='Hadir' THEN 1 ELSE 0 END) AS hadir,
              SUM(CASE WHEN a.status='Izin' THEN 1 ELSE 0 END) AS izin,
              SUM(CASE WHEN a.status='Sakit' THEN 1 ELSE 0 END) AS sakit,
              SUM(CASE WHEN a.status='Alfa'  THEN 1 ELSE 0 END) AS alfa,
              SUM(CASE WHEN a.status='PKL'   THEN 1 ELSE 0 END) AS pkl,
              MAX(a.waktu_kirim) as waktu_kirim
           FROM tb_siswa s
           LEFT JOIN absensi a ON s.id_siswa = a.id_siswa AND a.tanggal = '".$conn->real_escape_string($tanggal)."'
           JOIN tb_kelas k ON s.id_kelas = k.id_kelas
           WHERE 1=1";
if ($filterJurusan>0) $sqlAbs .= " AND k.id_jurusan = ".(int)$filterJurusan;
if ($filterKelas>0)   $sqlAbs .= " AND s.id_kelas   = ".(int)$filterKelas;
$sqlAbs .= " GROUP BY s.id_kelas";
if ($res = $conn->query($sqlAbs)) {
    while ($r = $res->fetch_assoc()) {
        $kid = (int)$r['id_kelas'];
        if (!isset($kelasAbsensi[$kid])) $kelasAbsensi[$kid] = ['nama'=>'Kelas '.$kid,'Hadir'=>0,'Izin'=>0,'Sakit'=>0,'Alfa'=>0,'PKL'=>0, 'total_siswa'=>0, 'waktu_kirim'=>null];
        $kelasAbsensi[$kid]['Hadir'] = (int)$r['hadir'];
        $kelasAbsensi[$kid]['Izin']  = (int)$r['izin'];
        $kelasAbsensi[$kid]['Sakit'] = (int)$r['sakit'];
        $kelasAbsensi[$kid]['Alfa']  = (int)$r['alfa'];
        $kelasAbsensi[$kid]['PKL']   = (int)$r['pkl'];
        $kelasAbsensi[$kid]['total_siswa'] = (int)$r['total_siswa'];
        $kelasAbsensi[$kid]['waktu_kirim'] = $r['waktu_kirim'];
    }
}
$chartLabels = []; $chartHadir = []; $chartIzin = []; $chartSakit = []; $chartAlfa = []; $chartPKL = []; $chartTotalSiswa = []; $chartWaktuKirim = [];
foreach ($kelasAbsensi as $k) {
    $chartLabels[] = $k['nama'];
    $chartHadir[]  = $k['Hadir'];
    $chartIzin[]   = $k['Izin'];
    $chartSakit[]  = $k['Sakit'];
    $chartAlfa[]   = $k['Alfa'];
    $chartPKL[]    = $k['PKL'];
    $chartTotalSiswa[] = $k['total_siswa'] ?? 0;
    $chartWaktuKirim[] = $k['waktu_kirim'] ?? null;
}

// ===================== TOP SISWA (GABUNG PELANGGARAN + ABSEN) =====================
$rekapTopGabungan = [];

$sqlTop = "
    SELECT
        s.id_siswa,
        s.nama_siswa,
        k.nama_kelas,
        COALESCE(p.total_poin,0) AS poin_pelanggaran,
        COALESCE(a.poin_absen,0) AS poin_absen,
        (COALESCE(p.total_poin,0) + COALESCE(a.poin_absen,0)) AS total_poin,
        COALESCE(s.catatan_walas,'') AS catatan_walas,
        COALESCE(g.nama_guru,'') AS nama_wali_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON s.id_kelas = k.id_kelas
    LEFT JOIN piket_hidden_siswa phs ON s.id_siswa = phs.id_siswa
    LEFT JOIN tb_walas w ON k.id_kelas = w.id_kelas
    LEFT JOIN guru g ON w.id_guru = g.id_guru
    LEFT JOIN (
        SELECT id_siswa, SUM(poin) AS total_poin
        FROM poin
        GROUP BY id_siswa
    ) p ON s.id_siswa = p.id_siswa
    LEFT JOIN (
        SELECT id_siswa,
               SUM(CASE
                   WHEN status='Alfa' THEN 2
                   WHEN status='Izin' THEN 1
                   WHEN status='PKL' THEN 0
                   ELSE 0 END) AS poin_absen
        FROM absensi
        GROUP BY id_siswa
    ) a ON s.id_siswa = a.id_siswa
    WHERE (COALESCE(p.total_poin, 0) + COALESCE(a.poin_absen, 0)) > 0 AND phs.id_siswa IS NULL
";

// Filter jurusan & kelas (opsional)
if ($filterJurusan>0) $sqlTop .= " AND k.id_jurusan = ".(int)$filterJurusan;
if ($filterKelas>0)   $sqlTop .= " AND s.id_kelas = ".(int)$filterKelas;

// Urutkan berdasarkan total poin terbanyak
$sqlTop .= " ORDER BY total_poin DESC LIMIT ".(int)$filterTop;

// Jalankan query
if ($res = $conn->query($sqlTop)) {
    while ($r = $res->fetch_assoc()) {
        $rekapTopGabungan[] = $r;
    }
}

// ===================== STATUS PENGIRIMAN ABSEN =====================
$statusPengiriman = [];
$sqlPengiriman = "
    SELECT 
        k.id_kelas, 
        k.nama_kelas, 
        COUNT(s.id_siswa) AS total_siswa,
        SUM(CASE WHEN a.id_absen IS NOT NULL THEN 1 ELSE 0 END) as sudah_absen_count,
        MAX(a.waktu_kirim) as waktu_kirim,
        g.nama_guru as wali_kelas
    FROM tb_kelas k
    JOIN tb_siswa s ON k.id_kelas = s.id_kelas
    LEFT JOIN absensi a ON s.id_siswa = a.id_siswa AND a.tanggal = '".$conn->real_escape_string($tanggal)."'
    LEFT JOIN tb_walas w ON k.id_kelas = w.id_kelas
    LEFT JOIN guru g ON w.id_guru = g.id_guru
    WHERE 1=1
";
if ($filterJurusan > 0) $sqlPengiriman .= " AND k.id_jurusan = ".(int)$filterJurusan;
if ($filterKelas > 0) $sqlPengiriman .= " AND k.id_kelas = ".(int)$filterKelas;
$sqlPengiriman .= "
    GROUP BY k.id_kelas, k.nama_kelas, g.nama_guru
    ORDER BY k.nama_kelas ASC
";

if ($res = $conn->query($sqlPengiriman)) {
    while ($r = $res->fetch_assoc()) {
        $statusPengiriman[] = $r;
    }
}

// ===================== FOTO KELAS =====================
$fotoKelas = []; $dir = '../uploads/fotokelas/';
if (is_dir($dir)) {
    $files = scandir($dir);
    $files = array_filter($files, function($f) use($tanggal,$filterKelas) {
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','gif'])) return false;
        $parts = explode('_', $f);
        if (!isset($parts[1])) return false;
        if (strpos($parts[1], $tanggal) !== 0) return false;
        if ($filterKelas>0) {
            if (!isset($parts[0]) || (int)$parts[0] !== (int)$filterKelas) return false;
        }
        return true;
    });
    rsort($files);
    $fotoKelas = array_values($files);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Dashboard Piket</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
body { background:#f6f8fb; font-family:system-ui,-apple-system,Segoe UI,Roboto,'Helvetica Neue',Arial; }
.container { max-width:1700px; margin-top:20px; }
.header { background:linear-gradient(135deg,#0d6efd,#0b5ed7); color:#fff; border-radius:12px; padding:14px; margin-bottom:18px; }
.rekap-wrap { display:flex; flex-wrap:wrap; gap:12px; }
.rekap-card { flex:1 1 180px; border-radius:10px; padding:12px; color:#fff; font-weight:700; text-align:center; box-shadow:0 6px 16px rgba(13,110,253,0.06); }
.bg-hadir { background:#28a745; } .bg-izin { background:#ffc107; color:#212529; } .bg-sakit { background:#17a2b8; } .bg-alfa { background:#dc3545; } .bg-pkl { background:#6f42c1; }
.group-card { background:#fff; border-radius:10px; padding:14px; box-shadow:0 6px 16px rgba(6,7,8,0.04); margin-bottom:16px; }
.chart-container { position:relative; height:360px; width:100%; margin-top:10px; }
.thumbnail-wrap { display:flex; gap:8px; overflow-x:auto; padding-top:8px; }
.thumb { width:100px; height:66px; object-fit:cover; border-radius:6px; cursor:pointer; border:2px solid transparent; }
.thumb.active { border-color:#0d6efd; }
.small-chart { width:200px; height:200px; display:block; margin:0 auto; }
@media (max-width:768px){ .rekap-card{flex:1 1 45%;} .small-chart{width:48%;} }
</style>
</head>
<body>
<div class="container">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3 rounded">
  <div class="container-fluid">
    <a class="navbar-brand d-flex align-items-center" href="#">
      <i class="bi bi-speedometer2 me-2"></i> Dashboard Piket
    </a>
    <div class="d-flex align-items-center ms-auto">
        <a class="nav-link text-white me-3" href="piket_mapping.php"><i class="bi bi-pin-map-fill me-1"></i> Mapping Guru</a>
        <a href="../logout.php" class="btn btn-sm btn-danger"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </div>
  </div>
</nav>

<div class="group-card">
    <a class="btn btn-outline-primary w-100 fw-bold" data-bs-toggle="collapse" href="#filterCollapse" role="button" aria-expanded="false" aria-controls="filterCollapse">
        <i class="bi bi-funnel-fill"></i> Tampilkan/Sembunyikan Filter
    </a>
    <div class="collapse" id="filterCollapse">
        <hr>
        <form method="get" class="row g-2 align-items-center">
            <div class="col-lg-3 col-md-4">
                <div class="input-group input-group-sm">
                    <span class="input-group-text">Tanggal</span>
                    <input type="date" class="form-control" name="tanggal" value="<?= htmlspecialchars($tanggal) ?>">
                </div>
            </div>
            <div class="col-lg-3 col-md-4">
                <select class="form-select form-select-sm" name="jurusan">
                    <option value="0">-- Semua Jurusan --</option>
                    <?php foreach ($jurusanList as $idJ => $namaJ): ?>
                    <option value="<?= $idJ ?>" <?= $idJ == $filterJurusan ? 'selected' : '' ?>><?= htmlspecialchars($namaJ) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-3 col-md-4">
                <select class="form-select form-select-sm" name="kelas">
                    <option value="0">-- Semua Kelas --</option>
                    <?php foreach ($kelasOptions as $k):
                        if ($filterJurusan>0 && $k['id_jurusan'] != $filterJurusan) continue;
                    ?>
                    <option value="<?= $k['id_kelas'] ?>" <?= $k['id_kelas']==$filterKelas?'selected':'' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-3 col-md-12">
                <button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-search"></i> Tampilkan</button>
            </div>
        </form>
    </div>
</div>

<!-- Foto Kelas -->
<?php if (!empty($fotoKelas)): ?>
<div class="group-card">
    <h5>Foto Kondisi Kelas (<?= htmlspecialchars($tanggal) ?>)</h5>
    <div class="row g-3">
        <!-- Carousel -->
        <div class="col-lg-10">
            <div id="carouselFotoKelas" class="carousel slide" data-bs-ride="carousel" data-bs-interval="3000">
                <div class="carousel-inner">
                    <?php $first=true; foreach ($fotoKelas as $i=>$f):
                        $parts = explode('_', pathinfo($f, PATHINFO_FILENAME), 3);
                        $id_kelas = $parts[0] ?? '';
                        $namaKelas = isset($kelasNamaById[$id_kelas]) ? $kelasNamaById[$id_kelas] : 'Kelas?';
                        $deskripsi = isset($parts[2]) ? str_replace('-', ' ', $parts[2]) : '';
                    ?>
                    <div class="carousel-item <?= $first? 'active':'' ?>">
                        <img src="<?= '../uploads/fotokelas/'.htmlspecialchars($f) ?>"
                             class="d-block w-100"
                             style="height:400px; object-fit:cover; border-radius:8px;">
                        <div class="carousel-caption d-block">
                          <h5 class="bg-dark bg-opacity-50 px-2 rounded mb-1">
                            <?= htmlspecialchars($namaKelas) ?>
                          </h5>
                          <?php if ($deskripsi): ?>
                          <p class="bg-dark bg-opacity-50 px-2 rounded small">
                            <?= htmlspecialchars(ucwords(str_replace('_',' ',$deskripsi))) ?>
                          </p>
                          <?php endif; ?>
                        </div>
                    </div>
                    <?php $first=false; endforeach; ?>
                </div>
                <button class="carousel-control-prev" type="button" data-bs-target="#carouselFotoKelas" data-bs-slide="prev">
                    <span class="carousel-control-prev-icon"></span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#carouselFotoKelas" data-bs-slide="next">
                    <span class="carousel-control-next-icon"></span>
                </button>
            </div>
        </div>
        <!-- Thumbnails -->
        <div class="col-lg-2">
            <div class="thumbnail-wrap d-flex flex-column gap-2" style="max-height: 400px; overflow-y: auto; padding-right: 5px;">
                <?php foreach($fotoKelas as $i=>$f):
                    $parts = explode('_', pathinfo($f, PATHINFO_FILENAME), 3);
                    $id_kelas = $parts[0] ?? '';
                    $namaKelas = isset($kelasNamaById[$id_kelas]) ? $kelasNamaById[$id_kelas] : 'Kelas?';
                    $deskripsi = isset($parts[2]) ? str_replace('-', ' ', $parts[2]) : '';
                ?>
                <div class="thumb p-2 rounded text-center" 
                     data-bs-target="#carouselFotoKelas" data-bs-slide-to="<?= $i ?>" 
                     style="cursor:pointer; border: 2px solid transparent;">
                    <img src="<?= '../uploads/fotokelas/'.htmlspecialchars($f) ?>" class="rounded mb-1" style="width: 100%; height: 50px; object-fit: cover;">
                    <small class="d-block fw-bold text-truncate" style="font-size: 11px;"><?= htmlspecialchars($namaKelas) ?></small>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<style>
.thumb.active {
    border-color: #0d6efd;
    background-color: #eef5ff;
}
@media (max-width: 991px) { /* lg breakpoint */
  .thumbnail-wrap {
    flex-direction: row !important;
    flex-wrap: wrap;
    max-height: none;
    overflow-y: visible;
    margin-top: 1rem;
  }
  .thumb {
      flex-basis: 48%; /* 2 columns on medium screens */
  }
}
</style>
<?php endif; ?>

<!-- Rekap Umum (hari) -->
<div class="group-card">
    <h5>Rekap Kehadiran Hari (<?= htmlspecialchars($tanggal) ?>)</h5>
    <div class="rekap-wrap mt-2">
        <?php
        $usedLabels = [];
        foreach ($rekapUmum as $st=>$jml):
            if ($jml <= 0 && !in_array($st, ['Hadir','Izin','Sakit','Alfa','PKL','Belum Diabsen'])) continue;
            if (in_array($st, $usedLabels)) continue;
            $usedLabels[] = $st;
            $pers = $totalKehadiran>0 ? round(($jml/$totalKehadiran)*100,1) : 0;
            $bgcls = ($st=='Hadir')?'bg-hadir':(($st=='Izin')?'bg-izin':(($st=='Sakit')?'bg-sakit':(($st=='PKL')?'bg-pkl':(($st=='Alfa')?'bg-alfa':'bg-secondary'))));
            $jml = (int)$jml;
        ?>
        <div class="rekap-card <?= $bgcls ?>">
            <?= $st ?><br><span style="font-size:20px;"><?= $jml ?></span><br><small style="font-weight:600;"><?= $pers ?>%</small>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Grafik Line Harian Status Absensi (Tahun Ajaran) -->
<div class="group-card">
    <h5>Grafik Line Harian Status Absensi (Tahun Ajaran <?= htmlspecialchars($schoolYearLabel) ?>)</h5>
    <?php if (empty($yearlyLabels)): ?>
        <p class="text-muted">Belum ada data absensi untuk tahun ajaran ini.</p>
    <?php else: ?>
    <div class="chart-container">
        <canvas id="grafikTahunan"></canvas>
    </div>
    <?php endif; ?>
</div>

<!-- Grafik Status Absensi Per Kelas (stacked) -->
<div class="group-card">
    <h5>Status Absensi Per Kelas (<?= htmlspecialchars($tanggal) ?>)</h5>
    <?php if (empty($chartLabels)): ?>
        <p class="text-muted">Belum ada data kelas.</p>
    <?php else: ?>
    <div class="chart-container">
        <canvas id="grafikKelas"></canvas>
    </div>
    <?php endif; ?>
</div>

<!-- Status Pengiriman Absen -->
<div class="group-card">
    <h5>Status Pengiriman Absen (<?= htmlspecialchars($tanggal) ?>)</h5>
    <?php if (empty($statusPengiriman)): ?>
        <p class="text-muted">Tidak ada data kelas untuk ditampilkan.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-striped table-sm mb-0 align-middle">
                <thead class="table-dark text-center">
                    <tr>
                        <th style="width:50px">No</th>
                        <th>Nama Kelas</th>
                        <th>Wali Kelas</th>
                        <th style="width:120px">Jumlah Siswa</th>
                        <th style="width:150px">Status</th>
                        <th style="width:150px">Jam Kirim</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($statusPengiriman as $i=>$r): 
                        $isSubmitted = $r['sudah_absen_count'] > 0;
                    ?>
                    <tr class="align-middle text-center">
                        <td><?= $i+1 ?></td>
                        <td class="text-start"><?= htmlspecialchars($r['nama_kelas']) ?></td>
                        <td class="text-start"><?= htmlspecialchars($r['wali_kelas'] ?? '-') ?></td>
                        <td><?= (int)$r['total_siswa'] ?></td>
                        <td>
                            <?php if ($isSubmitted): ?>
                                <span class="badge bg-success">Sudah Kirim</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Belum Kirim</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isSubmitted && !empty($r['waktu_kirim'])): ?>
                                <?= date('H:i:s', strtotime($r['waktu_kirim'])) ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Top Siswa Gabungan -->
<div class="group-card">
    <h5>Top <?= (int)$filterTop ?> Siswa </h5>
    <p class="text-muted mb-2">Bobot absen: Izin=1, Alfa=2, PKL=0.</p>

    <?php if (empty($rekapTopGabungan)): ?>
        <p class="text-muted">Belum ada data siswa / poin.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-sm mb-0">
                <thead class="table-dark">
                    <tr>
                        <th style="width:50px">No</th>
                        <th>Nama Siswa / Kelas</th>
                        <th style="width:180px" class="text-center">Poin</th>
                        <th>Catatan Walas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($rekapTopGabungan as $i=>$r): ?>
                    <tr>
                        <td><?= $i+1 ?></td>
                        <td>
                            <strong><?= htmlspecialchars($r['nama_siswa']) ?></strong> / <em><?= htmlspecialchars($r['nama_kelas']) ?></em><br>
                            <small class="text-success"><?= htmlspecialchars($r['nama_wali_kelas']) ?></small>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap justify-content-center gap-1">
                                <span class="badge bg-danger text-wrap" style="min-width:70px;">
                                    Pelanggaran: <?= (int)$r['poin_pelanggaran'] ?>
                                </span>
                                <span class="badge bg-primary text-wrap" style="min-width:70px;">
                                    <?php
                                    $id_siswa = (int)$r['id_siswa'];
                                    $sql_absen_detail = "SELECT
                                        SUM(CASE WHEN status='Izin' THEN 1 ELSE 0 END) AS izin_count,
                                        SUM(CASE WHEN status='Alfa' THEN 1 ELSE 0 END) AS alfa_count,
                                        SUM(CASE WHEN status='PKL' THEN 1 ELSE 0 END) AS pkl_count
                                        FROM absensi WHERE id_siswa = $id_siswa";
                                    $res_absen_detail = $conn->query($sql_absen_detail);
                                    $izin_count = 0;
                                    $alfa_count = 0;
                                    $pkl_count = 0;
                                    if ($res_absen_detail) {
                                        $row_absen = $res_absen_detail->fetch_assoc();
                                        $izin_count = (int)$row_absen['izin_count'];
                                        $alfa_count = (int)$row_absen['alfa_count'];
                                        $pkl_count = (int)$row_absen['pkl_count'];
                                    }
                                    $total_poin = (int)$r['poin_absen'];
                                    echo "i:$izin_count, a:$alfa_count, p:$pkl_count, T:$total_poin";
                                    ?>
                                </span>
                            </div>
                        </td>
                        <td class="<?php echo empty($r['catatan_walas']) ? 'text-warning' : 'bg-success text-white'; ?>">
                            <?php if (empty($r['catatan_walas'])): ?>
                                Belum ada Catatan dari WALAS
                            <?php else: ?>
                                <?= htmlspecialchars($r['catatan_walas']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Fullscreen Modal -->
<div id="modalFotoFull" class="modal" tabindex="-1" style="display:none; position:fixed; z-index:1050; inset:0; background:rgba(0,0,0,0.8); justify-content:center; align-items:center;">
  <span id="modalClose" style="position:absolute; top:10px; right:15px; font-size:28px; color:#fff; cursor:pointer;">&times;</span>
  <div style="position:relative; max-width:90%; max-height:90%;">
    <img id="modalImg" src="" style="width:100%; height:auto; border-radius:6px; display:block; margin:0 auto;">
    <div id="modalCaption" style="color:#fff; text-align:center; margin-top:6px; font-size:14px;"></div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // modal foto - safe guard if no carousel images
    const modal = document.getElementById('modalFotoFull');
    const modalImg = document.getElementById('modalImg');
    const modalCaption = document.getElementById('modalCaption');
    const modalClose = document.getElementById('modalClose');

    const carouselImgs = document.querySelectorAll('#carouselFotoKelas img');
    if (carouselImgs.length) {
        carouselImgs.forEach(img=>{
            img.style.cursor = 'pointer';
            img.addEventListener('click', ()=>{
                modal.style.display = 'flex';
                modalImg.src = img.src;
                const cap = img.closest('.carousel-item').querySelector('.carousel-caption');
                modalCaption.innerHTML = cap ? cap.innerHTML : '';
            });
        });
    }

    if (modalClose) modalClose.onclick = ()=>{ modal.style.display='none'; }
    if (modal) modal.onclick = (e)=>{ if(e.target===modal) modal.style.display='none'; }

    // === CHART: line tahunan ===
    <?php if (!empty($yearlyLabels)): ?>
    const ctxT = document.getElementById('grafikTahunan').getContext('2d');
    new Chart(ctxT, {
        type: 'line',
        data: {
            labels: <?= json_encode($yearlyLabels) ?>,
            datasets: [
                { label: 'Hadir', data: <?= json_encode($yearlyHadir) ?>, borderColor: '#28a745', fill: false },
                { label: 'Izin',  data: <?= json_encode($yearlyIzin) ?>,  borderColor: '#ffc107', fill: false },
                { label: 'Sakit', data: <?= json_encode($yearlySakit) ?>, borderColor: '#17a2b8', fill: false },
                { label: 'Alfa',  data: <?= json_encode($yearlyAlfa) ?>,  borderColor: '#dc3545', fill: false }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { beginAtZero: true } },
            plugins: { legend:{position:'bottom'}, title: { display:true, text: 'Grafik Bulanan Absensi Tahun Ajaran' } }
        }
    });
    <?php endif; ?>

    // === CHART: stacked kelas ===
    <?php if (!empty($chartLabels)): ?>
    const ctxK = document.getElementById('grafikKelas').getContext('2d');
    new Chart(ctxK, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [
                { label: 'Hadir', data: <?= json_encode($chartHadir) ?>, backgroundColor: '#28a745' },
                { label: 'Izin',  data: <?= json_encode($chartIzin) ?>,  backgroundColor: '#ffc107' },
                { label: 'Sakit', data: <?= json_encode($chartSakit) ?>, backgroundColor: '#17a2b8' },
                { label: 'Alfa',  data: <?= json_encode($chartAlfa) ?>,  backgroundColor: '#dc3545' },
                { label: 'PKL',   data: <?= json_encode($chartPKL) ?>,   backgroundColor: '#6f42c1' }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { 
                x: { stacked: true }, 
                y: { stacked: true, beginAtZero: true } 
            },
            plugins: { 
                legend:{position:'bottom'}, 
                title: { display:true, text: 'Status Absensi Per Kelas - <?= addslashes($tanggal) ?>' },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            const value = context.parsed.y;
                            const total = <?= json_encode($chartTotalSiswa) ?>[context.dataIndex];
                            const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                            return `${label}: ${value} siswa (${percentage}%)`;
                        },
                        footer: function(tooltipItems) {
                            const waktuKirimDb = <?= json_encode($chartWaktuKirim) ?>[tooltipItems[0].dataIndex];
                            if (waktuKirimDb) {
                                const date = new Date(waktuKirimDb);
                                const time = date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                                return 'Jam Kirim: ' + time;
                            }
                            return '';
                        }
                    }
                }
            }
        }
    });
    <?php endif; ?>

<?php foreach ($periods as $p): $data = $rekapPeriod[$p]; $id = "chart_{$p}"; ?>
<?php if ($p !== 'minggu'): ?>
const <?= $id ?> = document.getElementById('<?= $id ?>');
if (<?= $id ?>) {
    new Chart(<?= $id ?>, {
        type: 'pie',
        data: {
            labels: ['Hadir','Izin','Sakit','Alfa','PKL'],
            datasets: [{ data: <?= json_encode(array_values($data)) ?> }]
        },
        options: { responsive:true, maintainAspectRatio:true, plugins:{legend:{display:false}} }
    });
}
<?php endif; ?>
<?php endforeach; ?>

    // thumbnail click -> jump carousel (safe: bootstrap loaded at bottom)
    document.querySelectorAll('.thumb').forEach(function(el){
        el.addEventListener('click', function(){
            var idx = parseInt(this.getAttribute('data-bs-slide-to'));
            var carouselEl = document.getElementById('carouselFotoKelas');
            if (!carouselEl) return;
            var carousel = null;
            if (typeof bootstrap !== 'undefined' && bootstrap.Carousel) {
                carousel = bootstrap.Carousel.getInstance(carouselEl);
                if (!carousel) carousel = new bootstrap.Carousel(carouselEl);
                carousel.to(idx);
            } else {
                // fallback: set active class manually (not ideal, but avoids error)
                var items = carouselEl.querySelectorAll('.carousel-item');
                items.forEach(i=>i.classList.remove('active'));
                if (items[idx]) items[idx].classList.add('active');
            }
            document.querySelectorAll('.thumb').forEach(t=>t.classList.remove('active'));
            this.classList.add('active');
        });
    });
    var firstThumb = document.querySelector('.thumb');
    if (firstThumb) firstThumb.classList.add('active');

});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</div>
</body>
</html>
