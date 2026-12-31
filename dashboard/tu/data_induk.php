<?php
date_default_timezone_set('Asia/Jakarta');
include '../../config/koneksi.php';
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../../includes/siswa_status_helper.php';

tu_require_auth();
tu_ensure_tables($conn);
siswa_status_ensure_columns($conn);

// Proses ubah status Aktif / Tidak Aktif siswa (PRG)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status_siswa'])) {
    $target_id   = (int)($_POST['id_siswa'] ?? 0);
    $new_status  = ((int)($_POST['status_aktif'] ?? 1) === 1) ? 1 : 0;
    $alasan_sel  = trim((string)($_POST['alasan_select'] ?? ''));
    $alasan_lain = trim((string)($_POST['keterangan_nonaktif'] ?? ''));
    $ket_final   = ($new_status === 1) ? null : ($alasan_lain !== '' ? $alasan_lain : ($alasan_sel !== '' ? $alasan_sel : 'Tidak Aktif'));

    if ($target_id > 0) {
        $stUpd = $conn->prepare("UPDATE tb_siswa SET status_aktif = ?, keterangan_nonaktif = ? WHERE id_siswa = ?");
        if ($stUpd) {
            $stUpd->bind_param('isi', $new_status, $ket_final, $target_id);
            if ($stUpd->execute()) {
                $_SESSION['tu_status_flash'] = [
                    'type' => $new_status === 1 ? 'success' : 'warning',
                    'msg'  => $new_status === 1
                        ? 'Status siswa berhasil diaktifkan kembali.'
                        : 'Status siswa diubah menjadi TIDAK AKTIF (' . $ket_final . '). Notifikasi otomatis tampil pada akun guru.',
                ];
            } else {
                $_SESSION['tu_status_flash'] = ['type' => 'danger', 'msg' => 'Gagal memperbarui status siswa: ' . $stUpd->error];
            }
            $stUpd->close();
        }
    }

    $redir_q = array_filter([
        'id_kelas' => (int)($_POST['ret_id_kelas'] ?? 0),
        'foto'     => trim((string)($_POST['ret_foto'] ?? '')),
        'status'   => trim((string)($_POST['ret_status'] ?? '')),
        'cari'     => trim((string)($_POST['ret_cari'] ?? '')),
    ], function ($v) { return $v !== '' && $v !== 0; });
    header('Location: data_induk.php' . (!empty($redir_q) ? ('?' . http_build_query($redir_q)) : ''));
    exit;
}

$tu_flash = $_SESSION['tu_status_flash'] ?? null;
unset($_SESSION['tu_status_flash']);

$filter_kelas  = (int)($_GET['id_kelas'] ?? 0);
$filter_foto   = $_GET['foto'] ?? '';
$filter_status = $_GET['status'] ?? '';
$cari          = trim($_GET['cari'] ?? '');

$kelas_list = [];
if ($rK = @$conn->query("SELECT id_kelas, nama_kelas FROM tb_kelas ORDER BY nama_kelas ASC")) {
    while ($row = $rK->fetch_assoc()) $kelas_list[] = $row;
}

$where = [];
$params = [];
$types = '';
if ($filter_kelas > 0) {
    $where[] = "s.id_kelas = ?";
    $params[] = $filter_kelas;
    $types .= 'i';
}
if ($filter_foto === 'ada') {
    $where[] = "(s.foto_siswa IS NOT NULL AND s.foto_siswa != '')";
} elseif ($filter_foto === 'belum') {
    $where[] = "(s.foto_siswa IS NULL OR s.foto_siswa = '')";
}
if ($filter_status === 'aktif') {
    $where[] = "COALESCE(s.status_aktif, 1) = 1";
} elseif ($filter_status === 'nonaktif') {
    $where[] = "COALESCE(s.status_aktif, 1) = 0";
}
if ($cari !== '') {
    $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
    $like = '%' . $cari . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}
$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$siswa_rows = [];
$stmt = $conn->prepare("
    SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.agama, s.foto_siswa,
           COALESCE(s.status_aktif, 1) AS status_aktif,
           COALESCE(s.keterangan_nonaktif, '') AS keterangan_nonaktif,
           k.nama_kelas, j.nama_jurusan
    FROM tb_siswa s
    LEFT JOIN tb_kelas k ON k.id_kelas = s.id_kelas
    LEFT JOIN jurusan j ON j.id_jurusan = k.id_jurusan
    $whereSql
    ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
    LIMIT 300
");
if ($stmt) {
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) $siswa_rows[] = $row;
    $stmt->close();
}

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="buku_induk_siswa_tu.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['No', 'NIS', 'NISN', 'Nama Siswa', 'Kelas', 'Jurusan', 'Agama', 'Status Foto', 'Status Siswa', 'Keterangan Nonaktif']);
    $n = 1;
    foreach ($siswa_rows as $sr) {
        $isAktifCsv = ((int)($sr['status_aktif'] ?? 1) === 1);
        fputcsv($out, [
            $n++,
            $sr['nis'] ?? '-',
            $sr['nisn'] ?? '-',
            $sr['nama_siswa'],
            $sr['nama_kelas'] ?? '-',
            $sr['nama_jurusan'] ?? '-',
            ucfirst($sr['agama'] ?? '-'),
            !empty($sr['foto_siswa']) ? 'Lengkap' : 'Belum Ada',
            $isAktifCsv ? 'Aktif' : 'Tidak Aktif',
            $isAktifCsv ? '-' : ($sr['keterangan_nonaktif'] ?: '-'),
        ]);
    }
    fclose($out);
    exit;
}

tu_render_layout_start('Buku Induk Siswa', 'data_induk');
?>

<?php if (!empty($tu_flash)): ?>
    <div class="alert alert-<?= tu_h($tu_flash['type'] ?? 'info') ?> alert-dismissible fade show rounded-4 shadow-sm mb-3" role="alert">
        <i class="bi bi-info-circle-fill me-2"></i><?= tu_h($tu_flash['msg'] ?? '') ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="tu-card">
    <div class="tu-card-header">
        <div>
            <h6 class="mb-0 fw-bold"><i class="bi bi-people-fill text-primary me-2"></i>Buku Induk &amp; Kelengkapan Data Siswa</h6>
            <div class="small text-muted">Menampilkan <?= count($siswa_rows) ?> siswa (maks. 300 per pencarian) &bull; Status <strong>Tidak Aktif</strong> akan otomatis memberi notifikasi pada halaman input guru.</div>
        </div>
        <a href="?id_kelas=<?= $filter_kelas ?>&foto=<?= urlencode($filter_foto) ?>&status=<?= urlencode($filter_status) ?>&cari=<?= urlencode($cari) ?>&export=csv" class="btn btn-success btn-sm rounded-pill px-3 fw-semibold">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
        </a>
    </div>

    <div class="p-3 bg-light border-bottom">
        <form method="GET" class="row g-2 align-items-center">
            <div class="col-md-3">
                <select name="id_kelas" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">-- Semua Kelas --</option>
                    <?php foreach ($kelas_list as $k): ?>
                        <option value="<?= (int)$k['id_kelas'] ?>" <?= $filter_kelas === (int)$k['id_kelas'] ? 'selected' : '' ?>>
                            <?= tu_h($k['nama_kelas']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">-- Status (Semua) --</option>
                    <option value="aktif" <?= $filter_status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= $filter_status === 'nonaktif' ? 'selected' : '' ?>>Tidak Aktif</option>
                </select>
            </div>
            <div class="col-md-2">
                <select name="foto" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">-- Foto (Semua) --</option>
                    <option value="ada" <?= $filter_foto === 'ada' ? 'selected' : '' ?>>Sudah Ada Foto</option>
                    <option value="belum" <?= $filter_foto === 'belum' ? 'selected' : '' ?>>Belum Ada Foto</option>
                </select>
            </div>
            <div class="col-md-3">
                <input type="search" name="cari" class="form-control form-control-sm" value="<?= tu_h($cari) ?>" placeholder="Cari nama, NIS, atau NISN...">
            </div>
            <div class="col-md-2 d-grid">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold">Filter</button>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table tu-table mb-0 align-middle">
            <thead>
                <tr>
                    <th style="width:50px">No</th>
                    <th>NIS / NISN</th>
                    <th>Nama Siswa</th>
                    <th>Kelas &amp; Jurusan</th>
                    <th class="text-center">Status Siswa</th>
                    <th class="text-center">Status Foto</th>
                    <th class="text-end text-nowrap" style="min-width: 215px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($siswa_rows)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data siswa yang cocok.</td></tr>
            <?php else: ?>
                <?php $no = 1; foreach ($siswa_rows as $s):
                    $isAktif = ((int)($s['status_aktif'] ?? 1) === 1);
                    $ketNon  = trim((string)($s['keterangan_nonaktif'] ?? ''));
                ?>
                <tr class="<?= $isAktif ? '' : 'table-danger bg-opacity-10' ?>">
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="small">
                        <div class="fw-semibold"><?= tu_h($s['nis'] ?? '-') ?></div>
                        <div class="text-muted"><?= tu_h($s['nisn'] ?? '-') ?></div>
                    </td>
                    <td class="fw-semibold">
                        <?= tu_h($s['nama_siswa']) ?>
                        <?php if (!$isAktif && $ketNon !== ''): ?>
                            <div class="small text-danger fw-normal"><i class="bi bi-info-circle me-1"></i><?= tu_h($ketNon) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <span class="badge bg-secondary-subtle text-dark border rounded-pill"><?= tu_h($s['nama_kelas'] ?? '-') ?></span>
                        <div class="text-muted mt-1"><?= tu_h($s['nama_jurusan'] ?? '-') ?></div>
                    </td>
                    <td class="text-center">
                        <?php if ($isAktif): ?>
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3">Aktif</span>
                        <?php else: ?>
                            <span class="badge bg-danger text-white rounded-pill px-3">Tidak Aktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if (!empty($s['foto_siswa'])): ?>
                            <span class="badge bg-success-subtle text-success rounded-pill px-3">Lengkap</span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill px-3">Belum Ada</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                            <a href="detail_siswa.php?id=<?= (int)$s['id_siswa'] ?>" class="btn btn-outline-primary btn-sm rounded-pill px-2 text-nowrap">
                                <i class="bi bi-eye me-1"></i>Detail
                            </a>
                            <?php if ($isAktif): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm rounded-pill px-2 text-nowrap"
                                    data-id="<?= (int)$s['id_siswa'] ?>"
                                    data-nama="<?= htmlspecialchars($s['nama_siswa'], ENT_QUOTES, 'UTF-8') ?>"
                                    onclick="bukaModalNonaktif(this)">
                                    <i class="bi bi-person-slash me-1"></i>Nonaktifkan
                                </button>
                            <?php else: ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Aktifkan kembali siswa <?= htmlspecialchars(addslashes($s['nama_siswa']), ENT_QUOTES, 'UTF-8') ?>?')">
                                    <input type="hidden" name="toggle_status_siswa" value="1">
                                    <input type="hidden" name="id_siswa" value="<?= (int)$s['id_siswa'] ?>">
                                    <input type="hidden" name="status_aktif" value="1">
                                    <input type="hidden" name="ret_id_kelas" value="<?= $filter_kelas ?>">
                                    <input type="hidden" name="ret_foto" value="<?= tu_h($filter_foto) ?>">
                                    <input type="hidden" name="ret_status" value="<?= tu_h($filter_status) ?>">
                                    <input type="hidden" name="ret_cari" value="<?= tu_h($cari) ?>">
                                    <button type="submit" class="btn btn-success btn-sm rounded-pill px-2 text-nowrap">
                                        <i class="bi bi-person-check me-1"></i>Aktifkan
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Nonaktifkan Siswa -->
<div class="modal fade" id="modalNonaktifSiswa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-slash me-2"></i>Nonaktifkan Siswa</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="toggle_status_siswa" value="1">
                <input type="hidden" name="id_siswa" id="nonaktif_id_siswa" value="0">
                <input type="hidden" name="status_aktif" value="0">
                <input type="hidden" name="ret_id_kelas" value="<?= $filter_kelas ?>">
                <input type="hidden" name="ret_foto" value="<?= tu_h($filter_foto) ?>">
                <input type="hidden" name="ret_status" value="<?= tu_h($filter_status) ?>">
                <input type="hidden" name="ret_cari" value="<?= tu_h($cari) ?>">
                <div class="modal-body p-4">
                    <p class="small text-muted mb-3">
                        Siswa <strong class="text-dark" id="nonaktif_nama_siswa">-</strong> akan ditandai <strong>Tidak Aktif</strong>. Data nilai/absensi lama tetap aman, dan semua guru akan melihat notifikasi peringatan saat mengisi nilai atau presensi kelasnya.
                    </p>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Alasan Nonaktif</label>
                        <select name="alasan_select" id="nonaktif_alasan_select" class="form-select form-select-sm">
                            <option value="Pindah Sekolah">Pindah Sekolah</option>
                            <option value="Mengundurkan Diri">Mengundurkan Diri</option>
                            <option value="Dikeluarkan / DO">Dikeluarkan / DO</option>
                            <option value="Meninggal Dunia">Meninggal Dunia</option>
                            <option value="Lulus">Lulus</option>
                            <option value="Lainnya">Lainnya (tulis di bawah)</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Keterangan Tambahan (Opsional)</label>
                        <input type="text" name="keterangan_nonaktif" id="nonaktif_ket_input" class="form-control form-control-sm" placeholder="Contoh: Pindah ke SMKN 2 Karawang per Okt 2026">
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger btn-sm rounded-pill px-4 fw-bold">
                        <i class="bi bi-person-slash me-1"></i>Nonaktifkan Siswa
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function bukaModalNonaktif(btn) {
    document.getElementById('nonaktif_id_siswa').value = btn.dataset.id || '0';
    document.getElementById('nonaktif_nama_siswa').textContent = btn.dataset.nama || '-';
    document.getElementById('nonaktif_alasan_select').value = 'Pindah Sekolah';
    document.getElementById('nonaktif_ket_input').value = '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalNonaktifSiswa')).show();
}
</script>

<?php tu_render_layout_end(); ?>
