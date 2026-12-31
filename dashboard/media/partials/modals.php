<!-- Form tersembunyi untuk aksi Reset Foto Siswa -->
<form method="POST" action="index.php?tab=daftar_foto" id="resetFotoForm" class="d-none">
    <input type="hidden" name="reset_foto_siswa" value="1">
    <input type="hidden" name="reset_id_siswa" id="reset_id_siswa" value="">
    <input type="hidden" name="return_filter_kelas" id="reset_return_filter_kelas" value="">
</form>

<!-- Modal Webcam dengan ML Auto-Framing, Kualitas Live & Background -->
<div class="modal fade" id="webcamModal" tabindex="-1" aria-labelledby="webcamModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered webcam-modal-dialog">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-success text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0" id="webcamModalLabel">
                    <i class="bi bi-stars me-1 text-warning"></i>Webcam ML Pas Foto 4&times;6
                </h6>
                <div class="d-flex align-items-center gap-1">
                    <button type="button" class="btn btn-sm btn-outline-light rounded-pill py-0 px-2" onclick="switchWebcamCamera()" title="Ganti Kamera Depan / Belakang">
                        <i class="bi bi-arrow-repeat"></i>
                    </button>
                    <button type="button" class="btn-close btn-close-white ms-1" data-bs-dismiss="modal" aria-label="Close" onclick="stopWebcam()"></button>
                </div>
            </div>
            <div class="modal-body p-3">
                <!-- Indikator Kualitas Real-Time -->
                <div class="d-flex flex-wrap justify-content-center gap-1 mb-2">
                    <span id="mlBadgeFace" class="badge rounded-pill text-bg-secondary">ML Wajah: Siap</span>
                    <span id="mlBadgePose" class="badge rounded-pill text-bg-secondary">Posisi: Cek...</span>
                    <span id="mlBadgeLight" class="badge rounded-pill text-bg-secondary">Cahaya</span>
                    <span id="mlBadgeSharp" class="badge rounded-pill text-bg-secondary">Ketajaman</span>
                </div>

                <div class="text-center">
                    <div class="webcam-frame frame-bad" id="webcamFrameBox">
                        <video id="webcam_video" autoplay playsinline muted></video>
                        <canvas id="webcam_live_canvas" class="webcam-live-canvas d-none" width="320" height="480"></canvas>
                        <canvas id="webcam_pose_canvas" class="webcam-pose-canvas" width="320" height="480"></canvas>
                        <div class="webcam-guide-inner" id="webcamGuideFrame"></div>
                        <div class="webcam-guide-label" id="webcamGuideLabel">
                            Posisikan wajah lurus di dalam oval 4&times;6
                        </div>
                    </div>
                    <canvas id="webcam_canvas" width="480" height="720" style="display: none;"></canvas>
                </div>

                <!-- Opsi ML sebelum jepret -->
                <div class="mt-3 p-2 px-3 rounded-3 bg-light border small">
                    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="mlOptAutoFrame" checked>
                            <label class="form-check-label fw-semibold" for="mlOptAutoFrame">ML Auto-Framing</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="mlOptEnhance" checked>
                            <label class="form-check-label fw-semibold" for="mlOptEnhance">Auto-Enhance</label>
                        </div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-1 pt-2 border-top">
                        <span class="fw-semibold text-muted" style="font-size:0.75rem;">Background:</span>
                        <div class="btn-group btn-group-sm" role="group" aria-label="Pilih Background">
                            <input type="radio" class="btn-check" name="mlBgModeModal" id="mlBgAsli" value="asli" checked>
                            <label class="btn btn-outline-secondary" for="mlBgAsli">Asli</label>
                            <input type="radio" class="btn-check" name="mlBgModeModal" id="mlBgMerah" value="merah">
                            <label class="btn btn-outline-danger" for="mlBgMerah">Merah</label>
                            <input type="radio" class="btn-check" name="mlBgModeModal" id="mlBgBiru" value="biru">
                            <label class="btn btn-outline-primary" for="mlBgBiru">Biru</label>
                            <input type="radio" class="btn-check" name="mlBgModeModal" id="mlBgPutih" value="putih">
                            <label class="btn btn-outline-dark" for="mlBgPutih">Putih</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3 bg-light">
                <button type="button" class="btn btn-sm btn-secondary rounded-pill px-3" data-bs-dismiss="modal" onclick="stopWebcam()">Batal</button>
                <button type="button" class="btn btn-sm btn-success rounded-pill px-4 fw-bold" id="btnCaptureWebcam" onclick="captureWebcam()">
                    <i class="bi bi-camera-fill me-1"></i> Ambil &amp; Perbaiki Foto
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail Data Siswa Dapodik -->
<div class="modal fade" id="detailDapodikModal" tabindex="-1" aria-labelledby="detailDapodikModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <div>
                    <h5 class="modal-title mb-0" id="detailDapodikModalLabel">
                        <i class="bi bi-person-vcard me-2"></i>Detail Lengkap Siswa Dapodik
                    </h5>
                    <small class="text-white-50">
                        <span id="detail_nama_header" class="fw-semibold">Nama Siswa</span> &bull;
                        <span id="detail_rombel_header" class="badge bg-light text-primary">Rombel</span>
                    </small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-light">
                <div class="row g-3">
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white fw-bold text-primary">
                                <i class="bi bi-person-fill me-2"></i>Identitas Pribadi
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0">
                                    <tbody>
                                        <tr><th width="38%" class="ps-3 py-2">Nama Lengkap</th><td id="detail_nama" class="fw-semibold">-</td></tr>
                                        <tr><th class="ps-3 py-2">NIPD</th><td id="detail_nipd">-</td></tr>
                                        <tr><th class="ps-3 py-2">NISN</th><td id="detail_nisn">-</td></tr>
                                        <tr><th class="ps-3 py-2">NIK</th><td id="detail_nik">-</td></tr>
                                        <tr><th class="ps-3 py-2">Jenis Kelamin</th><td id="detail_jk">-</td></tr>
                                        <tr><th class="ps-3 py-2">Tempat, Tgl Lahir</th><td id="detail_ttl">-</td></tr>
                                        <tr><th class="ps-3 py-2">Anak Ke-</th><td id="detail_anak_ke">-</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white fw-bold text-success">
                                <i class="bi bi-mortarboard-fill me-2"></i>Data Akademik &amp; Sekolah
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0">
                                    <tbody>
                                        <tr><th width="38%" class="ps-3 py-2">Rombel</th><td id="detail_rombel" class="fw-semibold text-success">-</td></tr>
                                        <tr><th class="ps-3 py-2">Kelas Rombel</th><td id="detail_kelas_rombel">-</td></tr>
                                        <tr><th class="ps-3 py-2">Tahun Ajaran</th><td id="detail_tahun_ajaran">-</td></tr>
                                        <tr><th class="ps-3 py-2">Sekolah Asal</th><td id="detail_sekolah_asal">-</td></tr>
                                        <tr><th class="ps-3 py-2">Tinggi &amp; Berat Badan</th><td id="detail_fisik">-</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white fw-bold text-info">
                                <i class="bi bi-geo-alt-fill me-2"></i>Alamat &amp; Tempat Tinggal
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0">
                                    <tbody>
                                        <tr><th width="38%" class="ps-3 py-2">Alamat Jalan</th><td id="detail_alamat_jalan">-</td></tr>
                                        <tr><th class="ps-3 py-2">RT / RW</th><td id="detail_rt_rw">-</td></tr>
                                        <tr><th class="ps-3 py-2">Dusun</th><td id="detail_dusun">-</td></tr>
                                        <tr><th class="ps-3 py-2">Kelurahan / Desa</th><td id="detail_kelurahan">-</td></tr>
                                        <tr><th class="ps-3 py-2">Kecamatan</th><td id="detail_kecamatan">-</td></tr>
                                        <tr><th class="ps-3 py-2">Kode Pos</th><td id="detail_kode_pos">-</td></tr>
                                        <tr><th class="ps-3 py-2">Koordinat (Lat, Long)</th><td id="detail_koordinat">-</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white fw-bold text-warning">
                                <i class="bi bi-heart-fill me-2"></i>Bantuan &amp; Kesejahteraan
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-striped mb-0">
                                    <tbody>
                                        <tr><th width="38%" class="ps-3 py-2">Penerima KIP</th><td id="detail_kip">-</td></tr>
                                        <tr><th class="ps-3 py-2">Nomor KKS</th><td id="detail_kks">-</td></tr>
                                        <tr><th class="ps-3 py-2">Layak PIP</th><td id="detail_pip">-</td></tr>
                                        <tr><th class="ps-3 py-2">Rekening Bank</th><td id="detail_rekening">-</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Preview Foto Siswa -->
<div class="modal fade" id="fotoPreviewModal" tabindex="-1" aria-labelledby="fotoPreviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="fotoPreviewModalLabel">Preview Foto Siswa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body bg-dark d-flex justify-content-center align-items-center">
                <img id="fotoPreviewImage" class="foto-preview-image rounded" alt="Preview foto siswa">
            </div>
        </div>
    </div>
</div>
