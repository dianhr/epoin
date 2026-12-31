            <div class="pw-panel mb-4">
                <div class="pw-panel-head">
                    <h5 class="pw-panel-title"><i class="bi bi-cloud-upload-fill text-success"></i>Upload / Edit Foto Siswa</h5>
                    <span class="pw-panel-badge" style="background: rgba(16, 185, 129, 0.12); color: #065f46;">
                        <i class="bi bi-camera me-1"></i>Format 4&times;6 Portrait (480&times;720 px)
                    </span>
                </div>
                <div class="p-3 p-md-4">
                    <form method="POST" action="index.php?tab=upload" enctype="multipart/form-data" id="uploadFotoForm">
                        <input type="hidden" name="return_filter_kelas" id="return_filter_kelas" value="<?= htmlspecialchars($selected_filter_kelas) ?>">
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small mb-1" for="filter_jurusan_upload">Filter Jurusan</label>
                                <select class="form-select" id="filter_jurusan_upload">
                                    <option value="">Semua Jurusan (<?= count($daftar_jurusan) ?>)</option>
                                    <?php foreach ($daftar_jurusan as $j): ?>
                                    <option value="<?= htmlspecialchars($j['kode']) ?>" <?= $selected_filter_jurusan === $j['kode'] ? 'selected' : '' ?>><?= htmlspecialchars($j['label']) ?> (<?= $j['jumlah_kelas'] ?> kelas)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small mb-1" for="filter_kelas_upload">Filter Kelas</label>
                                <select class="form-select" id="filter_kelas_upload">
                                    <option value="">Semua Kelas (<?= count($semua_kelas) ?>)</option>
                                    <?php foreach ($semua_kelas as $k): ?>
                                    <option value="<?= htmlspecialchars($k['nama_kelas']) ?>" data-jurusan="<?= htmlspecialchars($k['jurusan_kode']) ?>" <?= $selected_filter_kelas === $k['nama_kelas'] ? 'selected' : '' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <label class="form-label fw-bold small mb-1" for="search_siswa_upload">Cari Nama / NIS Siswa</label>
                                <div class="input-group">
                                    <input type="search" class="form-control" id="search_siswa_upload" placeholder="Ketik nama atau NIS...">
                                    <button type="button" class="btn btn-outline-secondary" id="btnResetFilterUpload" title="Reset Filter">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-4">
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-1 gap-2 flex-wrap">
                                    <label class="form-label fw-bold mb-0" for="id_siswa">Pilih Siswa <span class="text-danger">*</span></label>
                                    <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle" id="mdUploadSiswaCount">
                                        <?= number_format(count($semua_siswa_full)) ?> siswa tersedia
                                    </span>
                                </div>
                                <div class="d-flex flex-column flex-md-row gap-2 align-items-stretch align-items-md-end mb-2">
                                    <div class="flex-grow-1 min-w-0">
                                        <select class="form-select form-select-lg" name="id_siswa" id="id_siswa" required onchange="updateNisAndShowDetail()">
                                            <option value="">-- Pilih Siswa --</option>
                                            <?php foreach ($semua_siswa_full as $s):
                                                $dapodik_json = htmlspecialchars(json_encode($s, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                            ?>
                                            <option value="<?= (int)$s['id_siswa'] ?>"
                                                    data-nis="<?= htmlspecialchars((string)$s['nis']) ?>"
                                                    data-nama="<?= htmlspecialchars((string)$s['nama_siswa']) ?>"
                                                    data-kelas="<?= htmlspecialchars((string)($s['kelas'] ?? '')) ?>"
                                                    data-jurusan="<?= htmlspecialchars((string)($s['jurusan'] ?? '')) ?>"
                                                    data-foto="<?= htmlspecialchars((string)($s['full_img_path'] ?? '')) ?>"
                                                    data-dapodik="<?= $dapodik_json ?>"
                                                    <?= ($focus_student_id > 0 && (int)$s['id_siswa'] === $focus_student_id) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($s['nis'] . ' - ' . $s['nama_siswa'] . ' (' . ($s['kelas'] ?: '-') . ')') ?><?= !empty($s['full_img_path']) ? ' ✓' : '' ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="button" class="btn btn-info btn-lg text-white fw-semibold d-none flex-shrink-0" id="btnLihatDetail" data-bs-toggle="modal" data-bs-target="#detailDapodikModal">
                                        <i class="bi bi-eye me-1"></i> Lihat Detail Siswa
                                    </button>
                                </div>
                                <input type="hidden" name="nis" id="nis" value="">

                                <!-- Panel Foto Siswa Tersimpan (otomatis tampil bila siswa sudah memiliki foto) -->
                                <div id="mdExistingFotoBox" class="d-none mt-3 p-3 rounded-4 border" style="background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 100%); border-color: #a7f3d0 !important;">
                                    <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-3">
                                        <button type="button" id="mdExistingFotoTrigger" class="foto-preview-trigger p-0 border-0 bg-transparent flex-shrink-0" data-bs-toggle="modal" data-bs-target="#fotoPreviewModal" data-foto-src="" data-foto-nama="">
                                            <img id="mdExistingFotoImg" src="" alt="Foto siswa tersimpan" class="rounded-3 border shadow-sm" style="width: 96px; height: 128px; object-fit: cover;">
                                        </button>
                                        <div class="min-w-0 text-center text-sm-start flex-grow-1">
                                            <span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle mb-1">
                                                <i class="bi bi-check-circle-fill me-1"></i>Foto Tersimpan
                                            </span>
                                            <div class="fw-bold text-dark" id="mdExistingFotoNama">-</div>
                                            <div class="small text-muted mb-2" id="mdExistingFotoMeta">-</div>
                                            <div class="small text-muted mb-2">
                                                Siswa ini sudah memiliki foto di database. Ambil foto baru melalui webcam di bawah jika ingin menggantinya.
                                            </div>
                                            <button type="button" id="mdExistingFotoBtnZoom" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-semibold" data-bs-toggle="modal" data-bs-target="#fotoPreviewModal" data-foto-src="" data-foto-nama="">
                                                <i class="bi bi-zoom-in me-1"></i>Lihat Ukuran Penuh
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row mb-4">
                            <div class="col-12">
                                <label class="form-label fw-bold">Ambil Foto <span class="text-danger">*</span></label>
                                <div class="d-flex justify-content-center mb-2">
                                    <button type="button" class="btn btn-success btn-lg w-100" id="btnAmbilFotoWebcam" data-bs-toggle="modal" data-bs-target="#webcamModal" onclick="startWebcam()">
                                        <i class="bi bi-camera me-1"></i> Ambil Foto Webcam
                                    </button>
                                </div>
                                <small class="text-muted">Ambil foto melalui webcam. Foto baru otomatis dikompresi 480&times;720 px dan menggantikan foto sebelumnya untuk siswa tersebut.</small>
                                <input type="hidden" id="webcam_capture" name="webcam_capture" value="">
                            </div>
                        </div>

                        <div class="row mb-4">
                            <div class="col-12">
                                <div id="preview" class="d-none p-3 rounded-4 border bg-light">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-3 flex-wrap">
                                        <div class="fw-bold text-success small">
                                            <i class="bi bi-stars text-warning me-1"></i>Preview Hasil Foto (Siap Disimpan)
                                        </div>
                                        <span id="preview_size_info" class="badge rounded-pill text-bg-success"></span>
                                    </div>
                                    <div class="row g-3 align-items-center">
                                        <div class="col-12 col-sm-auto text-center">
                                            <img id="preview_img" src="#" alt="Preview" class="img-fluid rounded-3 border shadow-sm bg-white" style="max-height: 270px;">
                                        </div>
                                        <div class="col-12 col-sm">
                                            <div class="bg-white rounded-3 border p-3 small">
                                                <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                                    <div class="form-check form-switch mb-0">
                                                        <input class="form-check-input" type="checkbox" id="mlPreviewEnhanceChk" checked>
                                                        <label class="form-check-label fw-bold text-dark" for="mlPreviewEnhanceChk">Auto-Enhance ML (Cahaya, Warna &amp; Tajam)</label>
                                                    </div>
                                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" id="mlPreviewResetBtn">Reset</button>
                                                </div>

                                                <div class="mb-2">
                                                    <label class="form-label fw-semibold mb-1 d-block">Background Pas Foto (ML Segmentasi):</label>
                                                    <div class="d-flex flex-wrap gap-1">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 ml-bg-btn active" data-bg="asli">Asli</button>
                                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 ml-bg-btn" data-bg="merah">Merah</button>
                                                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 ml-bg-btn" data-bg="biru">Biru</button>
                                                        <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 ml-bg-btn" data-bg="putih">Putih</button>
                                                    </div>
                                                    <div id="mlBgUnavailableHint" class="text-muted d-none mt-1" style="font-size:0.72rem;">
                                                        <i class="bi bi-info-circle me-1"></i>Ganti background membutuhkan koneksi internet untuk memuat model ML MediaPipe.
                                                    </div>
                                                </div>

                                                <div class="row g-2 mt-1">
                                                    <div class="col-6">
                                                        <label class="form-label fw-semibold mb-0" for="mlPreviewBright" style="font-size:0.75rem;">Kecerahan</label>
                                                        <input type="range" class="form-range" id="mlPreviewBright" min="-25" max="35" value="0">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label fw-semibold mb-0" for="mlPreviewSharp" style="font-size:0.75rem;">Ketajaman</label>
                                                        <input type="range" class="form-range" id="mlPreviewSharp" min="0" max="100" value="45">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-12">
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-success btn-lg py-3 fw-bold">
                                        <i class="bi bi-check-lg me-2"></i>Simpan Foto
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
