<?php
session_start();
include '../../config/koneksi.php';
require_once __DIR__ . '/../../includes/banksoal_opsi_gambar_helper.php';

if (!isset($_SESSION['id_guru'])) {
    header("Location: ../../login.php");
    exit;
}

if (!isset($_GET['id_soal'])) {
    die("ID Soal tidak ditemukan");
}

banksoal_ensure_opsi_gambar_columns($conn);

$id_soal = (int)$_GET['id_soal'];

$qSoal = mysqli_query($conn, "
    SELECT *
    FROM soal
    WHERE id_soal='$id_soal'
");

$soal = mysqli_fetch_assoc($qSoal);

if (!$soal) {
    die("Data soal tidak ditemukan");
}

$id_paket = (int)$soal['id_paket'];
$opsiKeys = ['A' => 'a', 'B' => 'b', 'C' => 'c', 'D' => 'd', 'E' => 'e'];

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nomor      = (int)($_POST['nomor'] ?? $soal['nomor']);
    $tipe_soal  = trim((string)($_POST['tipe_soal'] ?? 'multichoice'));
    if (!in_array($tipe_soal, ['multichoice', 'truefalse', 'essay'], true)) {
        $tipe_soal = 'multichoice';
    }
    $pertanyaan = trim((string)($_POST['pertanyaan'] ?? ''));

    $opsi_a = trim((string)($_POST['opsi_a'] ?? ''));
    $opsi_b = trim((string)($_POST['opsi_b'] ?? ''));
    $opsi_c = trim((string)($_POST['opsi_c'] ?? ''));
    $opsi_d = trim((string)($_POST['opsi_d'] ?? ''));
    $opsi_e = trim((string)($_POST['opsi_e'] ?? ''));

    $jawaban_mc = strtoupper(trim((string)($_POST['jawaban'] ?? 'A')));
    if (!in_array($jawaban_mc, ['A', 'B', 'C', 'D', 'E'], true)) {
        $jawaban_mc = 'A';
    }
    $jawaban_tf = trim((string)($_POST['jawaban_tf'] ?? 'Benar'));
    if (!in_array($jawaban_tf, ['Benar', 'Salah'], true)) {
        $jawaban_tf = 'Benar';
    }

    $jawaban = ($tipe_soal === 'truefalse') ? $jawaban_tf : (($tipe_soal === 'essay') ? '' : $jawaban_mc);
    $skor    = (float)($_POST['skor'] ?? 1);

    $uploadFolder = __DIR__ . '/../../assets/uploads/soal/';
    $newlyUploaded = [];
    $toDeleteAfterSave = [];
    $uploadErr = null;

    // Gambar pertanyaan utama
    $gambar = (string)($soal['gambar'] ?? '');
    if (!empty($_POST['hapus_gambar']) && $gambar !== '') {
        $toDeleteAfterSave[] = $gambar;
        $gambar = '';
    }
    $resMainImg = banksoal_upload_image('gambar', $uploadFolder, 'soal', $uploadErr);
    if ($resMainImg === false) {
        $error = $uploadErr;
    } elseif (is_string($resMainImg)) {
        if ($gambar !== '') {
            $toDeleteAfterSave[] = $gambar;
        }
        $gambar = $resMainImg;
        $newlyUploaded[] = $resMainImg;
    }

    // Gambar opsi A - E
    $gambarOpsi = [];
    foreach ($opsiKeys as $huruf => $k) {
        $gambarOpsi[$k] = (string)($soal['gambar_' . $k] ?? '');
    }

    if (!$error) {
        if ($tipe_soal === 'multichoice') {
            foreach ($opsiKeys as $huruf => $k) {
                if (!empty($_POST['hapus_gambar_' . $k]) && $gambarOpsi[$k] !== '') {
                    $toDeleteAfterSave[] = $gambarOpsi[$k];
                    $gambarOpsi[$k] = '';
                }
                $resOptImg = banksoal_upload_image('gambar_' . $k, $uploadFolder, 'opsi_' . $k, $uploadErr);
                if ($resOptImg === false) {
                    $error = $uploadErr;
                    break;
                } elseif (is_string($resOptImg)) {
                    if ($gambarOpsi[$k] !== '') {
                        $toDeleteAfterSave[] = $gambarOpsi[$k];
                    }
                    $gambarOpsi[$k] = $resOptImg;
                    $newlyUploaded[] = $resOptImg;
                }
            }
        } else {
            $opsi_a = $opsi_b = $opsi_c = $opsi_d = $opsi_e = '';
            foreach ($opsiKeys as $huruf => $k) {
                if ($gambarOpsi[$k] !== '') {
                    $toDeleteAfterSave[] = $gambarOpsi[$k];
                    $gambarOpsi[$k] = '';
                }
            }
        }
    }

    if (!$error) {
        $stmt = $conn->prepare("
            UPDATE soal
            SET
                nomor=?,
                tipe_soal=?,
                pertanyaan=?,
                gambar=?,
                opsi_a=?,
                gambar_a=?,
                opsi_b=?,
                gambar_b=?,
                opsi_c=?,
                gambar_c=?,
                opsi_d=?,
                gambar_d=?,
                opsi_e=?,
                gambar_e=?,
                jawaban=?,
                skor=?
            WHERE id_soal=?
        ");

        if ($stmt) {
            $stmt->bind_param(
                "issssssssssssssdi",
                $nomor,
                $tipe_soal,
                $pertanyaan,
                $gambar,
                $opsi_a,
                $gambarOpsi['a'],
                $opsi_b,
                $gambarOpsi['b'],
                $opsi_c,
                $gambarOpsi['c'],
                $opsi_d,
                $gambarOpsi['d'],
                $opsi_e,
                $gambarOpsi['e'],
                $jawaban,
                $skor,
                $id_soal
            );

            if ($stmt->execute()) {
                $stmt->close();
                foreach ($toDeleteAfterSave as $oldFile) {
                    banksoal_delete_image_file($oldFile, $uploadFolder);
                }
                echo "<script>alert('Soal berhasil diperbarui'); window.location='soal.php?id_paket=" . $id_paket . "';</script>";
                exit;
            }
            $stmt->close();
        }
        $error = "Gagal memperbarui soal.";
    }

    if ($error && !empty($newlyUploaded)) {
        foreach ($newlyUploaded as $uf) {
            banksoal_delete_image_file($uf, $uploadFolder);
        }
    }
}

$jawabanTfVal = strtolower(trim((string)($soal['jawaban'] ?? '')));
$jawabanTfSelected = ($jawabanTfVal === 'salah' || $jawabanTfVal === 'false' || $jawabanTfVal === '0') ? 'Salah' : 'Benar';
$jawabanMcSelected = strtoupper(trim((string)($soal['jawaban'] ?? 'A')));
if (!in_array($jawabanMcSelected, ['A', 'B', 'C', 'D', 'E'], true)) {
    $jawabanMcSelected = 'A';
}

require_once __DIR__ . '/_layout.php';

$extraHead = <<<'HTML'
<style>
.soal-form-card {
    border: 0;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
}
.soal-form-header {
    background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%);
    color: #fff;
    padding: 18px 24px;
}
.section-divider-title {
    font-size: 0.82rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #475569;
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
}
.section-divider-title::after {
    content: "";
    flex: 1;
    height: 1px;
    background: #e2e8f0;
}
.opsi-card {
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
    transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
    overflow: hidden;
}
.opsi-card.is-correct {
    border-color: #10b981;
    background: #f0fdf4;
    box-shadow: 0 4px 14px rgba(16, 185, 129, 0.12);
}
.opsi-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 10px 14px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}
.opsi-card.is-correct .opsi-card-head {
    background: #dcfce7;
    border-bottom-color: #bbf7d0;
}
.opsi-letter {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: #1e293b;
    color: #fff;
    font-weight: 700;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.opsi-card.is-correct .opsi-letter {
    background: #059669;
}
.opsi-card-body {
    padding: 14px;
}
.img-upload-zone {
    border: 1.5px dashed #cbd5e1;
    border-radius: 10px;
    padding: 10px 12px;
    background: #f8fafc;
}
.img-preview-wrap {
    position: relative;
    display: inline-block;
    margin-top: 10px;
}
.img-preview-wrap img,
.existing-img-thumb {
    max-height: 150px;
    max-width: 100%;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #fff;
    padding: 3px;
}
.btn-clear-preview {
    position: absolute;
    top: -8px;
    right: -8px;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2);
}
.tf-choice-card {
    cursor: pointer;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 18px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: #fff;
}
.tf-choice-card:has(input:checked) {
    border-color: #10b981;
    background: #f0fdf4;
    font-weight: 600;
}
</style>
HTML;

banksoal_render_layout_start($conn, 'Edit Soal', $extraHead);
?>

    <div class="card soal-form-card mb-4">
        <div class="soal-form-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h4 class="mb-0 fw-bold">
                    <i class="fas fa-edit me-2"></i>Edit Soal #<?= (int)$soal['nomor'] ?>
                </h4>
            </div>
            <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-light btn-sm rounded-pill px-3 fw-semibold">
                <i class="fas fa-arrow-left me-1"></i>Kembali ke Daftar Soal
            </a>
        </div>

        <div class="card-body p-4">
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div><?= htmlspecialchars($error) ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <div class="section-divider-title">
                    <i class="fas fa-sliders-h text-warning"></i>Pengaturan Soal
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-6 col-md-3">
                        <label class="form-label fw-semibold" for="nomor">Nomor Soal</label>
                        <input type="number" id="nomor" name="nomor" class="form-control" min="1" value="<?= (int)$soal['nomor'] ?>" required>
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label fw-semibold" for="tipe_soal">Tipe Soal</label>
                        <select name="tipe_soal" id="tipe_soal" class="form-select">
                            <option value="multichoice" <?= ($soal['tipe_soal'] === 'multichoice') ? 'selected' : '' ?>>Pilihan Ganda (A - E)</option>
                            <option value="truefalse" <?= ($soal['tipe_soal'] === 'truefalse') ? 'selected' : '' ?>>Benar / Salah (True / False)</option>
                            <option value="essay" <?= ($soal['tipe_soal'] === 'essay') ? 'selected' : '' ?>>Essay / Uraian</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-4">
                        <label class="form-label fw-semibold" for="skor">Bobot Skor</label>
                        <input type="number" id="skor" step="0.01" min="0" name="skor" class="form-control" value="<?= htmlspecialchars((string)$soal['skor']) ?>" required>
                    </div>
                </div>

                <div class="section-divider-title">
                    <i class="fas fa-align-left text-primary"></i>Pertanyaan &amp; Media
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="pertanyaan">Teks Pertanyaan <span class="text-danger">*</span></label>
                    <textarea id="pertanyaan" name="pertanyaan" rows="4" class="form-control" required><?= htmlspecialchars((string)$soal['pertanyaan']) ?></textarea>
                </div>

                <div class="mb-4">
                    <label class="form-label fw-semibold" for="gambar_soal">Gambar Pertanyaan <span class="text-muted fw-normal">(Opsional, maks. 5 MB)</span></label>
                    <div class="img-upload-zone">
                        <?php if (!empty($soal['gambar'])): ?>
                            <div class="mb-2 d-flex flex-wrap align-items-center gap-3">
                                <img src="../../assets/uploads/soal/<?= htmlspecialchars((string)$soal['gambar']) ?>" class="existing-img-thumb" alt="Gambar Soal Saat Ini">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="hapus_gambar" value="1" id="hapus_gambar">
                                    <label class="form-check-label small text-danger fw-semibold" for="hapus_gambar">
                                        Hapus gambar ini saat disimpan
                                    </label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="gambar_soal" name="gambar" class="form-control form-control-sm" accept="image/jpeg,image/png,image/gif,image/webp" data-preview-target="preview_soal">
                        <div id="preview_soal" class="img-preview-wrap d-none">
                            <img src="" alt="Preview Gambar Baru">
                            <button type="button" class="btn btn-danger btn-clear-preview" title="Batalkan gambar baru" onclick="clearImageInput('gambar_soal', 'preview_soal')">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Pilihan Ganda A - E -->
                <div id="pilihan_ganda">
                    <div class="section-divider-title">
                        <i class="fas fa-list-ul text-warning"></i>Opsi Jawaban (Teks &amp; / atau Gambar)
                    </div>

                    <div class="row g-3 mb-4">
                        <?php foreach ($opsiKeys as $huruf => $k):
                            $isCorrect = ($jawabanMcSelected === $huruf);
                            $fieldOpsi = 'opsi_' . $k;
                            $fieldGambar = 'gambar_' . $k;
                            $existingOptImg = (string)($soal[$fieldGambar] ?? '');
                            $previewId = 'preview_opsi_' . $k;
                        ?>
                        <div class="col-12 col-lg-6">
                            <div class="opsi-card <?= $isCorrect ? 'is-correct' : '' ?>">
                                <div class="opsi-card-head">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="opsi-letter"><?= $huruf ?></span>
                                        <span class="fw-semibold text-dark small">Opsi <?= $huruf ?></span>
                                    </div>
                                    <label class="form-check form-check-inline mb-0 d-flex align-items-center gap-1" style="cursor:pointer;">
                                        <input
                                            class="form-check-input mt-0 radio-jawaban-benar"
                                            type="radio"
                                            name="jawaban"
                                            value="<?= $huruf ?>"
                                            <?= $isCorrect ? 'checked' : '' ?>>
                                        <span class="small fw-semibold <?= $isCorrect ? 'text-success' : 'text-muted' ?>">Jawaban Benar</span>
                                    </label>
                                </div>
                                <div class="opsi-card-body">
                                    <textarea
                                        name="<?= $fieldOpsi ?>"
                                        rows="2"
                                        class="form-control form-control-sm mb-2"
                                        placeholder="Tulis teks opsi <?= $huruf ?> (boleh kosong jika hanya memakai gambar)..."><?= htmlspecialchars((string)($soal[$fieldOpsi] ?? '')) ?></textarea>

                                    <div class="img-upload-zone">
                                        <?php if ($existingOptImg !== ''): ?>
                                            <div class="mb-2 d-flex flex-wrap align-items-center gap-2">
                                                <img src="../../assets/uploads/soal/<?= htmlspecialchars($existingOptImg) ?>" class="existing-img-thumb" alt="Gambar Opsi <?= $huruf ?>">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="hapus_gambar_<?= $k ?>" value="1" id="hapus_gambar_<?= $k ?>">
                                                    <label class="form-check-label small text-danger fw-semibold" for="hapus_gambar_<?= $k ?>">
                                                        Hapus gambar opsi <?= $huruf ?>
                                                    </label>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <label class="form-label small text-muted mb-1 d-flex align-items-center gap-1" for="<?= $fieldGambar ?>">
                                            <i class="fas fa-image text-info"></i>
                                            <span><?= $existingOptImg !== '' ? 'Ganti' : 'Tambah' ?> Gambar Opsi <?= $huruf ?> (Opsional)</span>
                                        </label>
                                        <input
                                            type="file"
                                            id="<?= $fieldGambar ?>"
                                            name="<?= $fieldGambar ?>"
                                            class="form-control form-control-sm"
                                            accept="image/jpeg,image/png,image/gif,image/webp"
                                            data-preview-target="<?= $previewId ?>">
                                        <div id="<?= $previewId ?>" class="img-preview-wrap d-none">
                                            <img src="" alt="Preview Opsi <?= $huruf ?>">
                                            <button type="button" class="btn btn-danger btn-clear-preview" title="Batalkan gambar baru" onclick="clearImageInput('<?= $fieldGambar ?>', '<?= $previewId ?>')">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- True / False -->
                <div id="pilihan_truefalse" class="d-none mb-4">
                    <div class="section-divider-title">
                        <i class="fas fa-check-double text-success"></i>Kunci Jawaban (Benar / Salah)
                    </div>
                    <div class="row g-3">
                        <div class="col-6 col-md-4">
                            <label class="tf-choice-card">
                                <input type="radio" class="form-check-input mt-0" name="jawaban_tf" value="Benar" <?= $jawabanTfSelected === 'Benar' ? 'checked' : '' ?>>
                                <span><i class="fas fa-check-circle text-success me-1"></i>Benar</span>
                            </label>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="tf-choice-card">
                                <input type="radio" class="form-check-input mt-0" name="jawaban_tf" value="Salah" <?= $jawabanTfSelected === 'Salah' ? 'checked' : '' ?>>
                                <span><i class="fas fa-times-circle text-danger me-1"></i>Salah</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div id="info_essay" class="alert alert-info small d-none mb-4">
                    <i class="fas fa-pen-nib me-1"></i>
                    Soal tipe <strong>Essay / Uraian</strong> tidak memerlukan pilihan jawaban.
                </div>

                <hr class="my-4">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <a href="soal.php?id_paket=<?= $id_paket ?>" class="btn btn-outline-secondary rounded-pill px-4">
                        <i class="fas fa-arrow-left me-1"></i>Kembali
                    </a>
                    <button type="submit" class="btn btn-warning rounded-pill px-4 fw-semibold">
                        <i class="fas fa-save me-1"></i>Update Soal
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php
$extraScripts = <<<'HTML'
<script>
(function () {
    const tipeSelect = document.getElementById('tipe_soal');
    const pgBox = document.getElementById('pilihan_ganda');
    const tfBox = document.getElementById('pilihan_truefalse');
    const essayBox = document.getElementById('info_essay');

    function syncTipeSoal() {
        const tipe = tipeSelect ? tipeSelect.value : 'multichoice';
        if (pgBox) pgBox.classList.toggle('d-none', tipe !== 'multichoice');
        if (tfBox) tfBox.classList.toggle('d-none', tipe !== 'truefalse');
        if (essayBox) essayBox.classList.toggle('d-none', tipe !== 'essay');
    }

    if (tipeSelect) {
        tipeSelect.addEventListener('change', syncTipeSoal);
        syncTipeSoal();
    }

    document.querySelectorAll('.radio-jawaban-benar').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.opsi-card').forEach(function (card) {
                card.classList.remove('is-correct');
                const lbl = card.querySelector('.radio-jawaban-benar + span');
                if (lbl) {
                    lbl.classList.remove('text-success');
                    lbl.classList.add('text-muted');
                }
            });
            const activeCard = this.closest('.opsi-card');
            if (activeCard) {
                activeCard.classList.add('is-correct');
                const lbl = activeCard.querySelector('.radio-jawaban-benar + span');
                if (lbl) {
                    lbl.classList.remove('text-muted');
                    lbl.classList.add('text-success');
                }
            }
        });
    });

    document.querySelectorAll('input[type="file"][data-preview-target]').forEach(function (input) {
        input.addEventListener('change', function () {
            const targetId = this.getAttribute('data-preview-target');
            const wrap = document.getElementById(targetId);
            if (!wrap) return;
            const img = wrap.querySelector('img');
            const file = this.files && this.files[0];
            if (!file) {
                wrap.classList.add('d-none');
                if (img) img.src = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = function (e) {
                if (img) img.src = e.target.result;
                wrap.classList.remove('d-none');
            };
            reader.readAsDataURL(file);
        });
    });

    window.clearImageInput = function (inputId, previewId) {
        const inp = document.getElementById(inputId);
        const wrap = document.getElementById(previewId);
        if (inp) inp.value = '';
        if (wrap) {
            wrap.classList.add('d-none');
            const img = wrap.querySelector('img');
            if (img) img.src = '';
        }
    };
})();
</script>
HTML;

banksoal_render_layout_end($extraScripts);
?>
