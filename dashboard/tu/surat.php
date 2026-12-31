<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';

tu_require_auth();
tu_ensure_tables($conn);

$flash = '';
$flash_type = 'success';
$user_id = (int)($_SESSION['id_user'] ?? $_SESSION['id'] ?? 0);

// Handle POST: simpan surat layanan siswa, agenda surat masuk/keluar, atau hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simpan_layanan') {
        $jenis_surat   = trim($_POST['jenis_surat'] ?? 'Surat Keterangan Aktif Siswa');
        $nomor_surat   = trim($_POST['nomor_surat'] ?? '');
        $tanggal_surat = trim($_POST['tanggal_surat'] ?? date('Y-m-d'));
        $id_siswa      = (int)($_POST['id_siswa'] ?? 0);
        $perihal       = trim($_POST['perihal'] ?? '');
        $keterangan    = trim($_POST['keterangan'] ?? '');

        if ($nomor_surat === '') {
            $nomor_surat = tu_generate_nomor_surat($conn);
        }

        if ($id_siswa <= 0) {
            $flash = 'Pilih siswa terlebih dahulu.';
            $flash_type = 'danger';
        } else {
            // Ambil nama siswa untuk kolom tujuan_asal
            $stS = $conn->prepare("SELECT nama_siswa FROM tb_siswa WHERE id_siswa = ? LIMIT 1");
            $stS->bind_param('i', $id_siswa);
            $stS->execute();
            $sRow = $stS->get_result()->fetch_assoc();
            $stS->close();
            $tujuan = $sRow['nama_siswa'] ?? ('Siswa #' . $id_siswa);
            if ($perihal === '') $perihal = $jenis_surat;

            $ins = $conn->prepare("
                INSERT INTO tu_surat (jenis_agenda, jenis_surat, nomor_surat, tanggal_surat, tujuan_asal, perihal, id_siswa, keterangan, created_by)
                VALUES ('layanan_siswa', ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param('sssssisi', $jenis_surat, $nomor_surat, $tanggal_surat, $tujuan, $perihal, $id_siswa, $keterangan, $user_id);
            if ($ins->execute()) {
                $newId = (int)$conn->insert_id;
                $flash = 'Surat layanan siswa berhasil disimpan (No: ' . $nomor_surat . '). <a href="cetak_surat.php?id=' . $newId . '" target="_blank" class="alert-link fw-bold">Klik di sini untuk Cetak Surat &rarr;</a>';
            } else {
                $flash = 'Gagal menyimpan surat: ' . $ins->error;
                $flash_type = 'danger';
            }
            $ins->close();
        }
    } elseif ($aksi === 'simpan_agenda') {
        $jenis_agenda  = ($_POST['jenis_agenda'] ?? 'keluar') === 'masuk' ? 'masuk' : 'keluar';
        $jenis_surat   = ($jenis_agenda === 'masuk') ? 'Surat Masuk' : 'Surat Keluar';
        $nomor_surat   = trim($_POST['nomor_surat'] ?? '');
        $tanggal_surat = trim($_POST['tanggal_surat'] ?? date('Y-m-d'));
        $tujuan_asal   = trim($_POST['tujuan_asal'] ?? '');
        $perihal       = trim($_POST['perihal'] ?? '');
        $keterangan    = trim($_POST['keterangan'] ?? '');

        if ($nomor_surat === '' || $tujuan_asal === '' || $perihal === '') {
            $flash = 'Nomor surat, Asal/Tujuan, dan Perihal wajib diisi.';
            $flash_type = 'danger';
        } else {
            $ins = $conn->prepare("
                INSERT INTO tu_surat (jenis_agenda, jenis_surat, nomor_surat, tanggal_surat, tujuan_asal, perihal, id_siswa, keterangan, created_by)
                VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?)
            ");
            $ins->bind_param('sssssssi', $jenis_agenda, $jenis_surat, $nomor_surat, $tanggal_surat, $tujuan_asal, $perihal, $keterangan, $user_id);
            if ($ins->execute()) {
                $flash = 'Agenda ' . $jenis_surat . ' berhasil dicatat.';
            } else {
                $flash = 'Gagal menyimpan agenda: ' . $ins->error;
                $flash_type = 'danger';
            }
            $ins->close();
        }
    } elseif ($aksi === 'hapus') {
        $id_surat = (int)($_POST['id_surat'] ?? 0);
        if ($id_surat > 0) {
            $del = $conn->prepare("DELETE FROM tu_surat WHERE id_surat = ?");
            $del->bind_param('i', $id_surat);
            if ($del->execute()) {
                $flash = 'Data surat berhasil dihapus dari arsip.';
            }
            $del->close();
        }
    } elseif ($aksi === 'tambah_jenis_surat') {
        $nama_jenis   = trim($_POST['nama_jenis'] ?? '');
        $kode_nomor   = trim($_POST['kode_nomor'] ?? '421.5');
        $template_isi = trim($_POST['template_isi'] ?? '');
        if ($kode_nomor === '') $kode_nomor = '421.5';

        if ($nama_jenis === '') {
            $flash = 'Nama jenis surat wajib diisi.';
            $flash_type = 'danger';
        } else {
            $insJ = $conn->prepare("INSERT INTO tu_jenis_surat (nama_jenis, kode_nomor, template_isi) VALUES (?, ?, ?)");
            if ($insJ) {
                $insJ->bind_param('sss', $nama_jenis, $kode_nomor, $template_isi);
                if ($insJ->execute()) {
                    $flash = 'Jenis surat <strong>' . tu_h($nama_jenis) . '</strong> berhasil ditambahkan.';
                } else {
                    $flash = 'Jenis surat tersebut sudah ada atau gagal disimpan.';
                    $flash_type = 'warning';
                }
                $insJ->close();
            }
        }
    } elseif ($aksi === 'hapus_jenis_surat') {
        $id_jenis = (int)($_POST['id_jenis'] ?? 0);
        if ($id_jenis > 0) {
            $delJ = $conn->prepare("DELETE FROM tu_jenis_surat WHERE id_jenis = ?");
            $delJ->bind_param('i', $id_jenis);
            if ($delJ->execute()) {
                $flash = 'Jenis surat berhasil dihapus dari daftar.';
            }
            $delJ->close();
        }
    }
}

// Ambil daftar jenis surat dinamis
$jenis_surat_list = [];
if ($rJs = @$conn->query("SELECT * FROM tu_jenis_surat ORDER BY id_jenis ASC")) {
    while ($rj = $rJs->fetch_assoc()) {
        $jenis_surat_list[] = $rj;
    }
}

$filter_agenda = $_GET['agenda'] ?? '';
$cari = trim($_GET['cari'] ?? '');

// Ambil daftar siswa untuk dropdown pencarian layanan surat
$siswa_list = [];
if ($rS = @$conn->query("
    SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
")) {
    while ($row = $rS->fetch_assoc()) {
        $siswa_list[] = $row;
    }
}

// Ambil arsip surat
$where = [];
$params = [];
$types = '';
if (in_array($filter_agenda, ['layanan_siswa', 'keluar', 'masuk'], true)) {
    $where[] = "ts.jenis_agenda = ?";
    $params[] = $filter_agenda;
    $types .= 's';
}
if ($cari !== '') {
    $where[] = "(ts.nomor_surat LIKE ? OR ts.perihal LIKE ? OR ts.tujuan_asal LIKE ? OR s.nama_siswa LIKE ?)";
    $like = '%' . $cari . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}
$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$surat_list = [];
$stList = $conn->prepare("
    SELECT ts.*, s.nama_siswa, s.nis, k.nama_kelas
    FROM tu_surat ts
    LEFT JOIN tb_siswa s ON s.id_siswa = ts.id_siswa
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    $whereSql
    ORDER BY ts.tanggal_surat DESC, ts.id_surat DESC
    LIMIT 200
");
if ($stList) {
    if ($types !== '') {
        $stList->bind_param($types, ...$params);
    }
    $stList->execute();
    $resL = $stList->get_result();
    while ($row = $resL->fetch_assoc()) {
        $surat_list[] = $row;
    }
    $stList->close();
}

$autoNomor = tu_generate_nomor_surat($conn);
$extraHead = '<link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">';
tu_render_layout_start('Persuratan & Arsip TU', 'surat', $extraHead);
?>

<?php if ($flash !== ''): ?>
    <div class="alert alert-<?= $flash_type ?> alert-dismissible fade show rounded-3 border-0 shadow-sm">
        <?= $flash ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Form Buat Surat Layanan Siswa -->
    <div class="col-lg-6">
        <div class="tu-card h-100">
            <div class="tu-card-header">
                <h6 class="mb-0 fw-bold"><i class="bi bi-file-earmark-text-fill text-primary me-2"></i>Buat Surat Keterangan Siswa (Siap Cetak)</h6>
            </div>
            <div class="p-4">
                <form method="POST" class="row g-3">
                    <input type="hidden" name="aksi" value="simpan_layanan">
                    <div class="col-md-7">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-semibold mb-0" for="selectJenisSurat">Jenis Surat</label>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" data-bs-toggle="modal" data-bs-target="#modalJenisSurat">
                                <i class="bi bi-plus-circle me-1"></i>Kelola / Tambah Jenis
                            </button>
                        </div>
                        <select name="jenis_surat" id="selectJenisSurat" class="form-select" required>
                            <?php foreach ($jenis_surat_list as $js): ?>
                                <option value="<?= tu_h($js['nama_jenis']) ?>" data-kode="<?= tu_h($js['kode_nomor']) ?>">
                                    <?= tu_h($js['nama_jenis']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Tanggal Surat</label>
                        <input type="date" name="tanggal_surat" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Nomor Surat (Otomatis)</label>
                        <input type="text" name="nomor_surat" id="inputNomorSurat" class="form-control" value="<?= tu_h($autoNomor) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Pilih Siswa</label>
                        <select name="id_siswa" id="selectSiswaSurat" class="form-select" required>
                            <option value="">-- Ketik nama / NIS siswa --</option>
                            <?php foreach ($siswa_list as $sw): ?>
                                <option value="<?= (int)$sw['id_siswa'] ?>">
                                    <?= tu_h($sw['nama_siswa']) ?> — <?= tu_h($sw['nama_kelas'] ?? '-') ?> (<?= tu_h($sw['nis'] ?? '-') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Keperluan / Perihal</label>
                        <input type="text" name="perihal" class="form-control" placeholder="Contoh: Pengurusan PIP / Beasiswa / Administrasi Kependudukan">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Catatan Tambahan (Opsional)</label>
                        <textarea name="keterangan" rows="2" class="form-control" placeholder="Keterangan tambahan yang ingin dicantumkan di surat..."></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary fw-semibold w-100 rounded-3">
                            <i class="bi bi-save me-1"></i> Simpan &amp; Siapkan Cetak Surat
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Form Agenda Surat Masuk / Keluar -->
    <div class="col-lg-6">
        <div class="tu-card h-100">
            <div class="tu-card-header">
                <h6 class="mb-0 fw-bold"><i class="bi bi-journal-bookmark-fill text-success me-2"></i>Catat Agenda Surat Masuk / Keluar</h6>
            </div>
            <div class="p-4">
                <form method="POST" class="row g-3">
                    <input type="hidden" name="aksi" value="simpan_agenda">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Jenis Agenda</label>
                        <select name="jenis_agenda" class="form-select" required>
                            <option value="masuk">Surat Masuk</option>
                            <option value="keluar">Surat Keluar (Umum)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tanggal Surat</label>
                        <input type="date" name="tanggal_surat" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Nomor Surat</label>
                        <input type="text" name="nomor_surat" class="form-control" placeholder="Contoh: 005/123/Disdik/2026" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Asal Surat / Tujuan Instansi</label>
                        <input type="text" name="tujuan_asal" class="form-control" placeholder="Contoh: Dinas Pendidikan Provinsi Jawa Barat / PT ..." required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Perihal</label>
                        <input type="text" name="perihal" class="form-control" placeholder="Perihal surat..." required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Disposisi / Keterangan</label>
                        <textarea name="keterangan" rows="2" class="form-control" placeholder="Catatan disposisi atau lokasi map arsip..."></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-success fw-semibold w-100 rounded-3">
                            <i class="bi bi-plus-circle me-1"></i> Simpan ke Buku Agenda
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Daftar Arsip Surat -->
<div class="tu-card">
    <div class="tu-card-header">
        <h6 class="mb-0 fw-bold"><i class="bi bi-archive-fill text-primary me-2"></i>Buku Agenda &amp; Arsip Surat (<?= count($surat_list) ?>)</h6>
        <form method="GET" class="d-flex flex-wrap gap-2">
            <select name="agenda" class="form-select form-select-sm rounded-pill px-3" style="width:auto;" onchange="this.form.submit()">
                <option value="">Semua Jenis</option>
                <option value="layanan_siswa" <?= $filter_agenda === 'layanan_siswa' ? 'selected' : '' ?>>Layanan Siswa</option>
                <option value="keluar" <?= $filter_agenda === 'keluar' ? 'selected' : '' ?>>Surat Keluar</option>
                <option value="masuk" <?= $filter_agenda === 'masuk' ? 'selected' : '' ?>>Surat Masuk</option>
            </select>
            <input type="search" name="cari" class="form-control form-control-sm rounded-pill px-3" style="width:220px;" value="<?= tu_h($cari) ?>" placeholder="Cari nomor / perihal / nama...">
            <button type="submit" class="btn btn-primary btn-sm rounded-pill px-3">Cari</button>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table tu-table mb-0">
            <thead>
                <tr>
                    <th style="width:50px">No</th>
                    <th>Tanggal</th>
                    <th>Jenis</th>
                    <th>Nomor Surat</th>
                    <th>Siswa / Instansi</th>
                    <th>Perihal</th>
                    <th class="text-end" style="width:130px">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($surat_list)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada arsip surat.</td></tr>
            <?php else: ?>
                <?php $no = 1; foreach ($surat_list as $sr):
                    $badge = $sr['jenis_agenda'] === 'layanan_siswa'
                        ? '<span class="badge bg-primary-subtle text-primary rounded-pill">Layanan Siswa</span>'
                        : ($sr['jenis_agenda'] === 'masuk'
                            ? '<span class="badge bg-info-subtle text-info-emphasis rounded-pill">Masuk</span>'
                            : '<span class="badge bg-success-subtle text-success rounded-pill">Keluar</span>');
                ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="text-nowrap small"><?= date('d/m/Y', strtotime($sr['tanggal_surat'])) ?></td>
                    <td><?= $badge ?></td>
                    <td class="fw-semibold small"><?= tu_h($sr['nomor_surat']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= tu_h($sr['nama_siswa'] ?: $sr['tujuan_asal']) ?></div>
                        <?php if (!empty($sr['nama_kelas'])): ?>
                            <div class="small text-muted"><?= tu_h($sr['nama_kelas']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <div><?= tu_h($sr['perihal']) ?></div>
                        <?php if (!empty($sr['keterangan'])): ?>
                            <div class="text-muted"><?= tu_h($sr['keterangan']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($sr['jenis_agenda'] === 'layanan_siswa'): ?>
                            <a href="cetak_surat.php?id=<?= (int)$sr['id_surat'] ?>" target="_blank" class="btn btn-success btn-sm" title="Cetak Surat"><i class="bi bi-printer"></i></a>
                        <?php endif; ?>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Hapus surat ini dari arsip?')">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_surat" value="<?= (int)$sr['id_surat'] ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Kelola / Tambah Jenis Surat Dinamis -->
<div class="modal fade" id="modalJenisSurat" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <div class="modal-header bg-primary text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-tags-fill me-2"></i>Kelola Jenis Surat Keterangan Siswa</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4">
                <form method="POST" class="row g-2 mb-4 p-3 rounded-3 bg-light border">
                    <input type="hidden" name="aksi" value="tambah_jenis_surat">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold mb-1">Nama Jenis Surat Baru <span class="text-danger">*</span></label>
                        <input type="text" name="nama_jenis" class="form-control form-control-sm" placeholder="Contoh: Surat Keterangan Lulus / Surat Dispensasi Lomba" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold mb-1">Kode Klasifikasi Nomor</label>
                        <input type="text" name="kode_nomor" class="form-control form-control-sm" value="421.5" placeholder="421.5">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold mb-1">Template Paragraf Isi Surat (Opsional)</label>
                        <textarea name="template_isi" rows="2" class="form-control form-control-sm" placeholder="Contoh: Adalah benar peserta didik aktif SMK Negeri 1 Cikampek Tahun Pelajaran {tahun_ajaran} yang diberikan dispensasi mengikuti kegiatan..."></textarea>
                        <div class="form-text small">Placeholder otomatis: <code>{tahun_ajaran}</code>, <code>{nama_siswa}</code>, <code>{kelas}</code>, <code>{jurusan}</code>, <code>{poin}</code></div>
                    </div>
                    <div class="col-12 text-end mt-2">
                        <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 fw-semibold">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Jenis Surat
                        </button>
                    </div>
                </form>

                <div class="small fw-bold text-secondary mb-2">Daftar Jenis Surat Tersimpan (<?= count($jenis_surat_list) ?>):</div>
                <div class="table-responsive border rounded-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Jenis Surat</th>
                                <th style="width:90px">Kode</th>
                                <th class="text-end" style="width:80px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($jenis_surat_list as $js): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold small"><?= tu_h($js['nama_jenis']) ?></div>
                                    <?php if (!empty($js['template_isi'])): ?>
                                        <div class="text-muted" style="font-size:11px;"><?= tu_h(mb_substr($js['template_isi'], 0, 110)) ?>...</div>
                                    <?php endif; ?>
                                </td>
                                <td><code><?= tu_h($js['kode_nomor']) ?></code></td>
                                <td class="text-end">
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus jenis surat ini?')">
                                        <input type="hidden" name="aksi" value="hapus_jenis_surat">
                                        <input type="hidden" name="id_jenis" value="<?= (int)$js['id_jenis'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
if (document.getElementById('selectSiswaSurat')) {
    new TomSelect('#selectSiswaSurat', {
        create: false,
        sortField: { field: 'text', direction: 'asc' },
        placeholder: 'Ketik nama atau NIS siswa...'
    });
}
const selJenis = document.getElementById('selectJenisSurat');
const inpNomor = document.getElementById('inputNomorSurat');
if (selJenis && inpNomor) {
    selJenis.addEventListener('change', function () {
        const opt = this.options[this.selectedIndex];
        const kode = opt ? opt.getAttribute('data-kode') : '';
        if (kode && inpNomor.value.includes('/')) {
            const parts = inpNomor.value.split('/');
            parts[0] = kode;
            inpNomor.value = parts.join('/');
        }
    });
}
</script>
HTML;
tu_render_layout_end($extraScripts);
