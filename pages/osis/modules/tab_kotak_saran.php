        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:16px;">
            <a href="dashboard.php" style="display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:999px; background:#fff; color:#0b6e63; border:1.5px solid #0b6e63; font-weight:700; font-size:0.86rem; text-decoration:none; box-shadow:0 2px 8px rgba(11,110,99,0.08);">
                <i class="bi bi-arrow-left-circle-fill"></i> Kembali ke Beranda
            </a>
        </div>

        <?php if ($unread_respon_bk_count > 0): ?>
        <div style="background: linear-gradient(135deg, #ecfdf5 0%, #ffffff 100%); border: 1.5px solid #6ee7b7; border-left: 5px solid #0b6e63; border-radius: 16px; padding: 20px 22px; margin-bottom: 24px; box-shadow: 0 8px 24px rgba(11, 110, 99, 0.1);">
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <h3 style="margin:0; color:#065f46; font-size:1.15rem; display:flex; align-items:center; gap:8px;">
                        <i class="bi bi-envelope-check-fill"></i> Balasan Baru Kotak Saran (<?= $unread_respon_bk_count ?>)
                    </h3>
                    <p style="margin:3px 0 0; color:#4b6b64; font-size:0.86rem;">Staf unit terkait (BK / Kesiswaan / Hubin / Kurikulum) telah merespons saran / pertanyaan kamu.</p>
                </div>
                <form method="POST" action="dashboard.php?menu=kotak_saran" style="margin:0;">
                    <input type="hidden" name="mark_saran_read" value="1">
                    <button type="submit" style="border:1.5px solid #0b6e63; background:#fff; color:#0b6e63; border-radius:999px; padding:6px 14px; font-size:0.8rem; font-weight:700; cursor:pointer;">
                        <i class="bi bi-check2-all"></i> Tandai Semua Sudah Dibaca
                    </button>
                </form>
            </div>
            <div style="display:grid; gap:10px;">
                <?php foreach ($unread_respon_bk as $urb):
                    $urb_unit = bk_saran_unit_meta($urb['tujuan_unit'] ?? 'bk');
                ?>
                <div style="background:#fff; border:1px solid #d1fae5; border-radius:12px; padding:13px 15px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:6px; font-size:0.82rem; color:#475569;">
                        <span style="display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap;">
                            <span style="display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; font-size:0.72rem; font-weight:700; background:<?= $urb_unit['bg_soft'] ?>; color:<?= $urb_unit['color'] ?>;">
                                <i class="bi <?= $urb_unit['icon'] ?>"></i> <?= htmlspecialchars($urb_unit['label']) ?>
                            </span>
                            <strong><i class="bi bi-person-badge-fill" style="color:<?= $urb_unit['color'] ?>;"></i> <?= htmlspecialchars($urb['respon_oleh'] ?: $urb_unit['petugas']) ?></strong>
                        </span>
                        <span><?= !empty($urb['respon_at']) ? date('d M Y H:i', strtotime($urb['respon_at'])) . ' WIB' : date('d M Y', strtotime($urb['created_at'])) ?></span>
                    </div>
                    <?php if (!empty($urb['saran_masukan'])): ?>
                        <div style="font-size:0.82rem; color:#64748b; margin-bottom:6px; padding-left:10px; border-left:3px solid #cbd5e1;">
                            Saran kamu: "<?= htmlspecialchars($urb['saran_masukan']) ?>"
                        </div>
                    <?php endif; ?>
                    <div style="font-size:0.92rem; color:#064e3b; font-weight:600; white-space:pre-line; line-height:1.5;">
                        <?= htmlspecialchars($urb['catatan_bk']) ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- KOTAK SARAN MULTI-UNIT & SURVEI PEMBELAJARAN AMAN -->
        <style>
            .saran-unit-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin-bottom: 16px; }
            .saran-unit-opt { position: relative; }
            .saran-unit-opt input[type="radio"] { position: absolute; opacity: 0; pointer-events: none; }
            .saran-unit-card {
                display: flex; flex-direction: column; gap: 4px; height: 100%;
                padding: 12px 14px; border-radius: 12px; cursor: pointer;
                background: #f8fafc; border: 2px solid #e2e8f0; transition: all 0.16s ease;
            }
            .saran-unit-card:hover { border-color: #94a3b8; background: #fff; }
            .saran-unit-opt input[type="radio"]:checked + .saran-unit-card {
                background: var(--unit-bg, #e6f6f3);
                border-color: var(--unit-color, #0b6e63);
                box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
            }
            .saran-unit-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
            .saran-unit-title { font-weight: 800; font-size: 0.92rem; color: #0f172a; display: inline-flex; align-items: center; gap: 6px; }
            .saran-unit-check { width: 18px; height: 18px; border-radius: 50%; border: 2px solid #cbd5e1; display: inline-flex; align-items: center; justify-content: center; font-size: 0.7rem; color: transparent; flex-shrink: 0; }
            .saran-unit-opt input[type="radio"]:checked + .saran-unit-card .saran-unit-check {
                background: var(--unit-color, #0b6e63); border-color: var(--unit-color, #0b6e63); color: #fff;
            }
            .saran-unit-desc { font-size: 0.78rem; color: #475569; line-height: 1.38; }
        </style>
        <div id="kotak-saran-bk" class="bk-saran-card">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 18px;">
                <div>
                    <h3 style="margin: 0; color: #0d544d; font-size: 1.3rem;">
                        <i class="bi bi-chat-heart-fill" style="margin-right: 8px; color: #0b6e63;"></i>Kotak Saran &amp; Survei Kelas Aman
                    </h3>
                    <p style="margin: 4px 0 0; color: #5b6b6a; font-size: 0.9rem;">
                        Pilih unit tujuan agar pertanyaan atau masukanmu langsung diterima dan dijawab oleh staf yang tepat.
                    </p>
                </div>
                <span style="display: inline-block; padding: 6px 14px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; background: #e6f6f3; color: #0b6e63;">
                    <i class="bi bi-shield-lock-fill"></i> Terhubung ke BK, Kesiswaan, Hubin &amp; Kurikulum
                </span>
            </div>

            <?php if ($saran_bk_msg !== ''): ?>
                <div style="padding: 12px 15px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; font-size: 0.9rem; <?= $saran_bk_type === 'success' ? 'background:#d1fae5;color:#065f46;border:1px solid #a7f3d0;' : 'background:#fee2e2;color:#991b1b;border:1px solid #fecaca;' ?>">
                    <?= htmlspecialchars($saran_bk_msg) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="dashboard.php?menu=kotak_saran">
                <input type="hidden" name="submit_bk_saran" value="1">

                <?php $saran_units_list = bk_saran_units(); ?>
                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size:0.88rem; font-weight:800; color:#0a4d46; margin-bottom:8px;">
                        <i class="bi bi-signpost-split-fill" style="margin-right:5px;"></i>Tujuan Kotak Saran <span style="color:#dc2626;">*</span>
                    </label>
                    <div class="saran-unit-grid">
                        <?php foreach ($saran_units_list as $ukey => $um): ?>
                        <div class="saran-unit-opt">
                            <input type="radio"
                                   id="tujuan_unit_<?= htmlspecialchars($ukey) ?>"
                                   name="tujuan_unit"
                                   value="<?= htmlspecialchars($ukey) ?>"
                                   data-label="<?= htmlspecialchars($um['label']) ?>"
                                   data-placeholder="<?= htmlspecialchars($um['placeholder']) ?>"
                                   data-topik-ph="<?= htmlspecialchars($um['topik_ph']) ?>"
                                   <?= $ukey === 'bk' ? 'checked' : '' ?>
                                   required>
                            <label for="tujuan_unit_<?= htmlspecialchars($ukey) ?>" class="saran-unit-card" style="--unit-color: <?= $um['color'] ?>; --unit-bg: <?= $um['bg_soft'] ?>;">
                                <div class="saran-unit-head">
                                    <span class="saran-unit-title">
                                        <i class="bi <?= $um['icon'] ?>" style="color: <?= $um['color'] ?>;"></i>
                                        <?= htmlspecialchars($um['label']) ?>
                                    </span>
                                    <span class="saran-unit-check"><i class="bi bi-check-lg"></i></span>
                                </div>
                                <div class="saran-unit-desc"><?= htmlspecialchars($um['desc']) ?></div>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php
                $skala_labels = [1 => 'Sangat Kurang', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat Baik'];
                $pertanyaan_bk = [
                    'skor_kelas_aman' => '1. Pembelajaran di kelas terasa aman, nyaman, dan kondusif',
                    'skor_tanpa_hukuman' => '2. Pembelajaran bebas dari hukuman fisik maupun ucapan yang merendahkan siswa',
                    'skor_berani_bertanya' => '3. Saya merasa mampu dan berani bertanya saat ada materi yang belum dipahami',
                    'skor_respon_guru' => '4. Guru merespons pertanyaan siswa dengan ramah, terbuka, dan menghargai',
                ];
                foreach ($pertanyaan_bk as $field_name => $label_q):
                ?>
                <div class="bk-survey-item">
                    <div class="bk-survey-q"><?= htmlspecialchars($label_q) ?></div>
                    <div class="bk-rating-row">
                        <?php foreach ($skala_labels as $val => $txt): ?>
                            <div class="bk-rating-opt">
                                <input type="radio" id="<?= $field_name . '_' . $val ?>" name="<?= $field_name ?>" value="<?= $val ?>" <?= $val === 4 ? 'checked' : '' ?> required>
                                <label for="<?= $field_name . '_' . $val ?>">
                                    <span class="num"><?= $val ?></span>
                                    <span><?= $txt ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <div style="margin-bottom: 12px;">
                    <label for="mapel_terkait" style="display:block; font-size:0.86rem; font-weight:700; color:#0a4d46; margin-bottom:6px;">
                        Topik / Mata Pelajaran / Kegiatan Terkait (Opsional)
                    </label>
                    <input type="text" id="mapel_terkait" name="mapel_terkait" class="bk-input" maxlength="120" placeholder="Contoh: Umum / Suasana kelas / Konseling pribadi">
                </div>

                <div style="margin-bottom: 12px;">
                    <label for="id_guru_favorit" style="display:block; font-size:0.86rem; font-weight:700; color:#0a4d46; margin-bottom:6px;">
                        <i class="bi bi-star-fill" style="color:#eab308; margin-right:4px;"></i>Guru Favorit Bulan Ini (Opsional)
                    </label>
                    <select id="id_guru_favorit" name="id_guru_favorit" style="width: 100%;"></select>
                    <div style="font-size:0.76rem; color:#64748b; margin-top:4px;">
                        Ketik minimal 3 huruf nama guru untuk mencari.
                    </div>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="saran_masukan" id="label_saran_masukan" style="display:block; font-size:0.86rem; font-weight:700; color:#0a4d46; margin-bottom:6px;">
                        Kotak Saran / Pertanyaan untuk BP / BK
                    </label>
                    <textarea id="saran_masukan" name="saran_masukan" rows="3" class="bk-input" placeholder="Ceritakan masalah, kendala belajar, atau situasi kelas yang ingin kamu sampaikan ke Guru BK..."></textarea>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 0.88rem; color: #355854; cursor: pointer; font-weight: 600;">
                        <input type="checkbox" name="is_anonim" value="1" style="width: 17px; height: 17px; accent-color: #0b6e63;">
                        Kirim sebagai Anonim (nama disamarkan di rekap)
                    </label>
                    <button type="submit" id="btn_submit_saran_unit" class="bk-submit-btn">
                        <i class="bi bi-send-fill"></i> Kirim ke BP / BK
                    </button>
                </div>
            </form>
            <script>
            (function(){
                var radios = document.querySelectorAll('input[name="tujuan_unit"]');
                var txtSaran = document.getElementById('saran_masukan');
                var inpTopik = document.getElementById('mapel_terkait');
                var lblSaran = document.getElementById('label_saran_masukan');
                var btnSub   = document.getElementById('btn_submit_saran_unit');
                function syncUnitUi(el) {
                    if (!el) return;
                    var lbl = el.getAttribute('data-label') || 'BP / BK';
                    var ph  = el.getAttribute('data-placeholder') || '';
                    var tph = el.getAttribute('data-topik-ph') || '';
                    if (txtSaran && ph) txtSaran.placeholder = ph;
                    if (inpTopik && tph) inpTopik.placeholder = tph;
                    if (lblSaran) lblSaran.textContent = 'Kotak Saran / Pertanyaan untuk ' + lbl;
                    if (btnSub) btnSub.innerHTML = '<i class="bi bi-send-fill"></i> Kirim ke ' + lbl;
                }
                radios.forEach(function(r){
                    r.addEventListener('change', function(){ syncUnitUi(this); });
                    if (r.checked) syncUnitUi(r);
                });
            })();
            </script>

            <?php if (!empty($riwayat_saran_bk)): ?>
                <div style="margin-top: 20px; padding-top: 16px; border-top: 1px solid #e2efed;">
                    <div style="font-size: 0.9rem; font-weight: 700; color: #0a4d46; margin-bottom: 10px;">
                        <i class="bi bi-clock-history"></i> Riwayat Kiriman Terakhir Kamu
                    </div>
                    <div style="display: grid; gap: 8px;">
                        <?php foreach ($riwayat_saran_bk as $rsb):
                            $rsb_unit = bk_saran_unit_meta($rsb['tujuan_unit'] ?? 'bk');
                            $st_tl = $rsb['status_tindak_lanjut'];
                            $st_bg = $st_tl === 'ditindaklanjuti' ? '#d1fae5' : ($st_tl === 'dibaca' ? '#dbeafe' : '#fef3c7');
                            $st_fg = $st_tl === 'ditindaklanjuti' ? '#065f46' : ($st_tl === 'dibaca' ? '#1e40af' : '#92400e');
                            $st_lbl = $st_tl === 'ditindaklanjuti'
                                ? ('Ditindaklanjuti ' . $rsb_unit['short'])
                                : ($st_tl === 'dibaca'
                                    ? ('Sudah Dibaca ' . $rsb_unit['short'])
                                    : ('Menunggu Review ' . $rsb_unit['short']));
                        ?>
                        <div style="padding: 10px 13px; border-radius: 10px; background: #f8fcfb; border: 1px solid #e2efed; font-size: 0.85rem;">
                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:4px;">
                                <span style="display:inline-flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                    <span style="display:inline-flex; align-items:center; gap:4px; padding:2px 8px; border-radius:999px; font-size:0.73rem; font-weight:700; background:<?= $rsb_unit['bg_soft'] ?>; color:<?= $rsb_unit['color'] ?>;">
                                        <i class="bi <?= $rsb_unit['icon'] ?>"></i> Tujuan: <?= htmlspecialchars($rsb_unit['label']) ?>
                                    </span>
                                    <strong><?= date('d M Y H:i', strtotime($rsb['created_at'])) ?><?= !empty($rsb['is_anonim']) ? ' (Anonim)' : '' ?></strong>
                                </span>
                                <span style="display:inline-flex; align-items:center; gap:6px;">
                                    <span style="padding:2px 9px; border-radius:999px; font-size:0.75rem; font-weight:700; background:<?= $st_bg ?>; color:<?= $st_fg ?>;"><?= htmlspecialchars($st_lbl) ?></span>
                                    <form method="POST" action="dashboard.php?menu=kotak_saran" style="margin:0; display:inline;" onsubmit="return confirm('Hapus histori kotak saran ini dari daftar kamu?');">
                                        <input type="hidden" name="hapus_saran_siswa" value="1">
                                        <input type="hidden" name="id_saran_hapus" value="<?= (int)$rsb['id_saran'] ?>">
                                        <button type="submit" title="Hapus histori ini" style="padding:2px 9px; border-radius:999px; border:1px solid #fecaca; background:#fef2f2; color:#dc2626; font-size:0.73rem; font-weight:700; cursor:pointer;">
                                            <i class="bi bi-trash-fill"></i> Hapus
                                        </button>
                                    </form>
                                </span>
                            </div>
                            <div style="color:#475569;">
                                Aman: <strong><?= (int)$rsb['skor_kelas_aman'] ?>/5</strong> &bull;
                                Tanpa Hukuman: <strong><?= (int)$rsb['skor_tanpa_hukuman'] ?>/5</strong> &bull;
                                Berani Bertanya: <strong><?= (int)$rsb['skor_berani_bertanya'] ?>/5</strong> &bull;
                                Respon Guru: <strong><?= (int)$rsb['skor_respon_guru'] ?>/5</strong>
                            </div>
                            <?php if (!empty($rsb['nama_guru_favorit'])): ?>
                                <div style="margin-top:4px; color:#92400e; font-weight:600; font-size:0.82rem;">
                                    <i class="bi bi-star-fill" style="color:#eab308;"></i> Guru Favorit Bulan Ini: <?= htmlspecialchars($rsb['nama_guru_favorit']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($rsb['saran_masukan'])): ?>
                                <div style="margin-top:4px; color:#1e293b;"><?= htmlspecialchars($rsb['saran_masukan']) ?></div>
                            <?php endif; ?>
                            <?php
                            $thread_msgs = $saran_threads_map[(int)$rsb['id_saran']] ?? [];
                            if (!empty($thread_msgs)):
                            ?>
                                <div style="margin-top:8px; display:flex; flex-direction:column; gap:6px;">
                                    <?php foreach ($thread_msgs as $tm):
                                        $isSiswaMsg  = ($tm['pengirim'] === 'siswa');
                                        $isSistemMsg = ($tm['pengirim'] === 'sistem');
                                        $bgBubble = $isSiswaMsg ? '#eef2ff' : ($isSistemMsg ? '#fffbeb' : '#e6f6f3');
                                        $bdBubble = $isSiswaMsg ? '#c7d2fe' : ($isSistemMsg ? '#fde68a' : '#bbf7d0');
                                        $fgBubble = $isSiswaMsg ? '#312e81' : ($isSistemMsg ? '#92400e' : '#065f46');
                                        $icoBubble = $isSiswaMsg ? 'bi-person-fill' : ($isSistemMsg ? 'bi-robot' : 'bi-reply-fill');
                                        $senderLbl = $isSiswaMsg ? 'Kamu' : ($tm['nama_pengirim'] ?: ($isSistemMsg ? $rsb_unit['asisten'] : $rsb_unit['petugas']));
                                    ?>
                                    <div style="padding:8px 11px; border-radius:9px; background:<?= $bgBubble ?>; border:1px solid <?= $bdBubble ?>; color:<?= $fgBubble ?>;">
                                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:2px; font-size:0.76rem;">
                                            <strong><i class="bi <?= $icoBubble ?>"></i> <?= htmlspecialchars($senderLbl) ?></strong>
                                            <span style="opacity:0.78;"><?= date('d M H:i', strtotime($tm['created_at'])) ?> WIB</span>
                                        </div>
                                        <div style="white-space:pre-line;"><?= htmlspecialchars($tm['pesan']) ?></div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif (!empty($rsb['catatan_bk'])): ?>
                                <div style="margin-top:7px; padding:9px 12px; border-radius:9px; background:#e6f6f3; border:1px solid #bbf7d0; color:#065f46;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:3px; font-size:0.78rem;">
                                        <strong><i class="bi bi-reply-fill"></i> Respon <?= htmlspecialchars($rsb['respon_oleh'] ?: $rsb_unit['petugas']) ?></strong>
                                        <?php if (!empty($rsb['respon_at'])): ?>
                                            <span style="color:#047857;"><?= date('d M Y H:i', strtotime($rsb['respon_at'])) ?> WIB</span>
                                        <?php endif; ?>
                                    </div>
                                    <div style="white-space:pre-line;"><?= htmlspecialchars($rsb['catatan_bk']) ?></div>
                                </div>
                            <?php endif; ?>
                            <form method="POST" action="dashboard.php?menu=kotak_saran" style="margin-top:8px; display:flex; gap:6px; align-items:center;">
                                <input type="hidden" name="balas_saran_siswa" value="1">
                                <input type="hidden" name="id_saran_balas" value="<?= (int)$rsb['id_saran'] ?>">
                                <input type="text" name="pesan_balas_siswa" required maxlength="600" placeholder="Balas percakapan dengan <?= htmlspecialchars($rsb_unit['petugas']) ?> di sini..." style="flex:1; padding:7px 11px; border-radius:999px; border:1px solid #cbd5e1; font-size:0.82rem; background:#fff;">
                                <button type="submit" style="padding:7px 14px; border-radius:999px; border:0; background:#0f766e; color:#fff; font-size:0.8rem; font-weight:700; cursor:pointer; white-space:nowrap;">
                                    <i class="bi bi-send-fill"></i> Balas
                                </button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
