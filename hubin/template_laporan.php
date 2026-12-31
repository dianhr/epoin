<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../includes/pkl_monitoring_db.php';
require_once __DIR__ . '/../includes/pkl_plagiarisme_helper.php';

hubin_require_auth();
pkl_monitoring_ensure_tables($conn);

if (empty($_SESSION['csrf_hubin_tpl'])) {
    $_SESSION['csrf_hubin_tpl'] = bin2hex(random_bytes(16));
}
$csrf_tpl = $_SESSION['csrf_hubin_tpl'];

$flash_msg = $_SESSION['hubin_tpl_msg'] ?? '';
$flash_type = $_SESSION['hubin_tpl_type'] ?? 'success';
unset($_SESSION['hubin_tpl_msg'], $_SESSION['hubin_tpl_type']);

$uploadedBy = trim((string)($_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Hubin'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf_tpl, $postedCsrf)) {
        $_SESSION['hubin_tpl_msg'] = 'Token keamanan tidak valid. Silakan ulangi.';
        $_SESSION['hubin_tpl_type'] = 'danger';
        header('Location: template_laporan.php');
        exit;
    }

    $act = (string)$_POST['action'];

    if ($act === 'upload_template') {
        $nama = trim((string)($_POST['nama_template'] ?? ''));
        $keterangan = trim((string)($_POST['keterangan'] ?? ''));
        $bagianRaw = trim((string)($_POST['bagian_wajib'] ?? ''));
        $bagianLines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $bagianRaw))));
        if (empty($bagianLines)) {
            $bagianLines = pkl_default_bagian_wajib();
        }
        $bagianStored = implode("\n", $bagianLines);

        if ($nama === '') {
            $_SESSION['hubin_tpl_msg'] = 'Nama template wajib diisi.';
            $_SESSION['hubin_tpl_type'] = 'danger';
        } elseif (empty($_FILES['file_template']) || empty($_FILES['file_template']['tmp_name'])) {
            $_SESSION['hubin_tpl_msg'] = 'Silakan pilih file template (DOCX / PDF / DOC).';
            $_SESSION['hubin_tpl_type'] = 'danger';
        } else {
            $saved = pkl_save_template_file($_FILES['file_template']);
            if (empty($saved['ok'])) {
                $_SESSION['hubin_tpl_msg'] = $saved['message'] ?? 'Gagal mengunggah template.';
                $_SESSION['hubin_tpl_type'] = 'danger';
            } else {
                // Nonaktifkan template sebelumnya agar hanya 1 yang aktif
                @$conn->query("UPDATE pkl_template_laporan SET is_active = 0");
                $stIns = $conn->prepare("
                    INSERT INTO pkl_template_laporan (nama_template, file_path, file_name, file_size, file_ext, bagian_wajib, keterangan, is_active, uploaded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
                ");
                if ($stIns) {
                    $stIns->bind_param(
                        'sssissss',
                        $nama,
                        $saved['rel_path'],
                        $saved['file_name'],
                        $saved['file_size'],
                        $saved['file_ext'],
                        $bagianStored,
                        $keterangan,
                        $uploadedBy
                    );
                    if ($stIns->execute()) {
                        $_SESSION['hubin_tpl_msg'] = 'Template Laporan PKL resmi berhasil diunggah dan diaktifkan untuk siswa serta pengecekan plagiarisme.';
                        $_SESSION['hubin_tpl_type'] = 'success';
                    } else {
                        $_SESSION['hubin_tpl_msg'] = 'Gagal menyimpan template: ' . $stIns->error;
                        $_SESSION['hubin_tpl_type'] = 'danger';
                    }
                    $stIns->close();
                }
            }
        }
        header('Location: template_laporan.php');
        exit;
    }

    if ($act === 'update_bagian_wajib') {
        $idTpl = (int)($_POST['id_template'] ?? 0);
        $bagianRaw = trim((string)($_POST['bagian_wajib'] ?? ''));
        $bagianLines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $bagianRaw))));
        if ($idTpl > 0 && !empty($bagianLines)) {
            $bagianStored = implode("\n", $bagianLines);
            if ($stU = $conn->prepare("UPDATE pkl_template_laporan SET bagian_wajib = ? WHERE id_template = ?")) {
                $stU->bind_param('si', $bagianStored, $idTpl);
                if ($stU->execute()) {
                    $_SESSION['hubin_tpl_msg'] = 'Daftar bagian wajib template berhasil diperbarui.';
                    $_SESSION['hubin_tpl_type'] = 'success';
                }
                $stU->close();
            }
        }
        header('Location: template_laporan.php');
        exit;
    }

    if ($act === 'aktifkan_template') {
        $idTpl = (int)($_POST['id_template'] ?? 0);
        if ($idTpl > 0) {
            @$conn->query("UPDATE pkl_template_laporan SET is_active = 0");
            if ($stA = $conn->prepare("UPDATE pkl_template_laporan SET is_active = 1 WHERE id_template = ?")) {
                $stA->bind_param('i', $idTpl);
                $stA->execute();
                $stA->close();
                $_SESSION['hubin_tpl_msg'] = 'Template terpilih berhasil diaktifkan.';
                $_SESSION['hubin_tpl_type'] = 'success';
            }
        }
        header('Location: template_laporan.php');
        exit;
    }

    if ($act === 'hapus_template') {
        $idTpl = (int)($_POST['id_template'] ?? 0);
        if ($idTpl > 0) {
            if ($stC = $conn->prepare("SELECT file_path FROM pkl_template_laporan WHERE id_template = ? LIMIT 1")) {
                $stC->bind_param('i', $idTpl);
                $stC->execute();
                $rDel = $stC->get_result()->fetch_assoc();
                $stC->close();
                if ($rDel) {
                    if ($stD = $conn->prepare("DELETE FROM pkl_template_laporan WHERE id_template = ?")) {
                        $stD->bind_param('i', $idTpl);
                        if ($stD->execute()) {
                            $absF = dirname(__DIR__) . '/' . ltrim((string)$rDel['file_path'], '/');
                            if (is_file($absF)) @unlink($absF);
                            $_SESSION['hubin_tpl_msg'] = 'Template berhasil dihapus.';
                            $_SESSION['hubin_tpl_type'] = 'success';
                        }
                        $stD->close();
                    }
                }
            }
        }
        header('Location: template_laporan.php');
        exit;
    }
}

$activeTpl = pkl_get_active_template($conn);
$allTemplates = [];
if ($rAll = @$conn->query("SELECT * FROM pkl_template_laporan ORDER BY is_active DESC, id_template DESC")) {
    while ($row = $rAll->fetch_assoc()) {
        $allTemplates[] = $row;
    }
}

// Cek keterbacaan teks template aktif (untuk memastikan whitelisting berjalan optimal)
$tplWordCount = 0;
$tplPhraseCount = 0;
if ($activeTpl) {
    $absTpl = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim((string)$activeTpl['file_path'], '/\\'));
    if (is_file($absTpl)) {
        $tplTxt = pkl_extract_text_from_file($absTpl, (string)$activeTpl['file_ext']);
        $tplWords = pkl_normalize_words($tplTxt);
        $tplWordCount = count($tplWords);
        $tplPhraseCount = count(pkl_build_shingles($tplWords, 5));
    }
}

$defaultBagianText = implode("\n", pkl_default_bagian_wajib());

hubin_render_layout_start('Template Laporan PKL Resmi Sekolah', 'template_laporan.php');
?>
<div class="hubin-hero mb-4">
    <div class="hubin-hero-inner d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="pw-eyebrow"><i class="bi bi-file-earmark-richtext-fill"></i> Standarisasi Format Laporan PKL</div>
            <h3 class="fw-bold mb-1">Template Laporan PKL Resmi Sekolah</h3>
            <div class="small opacity-75">
                Unggah template resmi sekolah agar format laporan siswa seragam. Template aktif otomatis muncul untuk diunduh siswa, digunakan sebagai acuan cek kelengkapan struktur, dan dikecualikan dari skor plagiarisme antar siswa.
            </div>
        </div>
    </div>
</div>

<?php if ($flash_msg !== ''): ?>
    <div class="alert alert-<?= hubin_h($flash_type) ?> alert-dismissible fade show mb-3" role="alert">
        <i class="bi bi-info-circle-fill me-2"></i><?= hubin_h($flash_msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Kolom Kiri: Form Upload Template Baru -->
    <div class="col-lg-5">
        <div class="hubin-card p-3 p-md-4 h-100">
            <h5 class="fw-bold mb-3 text-dark">
                <i class="bi bi-cloud-arrow-up-fill text-success me-2"></i>Unggah Template Baru
            </h5>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= hubin_h($csrf_tpl) ?>">
                <input type="hidden" name="action" value="upload_template">

                <div class="mb-3">
                    <label for="nama_template" class="form-label small fw-bold">Nama Template <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="nama_template" name="nama_template" required maxlength="200"
                           placeholder="Contoh: Template Resmi Laporan PKL TP <?= date('Y') ?>/<?= date('Y') + 1 ?>">
                </div>

                <div class="mb-3">
                    <label for="file_template" class="form-label small fw-bold">File Template (DOCX / PDF / DOC, maks. 15 MB) <span class="text-danger">*</span></label>
                    <input type="file" class="form-control form-control-sm" id="file_template" name="file_template" accept=".docx,.pdf,.doc" required>
                    <div class="form-text">Disarankan format <strong>DOCX</strong> agar siswa dapat langsung mengedit dan teks template terbaca optimal.</div>
                </div>

                <div class="mb-3">
                    <label for="bagian_wajib" class="form-label small fw-bold">Daftar Bagian / Bab Wajib (1 baris = 1 bagian)</label>
                    <textarea class="form-control form-control-sm font-monospace" id="bagian_wajib" name="bagian_wajib" rows="7"><?= hubin_h($defaultBagianText) ?></textarea>
                    <div class="form-text">Digunakan oleh tombol <strong>Cek Plagiarisme</strong> guru untuk mengecek kesesuaian format laporan siswa.</div>
                </div>

                <div class="mb-3">
                    <label for="keterangan" class="form-label small fw-bold">Keterangan / Petunjuk untuk Siswa (Opsional)</label>
                    <textarea class="form-control form-control-sm" id="keterangan" name="keterangan" rows="2" placeholder="Contoh: Gunakan font Times New Roman 12pt, spasi 1.5, margin 4-3-3-3 cm."></textarea>
                </div>

                <button type="submit" class="btn btn-success btn-sm rounded-pill px-4 fw-semibold">
                    <i class="bi bi-upload me-1"></i>Unggah &amp; Aktifkan Template
                </button>
            </form>
        </div>
    </div>

    <!-- Kolom Kanan: Status Template Aktif & Riwayat -->
    <div class="col-lg-7">
        <div class="hubin-card p-3 p-md-4 mb-4">
            <h5 class="fw-bold mb-3 text-dark">
                <i class="bi bi-patch-check-fill text-primary me-2"></i>Template Aktif Saat Ini
            </h5>
            <?php if (!$activeTpl): ?>
                <div class="alert alert-light border text-center text-muted py-4 mb-0">
                    <i class="bi bi-file-earmark-x fs-2 d-block mb-2 opacity-50"></i>
                    Belum ada template laporan PKL resmi yang aktif. Unggah template di formulir sebelah kiri.
                </div>
            <?php else:
                $sz = (int)$activeTpl['file_size'];
                $szStr = $sz >= 1048576 ? number_format($sz / 1048576, 2) . ' MB' : number_format($sz / 1024, 1) . ' KB';
                $bagianArr = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)($activeTpl['bagian_wajib'] ?? '')))));
            ?>
                <div class="p-3 rounded-3 border bg-success-subtle border-success-subtle mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <span class="badge bg-success rounded-pill mb-1">AKTIF</span>
                            <div class="fw-bold text-dark fs-6"><?= hubin_h($activeTpl['nama_template']) ?></div>
                            <div class="small text-muted">
                                <i class="bi bi-paperclip me-1"></i><?= hubin_h($activeTpl['file_name']) ?> (<?= $szStr ?>)
                                &bull; Diunggah <?= date('d M Y H:i', strtotime($activeTpl['created_at'])) ?> oleh <?= hubin_h($activeTpl['uploaded_by'] ?: 'Hubin') ?>
                            </div>
                        </div>
                        <a href="../<?= hubin_h(ltrim((string)$activeTpl['file_path'], '/')) ?>" target="_blank" class="btn btn-sm btn-success rounded-pill px-3 fw-semibold">
                            <i class="bi bi-download me-1"></i>Unduh File
                        </a>
                    </div>
                    <?php if (!empty($activeTpl['keterangan'])): ?>
                        <div class="small text-dark mt-2 pt-2 border-top border-success-subtle"><?= nl2br(hubin_h($activeTpl['keterangan'])) ?></div>
                    <?php endif; ?>
                    <div class="small mt-2 pt-2 border-top border-success-subtle d-flex flex-wrap gap-3">
                        <span><i class="bi bi-file-text me-1 text-success"></i>Teks terbaca: <strong><?= number_format($tplWordCount) ?> kata</strong></span>
                        <span><i class="bi bi-shield-check me-1 text-success"></i>Frasa whitelist plagiarisme: <strong><?= number_format($tplPhraseCount) ?> frasa</strong></span>
                    </div>
                </div>

                <!-- Edit Daftar Bagian Wajib langsung -->
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= hubin_h($csrf_tpl) ?>">
                    <input type="hidden" name="action" value="update_bagian_wajib">
                    <input type="hidden" name="id_template" value="<?= (int)$activeTpl['id_template'] ?>">
                    <label class="form-label small fw-bold text-dark mb-1">
                        Bagian / Bab Wajib pada Template Aktif (<?= count($bagianArr) ?> item):
                    </label>
                    <textarea name="bagian_wajib" class="form-control form-control-sm font-monospace mb-2" rows="5"><?= hubin_h(implode("\n", $bagianArr)) ?></textarea>
                    <button type="submit" class="btn btn-outline-primary btn-sm rounded-pill px-3">
                        <i class="bi bi-save me-1"></i>Simpan Daftar Bagian Wajib
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="hubin-card p-3 p-md-4">
            <h6 class="fw-bold mb-3 text-dark"><i class="bi bi-clock-history me-2 text-secondary"></i>Riwayat Template (<?= count($allTemplates) ?>)</h6>
            <?php if (empty($allTemplates)): ?>
                <div class="text-muted small text-center py-3">Belum ada riwayat template.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle small mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Template</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allTemplates as $t): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark"><?= hubin_h($t['nama_template']) ?></div>
                                    <div class="text-muted" style="font-size:0.74rem;"><?= hubin_h($t['file_name']) ?> &bull; <?= date('d M Y', strtotime($t['created_at'])) ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($t['is_active'])): ?>
                                        <span class="badge bg-success rounded-pill">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary rounded-pill">Arsip</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="../<?= hubin_h(ltrim((string)$t['file_path'], '/')) ?>" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-2 py-0" title="Unduh">
                                        <i class="bi bi-download"></i>
                                    </a>
                                    <?php if (empty($t['is_active'])): ?>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= hubin_h($csrf_tpl) ?>">
                                            <input type="hidden" name="action" value="aktifkan_template">
                                            <input type="hidden" name="id_template" value="<?= (int)$t['id_template'] ?>">
                                            <button type="submit" class="btn btn-outline-success btn-sm rounded-pill px-2 py-0" title="Aktifkan">Aktifkan</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Hapus template ini?')">
                                        <input type="hidden" name="csrf_token" value="<?= hubin_h($csrf_tpl) ?>">
                                        <input type="hidden" name="action" value="hapus_template">
                                        <input type="hidden" name="id_template" value="<?= (int)$t['id_template'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-2 py-0" title="Hapus">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php hubin_render_layout_end(); ?>
