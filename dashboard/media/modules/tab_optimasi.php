            <div class="pw-panel">
                <div class="pw-panel-head">
                    <h5 class="pw-panel-title"><i class="bi bi-aspect-ratio-fill text-success"></i>Optimasi &amp; Resize Foto Siswa Lama</h5>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 fw-semibold" id="btnRescanFoto">
                        <i class="bi bi-arrow-clockwise me-1"></i>Pindai Ulang
                    </button>
                </div>
                <div class="p-3 p-md-4">
                    <p class="small text-muted mb-3">
                        Proses ini memperkecil dimensi foto lama di <code>assets/img/foto_siswa/</code> menjadi maksimal <strong>480 &times; 720 px</strong> dan mengompresi ukurannya (JPEG 82%) <strong>tanpa mengubah nama file maupun database</strong>.
                    </p>

                    <div id="resizeScanLoading" class="text-center py-4">
                        <div class="spinner-border text-success spinner-border-sm me-2" role="status"></div>
                        <span class="text-muted">Memindai folder foto siswa...</span>
                    </div>

                    <div id="resizeScanSummary" class="d-none">
                        <div class="row g-3 text-center mb-3">
                            <div class="col-4">
                                <div class="p-3 rounded-4 bg-light border">
                                    <div class="small text-muted">Total Foto</div>
                                    <div class="fw-bold fs-4" id="rsTotalFiles">0</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-3 rounded-4 bg-warning bg-opacity-10 border border-warning-subtle">
                                    <div class="small text-muted">Perlu Resize</div>
                                    <div class="fw-bold fs-4 text-warning-emphasis" id="rsNeedResize">0</div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-3 rounded-4 bg-info bg-opacity-10 border border-info-subtle">
                                    <div class="small text-muted">Ukuran Awal</div>
                                    <div class="fw-bold fs-5 text-info-emphasis" id="rsTotalSize">0 MB</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="resizeProgressWrap" class="d-none mt-3 p-3 rounded-4 bg-light border">
                        <div class="d-flex justify-content-between small fw-semibold mb-1">
                            <span id="rsProgressLabel">Memproses...</span>
                            <span id="rsProgressPct">0%</span>
                        </div>
                        <div class="progress rounded-pill" style="height: 12px;">
                            <div id="rsProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%"></div>
                        </div>
                        <div class="small text-muted mt-2 d-flex flex-wrap gap-3">
                            <span>Di-resize: <strong class="text-success" id="rsCountResized">0</strong></span>
                            <span>Dilewati: <strong id="rsCountSkipped">0</strong></span>
                            <span>Gagal: <strong class="text-danger" id="rsCountFailed">0</strong></span>
                            <span>Hemat: <strong class="text-primary" id="rsSavedMb">0 MB</strong></span>
                        </div>
                    </div>

                    <div id="resizeResultAlert" class="alert d-none mt-3 mb-0 rounded-4 small"></div>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="button" class="btn btn-success rounded-pill px-4 fw-semibold d-none" id="btnStartResize">
                            <i class="bi bi-play-fill me-1"></i>Mulai Resize Massal
                        </button>
                        <button type="button" class="btn btn-outline-success rounded-pill px-4 fw-semibold d-none" id="btnReloadAfterResize" onclick="window.loadMediaTab('daftar_foto', true)">
                            <i class="bi bi-images me-1"></i>Lihat Daftar Foto
                        </button>
                    </div>
                </div>
            </div>
