        <?php
            require_once __DIR__ . '/../../../includes/pengumuman_kegiatan_db.php';
            $pkSiswaBar = pengumuman_kegiatan_get_active($conn, 'siswa');
            if (!empty($pkSiswaBar)):
                $pkF = $pkSiswaBar[0];
                $pkM = pengumuman_kegiatan_countdown_meta($pkF['tanggal_kegiatan'], $pkF['tanggal_selesai'] ?? null);
        ?>
        <a href="dashboard.php?menu=pengumuman" style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:9px 14px;margin-bottom:14px;border-radius:999px;background:#fffbeb;border:1.5px solid #fcd34d;text-decoration:none;color:#0f172a;box-shadow:0 3px 10px rgba(217,119,6,0.08);">
            <span style="display:flex;align-items:center;gap:8px;min-width:0;">
                <span style="font-size:0.95rem;">&#128226;</span>
                <span style="padding:2px 8px;border-radius:999px;font-size:0.68rem;font-weight:800;background:<?= htmlspecialchars($pkM['bg'], ENT_QUOTES, 'UTF-8') ?>;color:<?= htmlspecialchars($pkM['fg'], ENT_QUOTES, 'UTF-8') ?>;white-space:nowrap;"><?= htmlspecialchars($pkM['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <span style="font-weight:700;font-size:0.84rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($pkF['judul'], ENT_QUOTES, 'UTF-8') ?></span>
            </span>
            <span style="font-size:0.75rem;font-weight:700;color:#b45309;white-space:nowrap;flex-shrink:0;">
                <?= count($pkSiswaBar) > 1 ? '+' . (count($pkSiswaBar) - 1) . ' lainnya &rarr;' : 'Lihat &rarr;' ?>
            </span>
        </a>
        <?php endif; ?>
        <!-- Banner Notifikasi Siaran Audio Realtime (Virtual Lab Bahasa LIVE) -->
        <div id="dashLabLiveBanner" style="margin-bottom:14px;<?= empty($lab_live_rooms_siswa) ? 'display:none;' : '' ?>">
            <?php if (!empty($lab_live_rooms_siswa)): $firstLive = $lab_live_rooms_siswa[0]; ?>
            <div style="background:linear-gradient(135deg,#fef2f2 0%,#fff 60%,#ecfdf5 100%);border:2px solid #ef4444;border-radius:14px;padding:12px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;box-shadow:0 6px 18px rgba(239,68,68,.14);">
                <div>
                    <span style="display:inline-block;background:#ef4444;color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:999px;margin-bottom:4px;">● SIARAN AUDIO LIVE</span>
                    <div style="font-weight:700;color:#0f172a;font-size:14.5px;"><?= htmlspecialchars($firstLive['judul']) ?></div>
                    <div style="font-size:12.5px;color:#475569;">Guru: <strong><?= htmlspecialchars($firstLive['nama_guru']) ?></strong> &bull; <?= htmlspecialchars($firstLive['nama_kelas'] ?: 'Semua Kelas') ?></div>
                </div>
                <a href="../../lab_bahasa.php" style="background:#ef4444;color:#fff;text-decoration:none;font-weight:700;font-size:13px;padding:8px 16px;border-radius:999px;white-space:nowrap;">
                    <i class="bi bi-headphones"></i> Gabung &amp; Dengarkan
                </a>
            </div>
            <?php endif; ?>
        </div>
        <script>
        (function(){
            function escDashLive(s){ return String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
            async function checkDashLive(){
                try {
                    const r = await fetch('../../lab_bahasa_live_api.php?action=list_rooms', { credentials: 'same-origin', cache: 'no-store' });
                    const d = await r.json();
                    const box = document.getElementById('dashLabLiveBanner');
                    const badge = document.getElementById('navLabLiveBadge');
                    if (!d || !d.ok || !box) return;
                    const rooms = d.rooms || [];
                    if (rooms.length > 0) {
                        const rm = rooms[0];
                        box.style.display = 'block';
                        box.innerHTML = `<div style="background:linear-gradient(135deg,#fef2f2 0%,#fff 60%,#ecfdf5 100%);border:2px solid #ef4444;border-radius:14px;padding:12px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;box-shadow:0 6px 18px rgba(239,68,68,.14);">
                            <div>
                                <span style="display:inline-block;background:#ef4444;color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:999px;margin-bottom:4px;">● SIARAN AUDIO LIVE</span>
                                <div style="font-weight:700;color:#0f172a;font-size:14.5px;">${escDashLive(rm.judul)}</div>
                                <div style="font-size:12.5px;color:#475569;">Guru: <strong>${escDashLive(rm.nama_guru)}</strong> &bull; ${escDashLive(rm.nama_kelas || 'Semua Kelas')}</div>
                            </div>
                            <a href="../../lab_bahasa.php" style="background:#ef4444;color:#fff;text-decoration:none;font-weight:700;font-size:13px;padding:8px 16px;border-radius:999px;white-space:nowrap;">
                                <i class="bi bi-headphones"></i> Gabung &amp; Dengarkan
                            </a>
                        </div>`;
                        if (badge) {
                            badge.style.display = '';
                            badge.style.background = '#ef4444';
                            badge.style.color = '#fff';
                            badge.textContent = 'LIVE';
                        }
                    } else {
                        box.style.display = 'none';
                        box.innerHTML = '';
                    }
                } catch (e) {}
            }
            setInterval(checkDashLive, 6000);
        })();
        </script>
        <div class="topbar">
            <!-- Pesan Notifikasi -->
            <?php if (!empty($message)): ?>
                <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-danger' ?>" style="margin: 10px 0; padding: 10px; border-radius: 5px;">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
            <div class="topbar-heading" style="position: relative; overflow: hidden; padding: 20px; border-radius: 16px; background: linear-gradient(135deg, #ffffff 0%, #f0f4f3 100%);">
                <div style="position: absolute; right: -20px; top: 50%; transform: translateY(-50%); opacity: 0.35; z-index: 0;">
                    <?php if (!empty($foto_siswa)): ?>
                        <img src="../../<?= htmlspecialchars($foto_siswa) ?>" alt="Foto Profile" style="width: 150px; height: 150px; object-fit: cover; border-radius: 50%;">
                    <?php else: ?>
                        <div style="width: 150px; height: 150px; border-radius: 50%; background: white; display: flex; align-items: center; justify-content: center; color: #0b6e63; font-size: 4rem;">
                            <i class="bi bi-person"></i>
                        </div>
                    <?php endif; ?>
                </div>
                <div style="position: relative; z-index: 1; color: #0a4d46;">
                <?php
$imt_bg_color = '#fff3cd';
$imt_text_color = '#856404';
if ($imt_status === 'Berat badan normal') {
    $imt_bg_color = '#d4edda';
    $imt_text_color = '#155724';
} elseif ($imt_status === 'Berat badan kurang') {
    $imt_bg_color = '#cce5ff';
    $imt_text_color = '#004085';
} elseif ($imt_status === 'Berat badan berlebih') {
    $imt_bg_color = '#fff3cd';
    $imt_text_color = '#856404';
} elseif ($imt_status === 'Obesitas') {
    $imt_bg_color = '#f8d7da';
    $imt_text_color = '#721c24';
}
?>
                <h1 style="color: #0a4d46; margin: 0; line-height: 1.3;">
                    <div>Selamat datang,</div>
                    <div style="font-weight: 700;"><?= htmlspecialchars($nama_siswa) ?>!</div>
                </h1>
                <div style="margin-top: 60px;">
                    <span style="font-size: 0.9rem; font-weight: 600; padding: 6px 12px; border-radius: 999px; background: <?= $imt_bg_color ?>; color: <?= $imt_text_color ?>; display: inline-block;">Status IMT: <?= htmlspecialchars($imt_status) ?><?= $imt_score !== null ? ' (' . number_format($imt_score, 2) . ')' : '' ?></span>
                </div>
                </div>
            </div>
        </div>

        <?php if ($is_satgas): ?>
        <div id="panel-satgas-siswa" style="background: #fff; border-radius: 16px; overflow: hidden; margin-bottom: 24px; box-shadow: 0 10px 26px rgba(6, 95, 70, 0.14); border: 1.5px solid #a7f3d0;">
            <div style="background: linear-gradient(125deg, #043326 0%, #065f46 55%, #0f766e 100%); color: #fff; padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                <div>
                    <div style="display:inline-flex; align-items:center; gap:6px; padding:4px 11px; border-radius:999px; background:rgba(251,191,36,0.22); border:1px solid rgba(251,191,36,0.45); color:#fde68a; font-size:0.75rem; font-weight:700; margin-bottom:7px;">
                        <i class="bi bi-shield-fill-check"></i> TUGAS TAMBAHAN SATGAS KEDISIPLINAN
                    </div>
                    <h3 style="margin:0 0 4px; font-size:1.22rem; color:#fff;">
                        <?= htmlspecialchars($satgas_member['jabatan'] ?? 'Anggota Satgas') ?>
                        <?php if (!empty($satgas_member['regu'])): ?>
                            &bull; <?= htmlspecialchars($satgas_member['regu']) ?>
                        <?php endif; ?>
                    </h3>
                    <p style="margin:0; font-size:0.86rem; color:rgba(255,255,255,0.85);">
                        Kamu memiliki wewenang mencatat pelanggaran tata tertib siswa. Tercatat hari ini: <strong><?= $satgas_catat_hari_ini ?> laporan</strong>.
                    </p>
                </div>
                <div style="display:flex; gap:10px; flex-wrap:wrap;">
                    <a href="../../dashboard/satgas/index.php" style="display:inline-flex; align-items:center; gap:8px; padding:10px 16px; border-radius:11px; background:#f59e0b; color:#fff; text-decoration:none; font-weight:700; font-size:0.88rem; box-shadow:0 6px 14px rgba(217,119,6,0.28);">
                        <i class="bi bi-box-arrow-up-right"></i> Portal Satgas Lengkap
                    </a>
                    <a href="../../dashboard/satgas/index.php?tab=riwayat" style="display:inline-flex; align-items:center; gap:7px; padding:10px 14px; border-radius:11px; background:rgba(255,255,255,0.16); color:#fff; border:1px solid rgba(255,255,255,0.28); text-decoration:none; font-weight:700; font-size:0.86rem;">
                        <i class="bi bi-clipboard2-check"></i> Riwayat Saya
                    </a>
                </div>
            </div>

            <div style="padding: 20px 24px;">
                <h4 style="margin: 0 0 12px; color: #065f46; font-size: 1.02rem; display:flex; align-items:center; gap:7px;">
                    <i class="bi bi-journal-plus"></i> Catat Pelanggaran Siswa
                </h4>

                <?php if ($satgas_msg !== ''): ?>
                    <div style="padding: 11px 14px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; font-size: 0.88rem; <?= $satgas_msg_type === 'success' ? 'background:#d1fae5;color:#065f46;border:1px solid #a7f3d0;' : 'background:#fee2e2;color:#991b1b;border:1px solid #fecaca;' ?>">
                        <?= htmlspecialchars($satgas_msg) ?>
                    </div>
                <?php endif; ?>

                <!-- LANGKAH 1: CARI & PILIH SISWA PELANGGAR -->
                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size:0.84rem; font-weight:700; color:#0a4d46; margin-bottom:6px;">Cari &amp; Pilih Siswa yang Melanggar</label>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <select id="sg_filter_kelas" class="bk-input" style="flex:0 1 180px;" onchange="cariPelanggarDashboard()">
                            <option value="0">Semua Kelas</option>
                            <?php foreach ($satgas_kelas_list as $kl): ?>
                                <option value="<?= (int)$kl['id_kelas'] ?>"><?= htmlspecialchars($kl['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="search" id="sg_cari_nama" class="bk-input" style="flex:1 1 220px;" placeholder="Ketik nama siswa atau NIS lalu tekan Cari..." onkeydown="if(event.key==='Enter'){event.preventDefault();cariPelanggarDashboard();}">
                        <button type="button" onclick="cariPelanggarDashboard()" class="bk-submit-btn" style="padding:10px 16px;">
                            <i class="bi bi-search"></i> Cari
                        </button>
                    </div>
                    <div id="sg_hasil_box" style="display:none; margin-top:8px; max-height:210px; overflow-y:auto; border:1px solid #cde3df; border-radius:10px; background:#f8fcfb;"></div>
                </div>

                <!-- CARD PELANGGARAN SISWA (MUNCUL SAAT SISWA DIPILIH) -->
                <form method="POST" action="#panel-satgas-siswa" id="formSatgasDash" style="display:none; border:1.5px solid #0b6e63; border-radius:14px; background:#f8fcfb; padding:18px; margin-top:10px;">
                    <input type="hidden" name="submit_satgas_cepat" value="1">
                    <input type="hidden" name="id_siswa_pelanggar" id="sg_id_pelanggar">
                    <input type="hidden" name="foto_bukti_base64" id="sg_foto_bukti_base64">

                    <!-- 1. FOTO & PROFIL SISWA PELANGGAR (VERTIKAL: FOTO DI ATAS, IDENTITAS DI BAWAH) -->
                    <div style="display:flex; flex-direction:column; align-items:center; text-align:center; gap:8px; padding:18px 14px 16px; background:linear-gradient(180deg,#eff8f4 0%,#ffffff 100%); border:1px solid #d7ebe4; border-radius:14px; margin-bottom:16px; overflow:hidden;">
                        <div id="sg_foto_siswa_wrap" style="margin-bottom:2px;"></div>
                        <span style="display:inline-block; padding:3px 11px; border-radius:999px; background:#fee2e2; color:#991b1b; font-size:0.7rem; font-weight:800; letter-spacing:0.04em;">SISWA PELANGGAR</span>
                        <div id="sg_nama_siswa_txt" style="width:100%; font-size:1.05rem; font-weight:800; color:#0a4d46; line-height:1.35; white-space:normal; word-break:break-word; overflow-wrap:anywhere;">-</div>
                        <div id="sg_meta_siswa_txt" style="width:100%; font-size:0.82rem; color:#5b6b6a; line-height:1.4; white-space:normal; word-break:break-word; overflow-wrap:anywhere;">-</div>
                        <button type="button" onclick="resetPilihPelanggarDash()" style="margin-top:4px; border:1px solid #cbd5e1; background:#fff; color:#475569; border-radius:999px; padding:6px 14px; font-size:0.8rem; font-weight:700; cursor:pointer;">
                            <i class="bi bi-arrow-repeat"></i> Ganti Siswa
                        </button>
                    </div>

                    <!-- 2. TANGGAL & 3. TEMPAT -->
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:12px; margin-bottom:14px;">
                        <div>
                            <label style="display:block; font-size:0.84rem; font-weight:700; color:#0a4d46; margin-bottom:5px;">Tanggal <span style="color:#dc2626;">*</span></label>
                            <input type="date" name="tanggal_satgas" class="bk-input" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div>
                            <label style="display:block; font-size:0.84rem; font-weight:700; color:#0a4d46; margin-bottom:5px;">Tempat / Lokasi <span style="color:#dc2626;">*</span></label>
                            <input type="text" name="lokasi_satgas" id="sg_lokasi" class="bk-input" required placeholder="Contoh: Gerbang Utama / Kantin / Koridor">
                        </div>
                    </div>

                    <!-- 4. JENIS PELANGGARAN (+ TAMBAH ITEM) & 5. BOBOT -->
                    <div style="background:#fff; border:1px solid #d7ebe4; border-radius:12px; padding:14px; margin-bottom:14px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; margin-bottom:10px;">
                            <label style="font-size:0.86rem; font-weight:800; color:#0a4d46; margin:0;">
                                Jenis Pelanggaran &amp; Bobot Poin <span style="color:#dc2626;">*</span>
                            </label>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span id="sg_total_bobot_badge" style="padding:4px 11px; border-radius:999px; background:#fee2e2; color:#991b1b; font-size:0.8rem; font-weight:800;">Total Bobot: 5 Poin</span>
                                <button type="button" onclick="tambahItemPelanggaranDash()" style="border:1.5px solid #0b6e63; background:#e8f7f4; color:#0b6e63; border-radius:9px; padding:5px 11px; font-size:0.8rem; font-weight:700; cursor:pointer;">
                                    <i class="bi bi-plus-circle-fill"></i> Tambah Item Pelanggaran
                                </button>
                            </div>
                        </div>
                        <div id="sg_items_container" style="display:grid; gap:10px;"></div>
                    </div>

                    <!-- 6. FOTO BUKTI (WAJIB CAPTURE KAMERA HP + RESIZE KOMPRES KECIL) -->
                    <div style="background:#fff; border:2px dashed #99cfc7; border-radius:12px; padding:14px; text-align:center; margin-bottom:14px;">
                        <div style="font-size:0.86rem; font-weight:800; color:#0a4d46; margin-bottom:8px;">
                            <i class="bi bi-camera-fill"></i> Foto Bukti Pelanggaran <span style="color:#dc2626;">* (Wajib Kamera HP)</span>
                        </div>
                        <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap; margin-bottom:10px;">
                            <button type="button" id="sgBtnOpenCam" onclick="toggleSatgasCamDash()" class="bk-submit-btn" style="padding:8px 14px; font-size:0.84rem;">
                                <i class="bi bi-camera-video"></i> Buka Kamera HP
                            </button>
                            <button type="button" id="sgBtnSwitchCam" onclick="switchSatgasCamDash()" style="display:none; border:1.5px solid #0b6e63; background:#fff; color:#0b6e63; border-radius:10px; padding:8px 12px; font-size:0.84rem; font-weight:700; cursor:pointer;">
                                <i class="bi bi-arrow-left-right"></i> Ganti Kamera
                            </button>
                            <button type="button" id="sgBtnSnapCam" onclick="snapSatgasCamDash()" style="display:none; border:0; background:#d97706; color:#fff; border-radius:10px; padding:8px 14px; font-size:0.84rem; font-weight:700; cursor:pointer;">
                                <i class="bi bi-camera-fill"></i> Jepret Foto
                            </button>
                            <button type="button" id="sgBtnRetakeCam" onclick="retakeSatgasCamDash()" style="display:none; border:1.5px solid #0b6e63; background:#fff; color:#0b6e63; border-radius:10px; padding:8px 12px; font-size:0.84rem; font-weight:700; cursor:pointer;">
                                <i class="bi bi-arrow-repeat"></i> Ambil Ulang
                            </button>
                        </div>
                        <video id="sgCamVideo" autoplay playsinline muted style="display:none; width:100%; max-width:340px; border-radius:11px; background:#0f172a; margin:8px auto;"></video>
                        <canvas id="sgCamCanvas" style="display:none;"></canvas>
                        <img id="sgCamPreview" alt="Preview Bukti Kamera" style="display:none; width:100%; max-width:300px; max-height:240px; object-fit:cover; border-radius:11px; border:2px solid #0b6e63; margin:8px auto 0;">
                        <div id="sgCamHint" style="font-size:0.78rem; color:#64748b; margin-top:6px;">
                            Hanya dapat diambil langsung dari kamera HP (tidak bisa dari galeri/file). Foto otomatis di-resize &amp; dikompres ukuran kecil (&le; 100 KB).
                        </div>
                    </div>

                    <div style="margin-bottom:14px;">
                        <label style="display:block; font-size:0.84rem; font-weight:700; color:#0a4d46; margin-bottom:5px;">Catatan Kronologi (Opsional)</label>
                        <input type="text" name="catatan_satgas" class="bk-input" placeholder="Catatan singkat kejadian di lapangan...">
                    </div>

                    <button type="submit" class="bk-submit-btn" style="width:100%; padding:13px;">
                        <i class="bi bi-send-check-fill"></i> Simpan Laporan Pelanggaran Satgas
                    </button>
                </form>
            </div>
        </div>
        <script>
        const sgMasterPoinOptions = <?= json_encode($satgas_master_poin, JSON_UNESCAPED_UNICODE) ?>;
        let sgCamStream = null;
        let sgCamFacing = 'environment';

        function escapeSgHtml(s) {
            return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
        }

        function cariPelanggarDashboard() {
            const q = (document.getElementById('sg_cari_nama')?.value || '').trim();
            const idk = document.getElementById('sg_filter_kelas')?.value || '0';
            const box = document.getElementById('sg_hasil_box');
            box.style.display = 'block';
            box.innerHTML = '<div style="padding:10px; text-align:center; color:#64748b; font-size:0.85rem;">Mencari siswa...</div>';
            fetch('../../dashboard/satgas/ajax_satgas.php?action=cari_siswa&q=' + encodeURIComponent(q) + '&id_kelas=' + encodeURIComponent(idk))
                .then(r => r.json())
                .then(res => {
                    const list = (res && res.data) ? res.data : [];
                    if (list.length === 0) {
                        box.innerHTML = '<div style="padding:10px; text-align:center; color:#64748b; font-size:0.85rem;">Siswa tidak ditemukan.</div>';
                        return;
                    }
                    window._sgSearchCache = list;
                    box.innerHTML = list.map((s, idx) => `
                        <div onclick="pilihPelanggarDashByIdx(${idx})" style="padding:9px 12px; border-bottom:1px solid #e2efed; cursor:pointer; display:flex; align-items:center; justify-content:space-between; gap:10px; font-size:0.86rem;">
                            <div style="display:flex; align-items:center; gap:9px;">
                                ${s.foto_rel
                                    ? `<img src="../../${escapeSgHtml(s.foto_rel)}" style="width:34px;height:34px;border-radius:50%;object-fit:cover;border:1px solid #cbd5e1;">`
                                    : `<span style="width:34px;height:34px;border-radius:50%;background:#e6f4f1;color:#0b6e63;display:inline-flex;align-items:center;justify-content:center;"><i class="bi bi-person-fill"></i></span>`}
                                <span><strong>${escapeSgHtml(s.nama_siswa)}</strong> <span style="color:#64748b;">(${escapeSgHtml(s.nama_kelas || '-')})</span></span>
                            </div>
                            <span style="color:#64748b; font-size:0.78rem;">NIS: ${escapeSgHtml(s.nis || '-')}</span>
                        </div>
                    `).join('');
                })
                .catch(() => {
                    box.innerHTML = '<div style="padding:10px; text-align:center; color:#dc2626; font-size:0.85rem;">Gagal mencari siswa.</div>';
                });
        }

        function pilihPelanggarDashByIdx(idx) {
            const s = (window._sgSearchCache || [])[idx];
            if (!s) return;
            document.getElementById('sg_id_pelanggar').value = s.id_siswa;
            document.getElementById('sg_nama_siswa_txt').textContent = s.nama_siswa || '-';
            document.getElementById('sg_meta_siswa_txt').textContent = (s.nama_kelas || '-') + (s.nama_jurusan ? ' • ' + s.nama_jurusan : '') + ' • NIS: ' + (s.nis || '-');

            const fotoWrap = document.getElementById('sg_foto_siswa_wrap');
            if (s.foto_rel) {
                fotoWrap.innerHTML = `<img src="../../${escapeSgHtml(s.foto_rel)}" alt="Foto Siswa" style="width:96px;height:116px;object-fit:cover;border-radius:14px;border:2px solid #0b6e63;box-shadow:0 4px 12px rgba(6,95,70,0.12);">`;
            } else {
                fotoWrap.innerHTML = `<div style="width:96px;height:116px;border-radius:14px;background:#e6f4f1;color:#0b6e63;display:flex;flex-direction:column;align-items:center;justify-content:center;border:1px solid #cde3df;"><i class="bi bi-person-fill" style="font-size:2.4rem;"></i><span style="font-size:0.68rem;font-weight:600;">Tanpa Foto</span></div>`;
            }

            document.getElementById('sg_hasil_box').style.display = 'none';
            document.getElementById('formSatgasDash').style.display = 'block';

            const container = document.getElementById('sg_items_container');
            if (container.children.length === 0) {
                tambahItemPelanggaranDash();
            }
        }

        function resetPilihPelanggarDash() {
            stopSatgasCamDash();
            document.getElementById('sg_id_pelanggar').value = '';
            document.getElementById('formSatgasDash').style.display = 'none';
            document.getElementById('sg_cari_nama').focus();
        }

        function tambahItemPelanggaranDash() {
            const container = document.getElementById('sg_items_container');
            const row = document.createElement('div');
            row.className = 'sg-item-row';

            const hasMaster = sgMasterPoinOptions.length > 0;
            let opts = '<option value="">-- Pilih Jenis Pelanggaran (Pedoman Kesiswaan) --</option>';
            sgMasterPoinOptions.forEach(mp => {
                const kat = mp.kategori ? '[' + escapeSgHtml(mp.kategori) + '] ' : '';
                opts += `<option value="${escapeSgHtml(mp.keterangan)}" data-poin="${parseInt(mp.poin, 10) || 0}">${kat}${escapeSgHtml(mp.keterangan)} (${mp.poin} poin)</option>`;
            });
            if (!hasMaster) {
                opts += '<option value="__custom__">+ Lainnya (Ketik Manual)</option>';
            }

            row.innerHTML = `
                <div>
                    <select class="bk-input sg-sel-master" style="margin-bottom:6px; padding:9px 10px; font-size:0.86rem;" onchange="onSelectMasterItemDash(this)" required>${opts}</select>
                    <input type="text" name="keterangan_item[]" class="bk-input sg-inp-ket" style="padding:9px 10px; font-size:0.86rem; ${hasMaster ? 'background:#f8fafc;' : ''}" ${hasMaster ? 'readonly' : ''} required placeholder="Pilih jenis pelanggaran di atas...">
                </div>
                <div>
                    <input type="number" name="poin_item[]" class="bk-input sg-inp-poin" style="padding:9px 8px; font-size:0.88rem; text-align:center; font-weight:800; color:#b91c1c; ${hasMaster ? 'background:#f1f5f9;' : ''}" min="0" max="500" value="0" ${hasMaster ? 'readonly' : ''} required oninput="hitungTotalBobotDash()">
                    <div style="font-size:0.7rem; color:#64748b; text-align:center; margin-top:2px; font-weight:600;">Bobot Poin</div>
                </div>
                <div>
                    <button type="button" onclick="hapusItemPelanggaranDash(this)" style="border:0; background:#fee2e2; color:#991b1b; width:36px; height:38px; border-radius:10px; cursor:pointer; font-weight:800; font-size:1.05rem;" title="Hapus item">&times;</button>
                </div>
            `;
            container.appendChild(row);
            hitungTotalBobotDash();
        }

        function onSelectMasterItemDash(sel) {
            const row = sel.closest('.sg-item-row');
            const ket = row.querySelector('.sg-inp-ket');
            const poin = row.querySelector('.sg-inp-poin');
            const opt = sel.options[sel.selectedIndex];
            if (sel.value === '__custom__') {
                ket.value = '';
                ket.focus();
            } else if (sel.value !== '') {
                ket.value = sel.value;
                poin.value = opt.getAttribute('data-poin') || 5;
            }
            hitungTotalBobotDash();
        }

        function hapusItemPelanggaranDash(btn) {
            const container = document.getElementById('sg_items_container');
            if (container.children.length <= 1) {
                alert('Minimal harus ada 1 item pelanggaran.');
                return;
            }
            btn.closest('.sg-item-row').remove();
            hitungTotalBobotDash();
        }

        function hitungTotalBobotDash() {
            let total = 0;
            document.querySelectorAll('#sg_items_container .sg-inp-poin').forEach(inp => {
                total += Math.max(0, parseInt(inp.value, 10) || 0);
            });
            const badge = document.getElementById('sg_total_bobot_badge');
            if (badge) badge.textContent = 'Total Bobot: ' + total + ' Poin';
        }

        function stopSatgasCamDash() {
            if (sgCamStream) {
                sgCamStream.getTracks().forEach(t => t.stop());
                sgCamStream = null;
            }
            const v = document.getElementById('sgCamVideo');
            if (v) { v.srcObject = null; v.style.display = 'none'; }
            if (document.getElementById('sgBtnSnapCam')) document.getElementById('sgBtnSnapCam').style.display = 'none';
            if (document.getElementById('sgBtnSwitchCam')) document.getElementById('sgBtnSwitchCam').style.display = 'none';
            if (document.getElementById('sgBtnOpenCam')) document.getElementById('sgBtnOpenCam').innerHTML = '<i class="bi bi-camera-video"></i> Buka Kamera HP';
        }

        async function startSatgasCamDash() {
            stopSatgasCamDash();
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Kamera langsung tidak tersedia pada koneksi ini. Pastikan halaman diakses melalui HTTPS dan izin kamera aktif.');
                return;
            }
            try {
                let stream;
                try {
                    stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: sgCamFacing }, width: { ideal: 960 }, height: { ideal: 720 } },
                        audio: false
                    });
                } catch (e) {
                    stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                }
                sgCamStream = stream;
                const v = document.getElementById('sgCamVideo');
                v.srcObject = stream;
                v.style.display = 'block';
                document.getElementById('sgBtnSnapCam').style.display = 'inline-flex';
                document.getElementById('sgBtnSwitchCam').style.display = 'inline-flex';
                document.getElementById('sgBtnOpenCam').innerHTML = '<i class="bi bi-x-circle"></i> Tutup Kamera';
            } catch (err) {
                alert('Gagal membuka kamera HP (' + err.message + '). Pastikan izin kamera diizinkan.');
            }
        }

        function toggleSatgasCamDash() {
            if (sgCamStream) stopSatgasCamDash();
            else startSatgasCamDash();
        }

        function switchSatgasCamDash() {
            sgCamFacing = sgCamFacing === 'environment' ? 'user' : 'environment';
            startSatgasCamDash();
        }

        function snapSatgasCamDash() {
            const v = document.getElementById('sgCamVideo');
            const c = document.getElementById('sgCamCanvas');
            if (!v || !v.videoWidth) return;

            const maxDim = 640;
            let w = v.videoWidth, h = v.videoHeight;
            if (w > maxDim || h > maxDim) {
                if (w >= h) { h = Math.round((h * maxDim) / w); w = maxDim; }
                else { w = Math.round((w * maxDim) / h); h = maxDim; }
            }
            c.width = w; c.height = h;
            c.getContext('2d').drawImage(v, 0, 0, w, h);

            const qualities = [0.65, 0.55, 0.45, 0.35];
            let dataUrl = '';
            let sizeKb = 0;
            for (let i = 0; i < qualities.length; i++) {
                dataUrl = c.toDataURL('image/jpeg', qualities[i]);
                sizeKb = Math.round((dataUrl.length * 0.75) / 1024);
                if (sizeKb <= 100) break;
            }
            document.getElementById('sg_foto_bukti_base64').value = dataUrl;
            const prev = document.getElementById('sgCamPreview');
            prev.src = dataUrl;
            prev.style.display = 'block';
            document.getElementById('sgBtnRetakeCam').style.display = 'inline-flex';
            document.getElementById('sgCamHint').textContent = 'Foto kamera siap dikirim (' + sizeKb + ' KB, ' + w + 'x' + h + ' px).';
            stopSatgasCamDash();
        }

        function retakeSatgasCamDash() {
            document.getElementById('sg_foto_bukti_base64').value = '';
            startSatgasCamDash();
        }

        const formSgDash = document.getElementById('formSatgasDash');
        if (formSgDash) {
            formSgDash.addEventListener('submit', function (e) {
                if (!document.getElementById('sg_id_pelanggar').value) {
                    e.preventDefault();
                    alert('Silakan pilih siswa pelanggar terlebih dahulu.');
                    return;
                }
                if (!(document.getElementById('sg_foto_bukti_base64').value || '').trim()) {
                    e.preventDefault();
                    alert('Foto bukti wajib diambil langsung menggunakan kamera HP sebelum menyimpan laporan.');
                    return;
                }
            });
        }
        window.addEventListener('beforeunload', stopSatgasCamDash);
        </script>
        <?php endif; ?>

        <!-- 1. STATUS PRESENSI HARI INI -->
        <?php
        $st_today_raw = $presensi_hari_ini ? strtolower(trim((string)($presensi_hari_ini['status'] ?? ''))) : '';
        $st_today_lbl = 'Belum Tercatat';
        $st_today_bg  = '#f1f5f9';
        $st_today_fg  = '#475569';
        $st_today_ico = 'bi-clock-history';
        if ($st_today_raw === 'hadir') {
            $st_today_lbl = 'Hadir';
            $st_today_bg  = '#d1fae5';
            $st_today_fg  = '#065f46';
            $st_today_ico = 'bi-check-circle-fill';
        } elseif ($st_today_raw === 'izin') {
            $st_today_lbl = 'Izin';
            $st_today_bg  = '#dbeafe';
            $st_today_fg  = '#1e40af';
            $st_today_ico = 'bi-info-circle-fill';
        } elseif ($st_today_raw === 'sakit') {
            $st_today_lbl = 'Sakit';
            $st_today_bg  = '#fef3c7';
            $st_today_fg  = '#92400e';
            $st_today_ico = 'bi-bandaid-fill';
        } elseif ($st_today_raw === 'alpa' || $st_today_raw === 'alfa') {
            $st_today_lbl = 'Alpa';
            $st_today_bg  = '#fee2e2';
            $st_today_fg  = '#991b1b';
            $st_today_ico = 'bi-x-circle-fill';
        }
        $bulan_indo_today = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $tgl_today_indo = (int)date('j') . ' ' . $bulan_indo_today[(int)date('n')] . ' ' . date('Y');
        ?>
        <div class="attendance-today-card" style="background: #fff; border-radius: 16px; padding: 22px 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08); margin-bottom: 24px; border-left: 5px solid #0b6e63; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
            <div>
                <h3 style="margin: 0; color: #0d544d; font-size: 1.25rem; display: flex; align-items: center; gap: 8px;">
                    <i class="bi bi-calendar2-check-fill" style="color: #0b6e63;"></i> Status Presensi Hari Ini
                </h3>
                <p style="margin: 5px 0 0; color: #5b6b6a; font-size: 0.9rem;">
                    <?= htmlspecialchars($tgl_today_indo) ?>
                    <?php if (!empty($presensi_hari_ini['waktu_kirim'])): ?>
                        &bull; Tercatat pukul <?= date('H:i', strtotime($presensi_hari_ini['waktu_kirim'])) ?> WIB
                    <?php endif; ?>
                </p>
            </div>
            <div>
                <span style="display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; border-radius: 999px; font-size: 1rem; font-weight: 800; background: <?= $st_today_bg ?>; color: <?= $st_today_fg ?>;">
                    <i class="bi <?= $st_today_ico ?>"></i> <?= htmlspecialchars($st_today_lbl) ?>
                </span>
            </div>
        </div>

        <!-- 2. PRESENSI KUMULATIF -->
        <div class="attendance-card" style="background: #fff; border-radius: 16px; padding: 24px; box-shadow: 0 8px 24px rgba(15, 39, 40, 0.08); margin-bottom: 24px;">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px;">
                <div>
                    <h3 style="margin: 0; color: #0d544d; font-size: 1.3rem;">Presensi Kumulatif</h3>
                    <p style="margin: 5px 0 0; color: #5b6b6a; font-size: 0.9rem;">Rekap kehadiran bulan ini (<?= date('F Y') ?>)</p>
                </div>
                <div style="text-align: right;">
                    <div style="font-size: 2.5rem; font-weight: 700; color: #0b6e63;"><?= $persentase_hadir ?>%</div>
                    <div style="font-size: 0.85rem; color: #5b6b6a;">Kehadiran</div>
                </div>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 15px;">
                <div style="text-align: center; padding: 15px; background: #d4edda; border-radius: 12px;">
                    <div style="font-size: 1.8rem; font-weight: 700; color: #155724;"><?= $stat_hadir ?></div>
                    <div style="font-size: 0.85rem; color: #155724; margin-top: 5px;">Hadir</div>
                </div>
                <div style="text-align: center; padding: 15px; background: #cce5ff; border-radius: 12px;">
                    <div style="font-size: 1.8rem; font-weight: 700; color: #004085;"><?= $stat_izin ?></div>
                    <div style="font-size: 0.85rem; color: #004085; margin-top: 5px;">Izin</div>
                </div>
                <div style="text-align: center; padding: 15px; background: #fff3cd; border-radius: 12px;">
                    <div style="font-size: 1.8rem; font-weight: 700; color: #856404;"><?= $stat_sakit ?></div>
                    <div style="font-size: 0.85rem; color: #856404; margin-top: 5px;">Sakit</div>
                </div>
                <div style="text-align: center; padding: 15px; background: #f8d7da; border-radius: 12px;">
                    <div style="font-size: 1.8rem; font-weight: 700; color: #721c24;"><?= $stat_alpa ?></div>
                    <div style="font-size: 0.85rem; color: #721c24; margin-top: 5px;">Alpa</div>
                </div>
            </div>
            <div style="margin-top: 15px; text-align: center; color: #5b6b6a; font-size: 0.9rem;">
                Total: <strong><?= $total_hari ?></strong> hari absensi tercatat
            </div>
        </div>
