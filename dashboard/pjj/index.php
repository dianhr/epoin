<?php
session_start();
include '../../config/koneksi.php';

// Fungsi untuk validasi file gambar asli (bukan file berbahaya)
function validateImage($filePath) {
  // Cek apakah file bisa dibaca sebagai gambar dengan getimagesize
  $imgInfo = @getimagesize($filePath);
  if(!$imgInfo) return false;
  
  // Validasi MIME type yang diizinkan
  $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
  if(!in_array($imgInfo['mime'], $allowedMimes)) return false;
  
  // Cek ukuran minimal (pastikan bukan file kosong)
  if(filesize($filePath) < 1024) return false; // Minimal 1KB
  
  // Cek apakah file benar-benar dari capture kamera (cek EXIF jika ada)
  $exif = @exif_read_data($filePath, 'ANY_TAG', true);
  if($exif) {
    // Jika ada data EXIF, cek apakah ada timestamp (ciri foto dari kamera)
    if(isset($exif['EXIF']['DateTimeOriginal']) || isset($exif['IFD0']['DateTime'])) {
      return true;
    }
  }
  
  // Jika tidak ada EXIT tapi tetap valid sebagai gambar, tetap izinkan (untuk kompatibilitas)
  return true;
}

// Fungsi untuk kompres gambar
function compressImage($source, $destination, $quality = 60) {
  $imgInfo = getimagesize($source);
  $mime = $imgInfo['mime'];
  
  switch($mime){
    case 'image/jpeg':
      $image = imagecreatefromjpeg($source);
      imagejpeg($image, $destination, $quality);
      break;
    case 'image/png':
      $image = imagecreatefrompng($source);
      imagepng($image, $destination, round($quality/10));
      break;
    case 'image/webp':
      $image = imagecreatefromwebp($source);
      imagewebp($image, $destination, $quality);
      break;
    default:
      copy($source, $destination);
      return false;
  }
  
  imagedestroy($image);
  return true;
}

$message=$message_type='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  $upload_dir='../../uploads/pjj/';
  if(!file_exists($upload_dir))mkdir($upload_dir,0777,true);
  $id_siswa=$_POST['id_siswa']??'';
  $id_mapel=$_POST['id_mapel']??'';
  $id_guru=$_POST['id_guru']??'';
  $tanggal_pengerjaan=date('Y-m-d H:i:s');
  
  // Validasi CSRF
  $submitted_csrf_token = $_POST['csrf_token'] ?? '';
  if(!isset($_SESSION['pjj_token']) || !is_string($_SESSION['pjj_token']) || !is_string($submitted_csrf_token) || !hash_equals($_SESSION['pjj_token'], $submitted_csrf_token)){
    $message="Token tidak valid. Silakan refresh halaman dan coba lagi.";
    $message_type="danger";
  }elseif(empty($id_siswa)||empty($id_mapel)||empty($id_guru)){
    $message="Silakan pilih nama siswa, mata pelajaran, dan nama guru!";
    $message_type="danger";
  }else{
    $foto_mengerjakan='';
    if(isset($_FILES['foto_mengerjakan'])&&$_FILES['foto_mengerjakan']['error']==0){
      $allowed=['jpg','jpeg','png','webp'];
      $ext=strtolower(pathinfo($_FILES['foto_mengerjakan']['name'],PATHINFO_EXTENSION));
      
      // Cek ukuran file maksimal 5MB
      if($_FILES['foto_mengerjakan']['size'] > 5*1024*1024){
        $message="Ukuran foto mengerjakan terlalu besar! Maksimal 5MB.";
        $message_type="danger";
      }elseif(!in_array($ext,$allowed)){
        $message="Format file foto mengerjakan tidak didukung! Hanya JPG, PNG, WebP.";
        $message_type="danger";
      }elseif(!validateImage($_FILES['foto_mengerjakan']['tmp_name'])){
        $message="File yang diupload bukan gambar valid! Pastikan mengambil foto langsung dari kamera.";
        $message_type="danger";
      }else{
        $foto_mengerjakan='mengerjakan_'.time().'_'.uniqid().'.'.$ext;
        $temp_file=$_FILES['foto_mengerjakan']['tmp_name'];
        compressImage($temp_file, $upload_dir.$foto_mengerjakan, 60);
      }
    }
    
    $file_tugas='';
    if(isset($_FILES['file_tugas'])&&$_FILES['file_tugas']['error']==0 && empty($message)){
      $allowed=['jpg','jpeg','png','webp'];
      $ext=strtolower(pathinfo($_FILES['file_tugas']['name'],PATHINFO_EXTENSION));
      
      // Cek ukuran file maksimal 5MB
      if($_FILES['file_tugas']['size'] > 5*1024*1024){
        $message="Ukuran foto tugas terlalu besar! Maksimal 5MB.";
        $message_type="danger";
      }elseif(!in_array($ext,$allowed)){
        $message="Format file foto tugas tidak didukung! Hanya JPG, PNG, WebP.";
        $message_type="danger";
      }elseif(!validateImage($_FILES['file_tugas']['tmp_name'])){
        $message="File yang diupload bukan gambar valid! Pastikan mengambil foto langsung dari kamera.";
        $message_type="danger";
      }else{
        $file_tugas='tugas_'.time().'_'.uniqid().'.'.$ext;
        $temp_file=$_FILES['file_tugas']['tmp_name'];
        compressImage($temp_file, $upload_dir.$file_tugas, 60);
      }
    }
    
    // Hanya lanjutkan jika tidak ada error
    if(empty($message)){
    $query="INSERT INTO pjj_tugas (id_siswa,id_mapel,id_guru,tanggal_pengerjaan,foto_mengerjakan,file_tugas,created_by) VALUES ('$id_siswa','$id_mapel','$id_guru','$tanggal_pengerjaan','$foto_mengerjakan','$file_tugas','public')";
      if($conn->query($query)){$message="Data tugas PJJ berhasil disimpan!";$message_type="success";}
      else{$message="Terjadi kesalahan: ".$conn->error;$message_type="danger";}
    } // Tutup if(empty($message))
  }
}
// Fungsi untuk cek apakah tabel sudah ada
function tableExists($conn, $tableName) {
    $result = $conn->query("SHOW TABLES LIKE '$tableName'");
    return $result->num_rows > 0;
}

// Fungsi untuk cek apakah kolom sudah ada
function columnExists($conn, $tableName, $columnName) {
    $result = $conn->query("SHOW COLUMNS FROM $tableName LIKE '$columnName'");
    return $result->num_rows > 0;
}

// Cek apakah perlu install
$needInstall = false;
if(!tableExists($conn, 'pjj_tugas')) {
    $needInstall = true;
} else {
    if(!columnExists($conn, 'pjj_tugas', 'id_mapel') || !columnExists($conn, 'pjj_tugas', 'id_guru')) {
        $needInstall = true;
    }
}

// Jika ada request install
$installSuccess = false;
if(isset($_POST['install'])) {
    // Buat tabel jika belum ada
    if(!tableExists($conn, 'pjj_tugas')) {
        $create_table = "CREATE TABLE pjj_tugas (id INT AUTO_INCREMENT PRIMARY KEY,id_siswa VARCHAR(50) NOT NULL,id_mapel VARCHAR(50) NOT NULL,id_guru VARCHAR(50) NOT NULL,tanggal_pengerjaan DATETIME NOT NULL,foto_mengerjakan VARCHAR(255),file_tugas VARCHAR(255),created_by VARCHAR(50) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)";
        $conn->query($create_table);
    }
    
    // Tambahkan kolom yang diperlukan jika belum ada
    if(!columnExists($conn, 'pjj_tugas', 'id_mapel')) {
        $conn->query("ALTER TABLE pjj_tugas ADD COLUMN id_mapel VARCHAR(50) NOT NULL AFTER id_siswa");
    }
    if(!columnExists($conn, 'pjj_tugas', 'id_guru')) {
        $conn->query("ALTER TABLE pjj_tugas ADD COLUMN id_guru VARCHAR(50) NOT NULL AFTER id_mapel");
    }
    
    $installSuccess = true;
    $needInstall = false;
}

// Jika perlu install, tampilkan halaman install
if($needInstall): ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Install Aplikasi PJJ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">Instalasi Aplikasi PJJ</h4>
                    </div>
                    <div class="card-body">
                        <?php if($installSuccess): ?>
                            <div class="alert alert-success">
                                <strong>Berhasil!</strong> Instalasi selesai. Database sudah siap digunakan.
                            </div>
                            <a href="index.php" class="btn btn-primary w-100">Kembali ke Formulir</a>
                        <?php else: ?>
                            <p class="mb-3">Dibutuhkan instalasi database sebelum menggunakan aplikasi ini. Klik tombol di bawah untuk membuat tabel yang diperlukan:</p>
                            <ul class="mb-3">
                                <li>Tabel <code>pjj_tugas</code> (akan dibuat jika belum ada)</li>
                                <li>Kolom <code>id_mapel</code> (akan ditambahkan jika belum ada)</li>
                            </ul>
                            <form method="POST">
                                <button type="submit" name="install" class="btn btn-success w-100">Install Sekarang</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
<?php exit;
endif;

// Lanjutkan ke halaman utama jika sudah terinstall
// Keep one token per session so forms open in multiple tabs remain valid.
if(empty($_SESSION['pjj_token'])) {
    $_SESSION['pjj_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['pjj_token'];
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no"><title>Form Pengumpulan Tugas PJJ</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.min.css" rel="stylesheet"><style>
* {margin: 0;padding: 0;box-sizing: border-box;}
body {
    background-color: #f5f5f5;
    font-family: 'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    min-height: 100vh;
    padding-bottom: 100px;
}
/* Android App Bar (Material You) */
.app-bar {
    background: linear-gradient(135deg, #6200EE 0%, #7C4DFF 100%);
    color: white;
    padding: 16px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    position: sticky;
    top: 0;
    z-index: 1000;
    display: flex;
    align-items: center;
    gap: 16px;
    height: 56px;
}
.app-bar h1 {
    font-size: 1.25rem;
    font-weight: 500;
    margin: 0;
}
/* Android Card Material Design */
.android-card {
    background: white;
    border-radius: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12), 0 1px 2px rgba(0,0,0,0.24);
    margin: 16px;
    padding: 20px;
}
.card-title {
    font-size: 1.1rem;
    font-weight: 500;
    color: #1D1B20;
    margin-bottom: 4px;
}
.card-subtitle {
    font-size: 0.875rem;
    color: #49454F;
    margin-bottom: 16px;
}
/* Form Inputs Android Style */
.form-control, .form-select {
    border: none;
    border-bottom: 1px solid #79747E;
    border-radius: 4px 4px 0 0;
    background-color: #FAF8F9;
    padding: 12px;
    font-size: 1rem;
    transition: all 0.3s ease;
}
.form-control:focus, .form-select:focus {
    border-bottom: 2px solid #6200EE;
    box-shadow: none;
    background-color: #F3EFF5;
    outline: none;
}
.autocomplete {
    position: relative;
}
.autocomplete-list {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 1100;
    max-height: 240px;
    overflow-y: auto;
    background: white;
    border: 1px solid #ddd;
    border-radius: 0 0 8px 8px;
    box-shadow: 0 4px 8px rgba(0,0,0,0.12);
}
.autocomplete-list[hidden] {
    display: none;
}
.autocomplete-option {
    display: block;
    width: 100%;
    padding: 10px 12px;
    border: 0;
    background: white;
    text-align: left;
}
.autocomplete-option:hover, .autocomplete-option:focus {
    background: #F3EFF5;
    outline: none;
}
.form-label {
    color: #6200EE;
    font-size: 0.875rem;
    font-weight: 500;
    margin-bottom: 4px;
}
.mb-3 {margin-bottom: 28px !important;}
/* Android Floating Action Button */
.fab-submit {
    position: fixed;
    bottom: 24px;
    right: 24px;
    width: 56px;
    height: 56px;
    border-radius: 16px;
    background: linear-gradient(135deg, #6200EE 0%, #7C4DFF 100%);
    color: white;
    border: none;
    box-shadow: 0 3px 5px -1px rgba(0,0,0,0.2), 0 6px 10px 0 rgba(0,0,0,0.14), 0 1px 18px 0 rgba(0,0,0,0.12);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    cursor: pointer;
    transition: all 0.3s ease;
}
.fab-submit:hover {
    background: linear-gradient(135deg, #3700B3 0%, #651FFF 100%);
    transform: scale(1.05);
}
/* Camera Button */
.camera-label {
    background-color: #03DAC6;
    color: #000;
    border: none;
    border-radius: 8px;
    padding: 14px 16px;
    font-weight: 500;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
}
.camera-label:hover {
    background-color: #018786;
}
/* Hide default file input */
input[type="file"] {display: none;}
/* Image Preview */
.preview-image {
    width: 100%;
    border-radius: 8px;
    margin-top: 12px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.12);
    object-fit: cover;
}
/* Alert Style Material */
.alert {
    border-radius: 8px;
    margin: 16px;
    border: none;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
}
.alert-success {
    background-color: #E8F5E9;
    color: #1B5E20;
}
.alert-danger {
    background-color: #FFEBEE;
    color: #B71C1C;
}
/* Mandatory star */
.text-danger {
    color: #B00020 !important;
}
/* Back button in app bar */
.back-btn {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: rgba(255,255,255,0.1);
    cursor: pointer;
    transition: background-color 0.3s;
}
.back-btn:hover {
    background-color: rgba(255,255,255,0.2);
}
</style></head><body>
<!-- Android App Bar -->
<div class="app-bar">
    <div class="back-btn" onclick="history.back()">
        <i class="bi bi-arrow-left"></i>
    </div>
    <h1>Pengumpulan Tugas PJJ</h1>
</div>

<?php if($message):?>
<div class="alert alert-<?=$message_type?>">
    <i class="bi bi-<?=$message_type=='success'?'check-circle':'exclamation-circle'?> fs-4"></i>
    <span><?=$message?></span>
</div>
<?php endif;?>

<!-- Main Form Card -->
<div class="android-card">
    <h2 class="card-title">Formulir Pengiriman Tugas</h2>
    <p class="card-subtitle">Pembelajaran Jarak Jauh - SMKN 1 Cikampek</p>
    
    <form method="POST" enctype="multipart/form-data" id="formPJJ">
        <input type="hidden" name="csrf_token" value="<?=$csrf_token?>">
        <?php
        // Ambil data siswa untuk autocomplete
        $siswa_list = [];
        $siswa_query = $conn->query("SELECT s.id_siswa,s.nama_siswa,k.nama_kelas,j.nama_jurusan FROM tb_siswa s LEFT JOIN tb_kelas k ON s.id_kelas=k.id_kelas LEFT JOIN jurusan j ON k.id_jurusan=j.id_jurusan ORDER BY s.nama_siswa ASC");
        while($siswa = $siswa_query->fetch_assoc()){
          $siswa_list[] = $siswa;
        }
        // Ambil data mapel untuk autocomplete
        $mapel_list = [];
        $mapel_query = $conn->query("SELECT id_mapel,nama_mapel FROM mapel ORDER BY nama_mapel ASC");
        while($mapel = $mapel_query->fetch_assoc()){
          $mapel_list[] = $mapel;
        }
        // Ambil data guru untuk autocomplete
        $guru_list = [];
        $guru_query = $conn->query("SELECT id_guru,nama_guru FROM guru ORDER BY nama_guru ASC");
        while($guru = $guru_query->fetch_assoc()){
          $guru_list[] = $guru;
        }
        ?>
        
        <div class="mb-3">
            <label for="nama_siswa_input" class="form-label">Nama Siswa <span class="text-danger">*</span></label>
            <div class="autocomplete">
                <input type="text" class="form-control" id="nama_siswa_input" autocomplete="off" aria-autocomplete="list" aria-controls="siswa_suggestions" required placeholder="Ketik nama siswa, misalnya Rus...">
                <input type="hidden" id="id_siswa" name="id_siswa">
                <div class="autocomplete-list" id="siswa_suggestions" role="listbox" hidden></div>
            </div>
        </div>
        
        <div class="mb-3">
            <label for="nama_mapel_input" class="form-label">Mata Pelajaran <span class="text-danger">*</span></label>
            <div class="autocomplete">
                <input type="text" class="form-control" id="nama_mapel_input" autocomplete="off" aria-autocomplete="list" aria-controls="mapel_suggestions" required placeholder="Ketik mata pelajaran...">
                <input type="hidden" id="id_mapel" name="id_mapel">
                <div class="autocomplete-list" id="mapel_suggestions" role="listbox" hidden></div>
            </div>
        </div>
        
        <div class="mb-3">
            <label for="nama_guru_input" class="form-label">Nama Guru <span class="text-danger">*</span></label>
            <div class="autocomplete">
                <input type="text" class="form-control" id="nama_guru_input" autocomplete="off" aria-autocomplete="list" aria-controls="guru_suggestions" required placeholder="Ketik minimal 3 huruf nama guru...">
                <input type="hidden" id="id_guru" name="id_guru">
                <div class="autocomplete-list" id="guru_suggestions" role="listbox" hidden></div>
            </div>
        </div>
        
        <div class="mb-3">
            <label class="form-label">Foto Saat Mengerjakan <span class="text-danger">*</span></label>
            <label for="foto_mengerjakan" class="camera-label">
                <i class="bi bi-camera"></i> Buka Kamera
            </label>
            <input type="file" id="foto_mengerjakan" name="foto_mengerjakan" accept="image/*" capture="environment" required onchange="previewImage(this,'preview_mengerjakan')">
            <div id="preview_mengerjakan"></div>
        </div>
        
        <div class="mb-3">
            <label class="form-label">Foto Tugas Selesai <span class="text-danger">*</span></label>
            <label for="file_tugas" class="camera-label">
                <i class="bi bi-camera"></i> Buka Kamera
            </label>
            <input type="file" id="file_tugas" name="file_tugas" accept="image/*" capture="environment" required onchange="previewFile(this,'preview_tugas')">
            <div id="preview_tugas"></div>
        </div>
        
        <!-- FAB Submit Button -->
        <button type="submit" class="fab-submit">
            <i class="bi bi-send"></i>
        </button>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function previewImage(input, previewId) {
    const preview = document.getElementById(previewId);
    preview.innerHTML = '';
    if(input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = document.createElement('img');
            img.src = e.target.result;
            img.className = 'preview-image';
            preview.appendChild(img);
        }
        reader.readAsDataURL(input.files[0]);
    }
}
function previewFile(input, previewId) {
    const preview = document.getElementById(previewId);
    const file = input.files[0];
    if(file) {
        if(file.type.startsWith('image/')) {
            previewImage(input, previewId);
        }
    }
}

const siswaOptions = <?= json_encode($siswa_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '[]' ?>;
const mapelOptions = <?= json_encode($mapel_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '[]' ?>;
const guruOptions = <?= json_encode($guru_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '[]' ?>;

function setupAutocomplete(inputId, valueId, suggestionsId, options, getLabel, getSearchText, emptyMessage) {
    const input = document.getElementById(inputId);
    const valueInput = document.getElementById(valueId);
    const suggestions = document.getElementById(suggestionsId);

    function closeSuggestions() {
        suggestions.hidden = true;
        suggestions.replaceChildren();
    }

    function showSuggestions() {
        const query = input.value.trim().toLocaleLowerCase('id');
        suggestions.replaceChildren();
        if(!query || query.length < 3) { // Minimal 3 karakter untuk menampilkan saran
            suggestions.hidden = true;
            return;
        }

        const matches = options.filter(function(option) {
            return getSearchText(option).trim().toLocaleLowerCase('id').startsWith(query);
        });

        matches.forEach(function(option) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'autocomplete-option';
            button.setAttribute('role', 'option');
            button.textContent = getLabel(option);
            button.addEventListener('mousedown', function(event) {
                event.preventDefault();
            });
            button.addEventListener('click', function() {
                input.value = getLabel(option);
                valueInput.value = option.id_siswa ?? option.id_mapel ?? option.id_guru;
                input.setCustomValidity('');
                closeSuggestions();
            });
            suggestions.appendChild(button);
        });

        if(matches.length === 0) {
            const message = document.createElement('div');
            message.className = 'autocomplete-option text-muted';
            message.textContent = emptyMessage;
            suggestions.appendChild(message);
        }
        suggestions.hidden = false;
    }

    input.addEventListener('input', function() {
        valueInput.value = '';
        input.setCustomValidity('');
        showSuggestions();
    });
    input.addEventListener('focus', showSuggestions);
    input.addEventListener('keydown', function(event) {
        if(event.key === 'ArrowDown' && !suggestions.hidden) {
            const firstOption = suggestions.querySelector('button');
            if(firstOption) {
                event.preventDefault();
                firstOption.focus();
            }
        } else if(event.key === 'Escape') {
            closeSuggestions();
        }
    });
    input.addEventListener('blur', function() {
        window.setTimeout(closeSuggestions, 150);
    });
}

setupAutocomplete(
    'nama_siswa_input',
    'id_siswa',
    'siswa_suggestions',
    siswaOptions,
    function(siswa) {
        return [siswa.nama_siswa, siswa.nama_kelas, siswa.nama_jurusan].filter(Boolean).join(' - ');
    },
    function(siswa) {
        return siswa.nama_siswa;
    },
    'Nama siswa tidak ditemukan.'
);
setupAutocomplete(
    'nama_mapel_input',
    'id_mapel',
    'mapel_suggestions',
    mapelOptions,
    function(mapel) {
        return mapel.nama_mapel;
    },
    function(mapel) {
        return mapel.nama_mapel;
    },
    'Mata pelajaran tidak ditemukan.'
);
setupAutocomplete(
    'nama_guru_input',
    'id_guru',
    'guru_suggestions',
    guruOptions,
    function(guru) {
        return guru.nama_guru;
    },
    function(guru) {
        return guru.nama_guru;
    },
    'Nama guru tidak ditemukan.'
);

document.getElementById('formPJJ').addEventListener('submit', function(event) {
    const requiredSelections = [
        {
            input: document.getElementById('nama_siswa_input'),
            value: document.getElementById('id_siswa'),
            message: 'Pilih nama siswa dari daftar saran.'
        },
        {
            input: document.getElementById('nama_mapel_input'),
            value: document.getElementById('id_mapel'),
            message: 'Pilih mata pelajaran dari daftar saran.'
        },
        {
            input: document.getElementById('nama_guru_input'),
            value: document.getElementById('id_guru'),
            message: 'Pilih nama guru dari daftar saran.'
        }
    ];
    const missingSelection = requiredSelections.find(function(selection) {
        return !selection.value.value;
    });
    if(missingSelection) {
        event.preventDefault();
        missingSelection.input.setCustomValidity(missingSelection.message);
        missingSelection.input.reportValidity();
    }
});
</script>
</body></html><?php $conn->close();?>