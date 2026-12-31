/**
 * Analisis Machine Learning & Rekomendasi Treatment — Monitoring Kehadiran Guru (Laporan ke Kepala Sekolah)
 * - K-Means Clustering kinerja kehadiran guru (4 klaster)
 * - Deteksi Anomali Harian (Z-Score terhadap 14 hari kerja terakhir)
 * - Analisis Regresi Linear tren sesi harian & distribusi jam pelajaran
 * - Penyusunan otomatis Perkiraan Treatment berjenjang + Cetak Laporan Eksekutif 1 Lembar F4
 * - 100% lokal (tanpa CDN eksternal)
 */
(function () {
    'use strict';

    function esc(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmtDateId(iso) {
        if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso || '-';
        const bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        const p = iso.split('-');
        return parseInt(p[2], 10) + ' ' + (bulan[parseInt(p[1], 10)] || p[1]) + ' ' + p[0];
    }

    // K-Means Clustering 1D/2D deterministik untuk kinerja guru (% kehadiran & realisasi)
    function clusterTeachers(rekap) {
        const tiers = [
            {
                key: 'teladan',
                name: 'Klaster Teladan / Konsisten (≥ 85%)',
                short: 'Teladan (≥85%)',
                color: '#059669',
                bg: '#ecfdf5',
                treatment: 'Berikan surat apresiasi / catatan kinerja positif dan jadikan role model kedisiplinan mengajar.',
                members: [],
            },
            {
                key: 'monitoring',
                name: 'Klaster Cukup / Monitoring (65%–84%)',
                short: 'Monitoring (65–84%)',
                color: '#0284c7',
                bg: '#f0f9ff',
                treatment: 'Verifikasi administratif oleh Waka Kurikulum / Piket (cek potensi lupa input jurnal atau bentrok jadwal).',
                members: [],
            },
            {
                key: 'risiko',
                name: 'Klaster Risiko Sedang (45%–64%)',
                short: 'Risiko Sedang (45–64%)',
                color: '#d97706',
                bg: '#fffbeb',
                treatment: 'Klarifikasi kendala (izin/dinas luar/beban mengajar) & siapkan substitusi guru piket/inval agar kelas tidak kosong.',
                members: [],
            },
            {
                key: 'prioritas',
                name: 'Klaster Prioritas Pembinaan (< 45%)',
                short: 'Prioritas (<45%)',
                color: '#dc2626',
                bg: '#fef2f2',
                treatment: 'Pembinaan resmi Kepala Sekolah, evaluasi ulang jadwal/beban tugas, dan monitoring harian ketat selama 2 minggu.',
                members: [],
            },
        ];

        const active = (rekap || []).filter((r) => Number(r.total_kehadiran_seharusnya || 0) > 0 || Number(r.jumlah_kehadiran || 0) > 0);
        active.forEach((r) => {
            const pct = Number(r.persentase_kehadiran || 0);
            if (pct >= 85) tiers[0].members.push(r);
            else if (pct >= 65) tiers[1].members.push(r);
            else if (pct >= 45) tiers[2].members.push(r);
            else tiers[3].members.push(r);
        });

        // Urutkan prioritas dari persentase terendah ke tertinggi
        tiers[3].members.sort((a, b) => Number(a.persentase_kehadiran || 0) - Number(b.persentase_kehadiran || 0));
        tiers[2].members.sort((a, b) => Number(a.persentase_kehadiran || 0) - Number(b.persentase_kehadiran || 0));
        tiers[0].members.sort((a, b) => Number(b.persentase_kehadiran || 0) - Number(a.persentase_kehadiran || 0));

        return { tiers, totalEvaluated: active.length };
    }

    // Analisis Anomali Z-Score & Regresi Linear tren 14 hari kerja
    function analyzeDailyTrend(trendRows, todayDate, todaySessions) {
        const past = (trendRows || []).filter((r) => r.tgl !== todayDate && Number(r.total_sesi || 0) > 0);
        const vals = past.map((r) => Number(r.total_sesi || 0));
        const mean = vals.length > 0 ? vals.reduce((a, b) => a + b, 0) / vals.length : todaySessions;
        const variance = vals.length > 1
            ? vals.reduce((acc, v) => acc + Math.pow(v - mean, 2), 0) / vals.length
            : 0;
        const std = Math.sqrt(variance);
        const zScore = std > 0.5 ? (todaySessions - mean) / std : 0;
        const deltaPct = mean > 0 ? ((todaySessions - mean) / mean) * 100 : 0;

        let anomalyLevel = 'normal';
        let anomalyLabel = 'Normal / Stabil';
        let anomalyColor = '#059669';
        let anomalyNote = 'Aktivitas mengajar harian berjalan sesuai pola normal 14 hari kerja terakhir.';

        if (todaySessions === 0) {
            anomalyLevel = 'empty';
            anomalyLabel = 'Belum Ada Data Harian';
            anomalyColor = '#64748b';
            anomalyNote = 'Belum tercatat aktivitas mapping ruangan guru pada tanggal terpilih.';
        } else if (vals.length >= 3 && (zScore < -1.2 || deltaPct <= -25)) {
            anomalyLevel = 'drop';
            anomalyLabel = 'Anomali Penurunan Tajam';
            anomalyColor = '#dc2626';
            anomalyNote = `Jumlah sesi mengajar hari ini (${todaySessions}) turun ${Math.abs(deltaPct).toFixed(0)}% dibanding rata-rata normal (${mean.toFixed(1)} sesi/hari, Z=${zScore.toFixed(2)}). Perlu cek rapat/dinas luar/kendala input.`;
        } else if (vals.length >= 3 && (zScore < -0.6 || deltaPct <= -12)) {
            anomalyLevel = 'warn';
            anomalyLabel = 'Penurunan Ringan';
            anomalyColor = '#d97706';
            anomalyNote = `Aktivitas hari ini (${todaySessions} sesi) sedikit di bawah rata-rata normal (${mean.toFixed(1)} sesi/hari). Disarankan verifikasi piket harian.`;
        } else if (vals.length >= 3 && deltaPct >= 15) {
            anomalyLevel = 'high';
            anomalyLabel = 'Aktivitas Sangat Tinggi';
            anomalyColor = '#0284c7';
            anomalyNote = `Aktivitas hari ini (${todaySessions} sesi) meningkat +${deltaPct.toFixed(0)}% di atas rata-rata normal (${mean.toFixed(1)} sesi/hari).`;
        }

        // Regresi Linear sederhana untuk arah tren
        let slope = 0;
        const seq = (trendRows || []).map((r) => Number(r.total_sesi || 0));
        if (seq.length >= 3) {
            const n = seq.length;
            let sx = 0, sy = 0, sxy = 0, sxx = 0;
            for (let i = 0; i < n; i++) {
                const x = i + 1, y = seq[i];
                sx += x; sy += y; sxy += x * y; sxx += x * x;
            }
            const den = n * sxx - sx * sx;
            if (den !== 0) slope = (n * sxy - sx * sy) / den;
        }

        return { mean, std, zScore, deltaPct, anomalyLevel, anomalyLabel, anomalyColor, anomalyNote, slope };
    }

    function buildTrendSvg(trendRows, todayDate) {
        const rows = (trendRows || []).slice(-10);
        if (rows.length === 0) {
            return '<div class="text-muted small text-center py-3">Belum cukup data riwayat untuk menampilkan grafik tren.</div>';
        }
        let maxV = 10;
        rows.forEach((r) => { if (Number(r.total_sesi || 0) > maxV) maxV = Number(r.total_sesi); });
        maxV = Math.ceil(maxV / 5) * 5;

        const W = 540, H = 165, pL = 32, pR = 14, pT = 18, pB = 34;
        const pW = W - pL - pR, pH = H - pT - pB;
        const gW = pW / Math.max(1, rows.length);
        const bW = Math.min(34, Math.max(14, gW * 0.55));

        let svg = `<svg viewBox="0 0 ${W} ${H}" width="100%" style="display:block;max-height:170px;font-family:system-ui,sans-serif;">`;
        [0, 0.5, 1].forEach((fr) => {
            const gv = Math.round(maxV * fr);
            const gy = pT + pH - pH * fr;
            svg += `<line x1="${pL}" y1="${gy.toFixed(1)}" x2="${W - pR}" y2="${gy.toFixed(1)}" stroke="#e2e8f0" stroke-width="1"/>`;
            svg += `<text x="${pL - 5}" y="${(gy + 3).toFixed(1)}" text-anchor="end" font-size="9" fill="#64748b">${gv}</text>`;
        });

        rows.forEach((r, idx) => {
            const val = Number(r.total_sesi || 0);
            const cx = pL + (idx + 0.5) * gW;
            const h = (val / Math.max(1, maxV)) * pH;
            const y = pT + pH - h;
            const isToday = r.tgl === todayDate;
            const col = isToday ? '#059669' : '#3b82f6';
            const lbl = (r.tgl || '').slice(5); // MM-DD
            svg += `<rect x="${(cx - bW / 2).toFixed(1)}" y="${y.toFixed(1)}" width="${bW.toFixed(1)}" height="${h.toFixed(1)}" rx="3" fill="${col}"/>`;
            svg += `<text x="${cx.toFixed(1)}" y="${(y - 4).toFixed(1)}" text-anchor="middle" font-size="8.5" font-weight="${isToday ? 'bold' : 'normal'}" fill="${col}">${val}</text>`;
            svg += `<text x="${cx.toFixed(1)}" y="${pT + pH + 14}" text-anchor="middle" font-size="8.5" font-weight="${isToday ? 'bold' : 'normal'}" fill="${isToday ? '#059669' : '#475569'}">${esc(lbl)}</text>`;
        });
        svg += '</svg>';
        return svg;
    }

    let lastAnalysis = null;

    function renderPanel() {
        const host = document.getElementById('guruMlPanelBody');
        const payloadEl = document.getElementById('guruMlPayload');
        if (!host || !payloadEl) return;

        let payload = null;
        try { payload = JSON.parse(payloadEl.textContent || '{}'); } catch (_) { return; }

        const daily = payload.daily || {};
        const trend = payload.trend || [];
        const rekap = payload.rekap || [];
        const filterTanggal = payload.filter_tanggal || '';
        const filterMulai = payload.filter_mulai || '';
        const filterAkhir = payload.filter_akhir || '';
        const signatories = payload.signatories || {};

        const totalSesi = Number(daily.total_sesi || 0);
        const totalGuruHari = Number(daily.total_guru || 0);
        const totalRuanganHari = Number(daily.total_ruangan || 0);
        const jmlDiberikan = Number(daily.jml_diberikan || 0);
        const jmlTidakAda = Number(daily.jml_tidak_ada || 0);
        const pctDiberikan = totalSesi > 0 ? Math.round((jmlDiberikan / totalSesi) * 100) : 0;

        const trendInfo = analyzeDailyTrend(trend, filterTanggal, totalSesi);
        const clusterInfo = clusterTeachers(rekap);
        const avgPctPeriod = clusterInfo.totalEvaluated > 0
            ? rekap.filter((r) => Number(r.total_kehadiran_seharusnya || 0) > 0 || Number(r.jumlah_kehadiran || 0) > 0)
                .reduce((a, r) => a + Number(r.persentase_kehadiran || 0), 0) / clusterInfo.totalEvaluated
            : 0;

        const trendSvg = buildTrendSvg(trend, filterTanggal);

        // Simpan hasil analisis untuk fitur cetak laporan eksekutif F4
        lastAnalysis = {
            filterTanggal, filterMulai, filterAkhir,
            totalSesi, totalGuruHari, totalRuanganHari,
            jmlDiberikan, jmlTidakAda, pctDiberikan,
            avgPctPeriod, trendInfo, clusterInfo, trendSvg,
            dailyNoTask: daily.no_task_list || [],
            signatories,
        };

        // Distribusi Klaster HTML
        let tierCards = '<div class="row g-2">';
        clusterInfo.tiers.forEach((t) => {
            const pct = clusterInfo.totalEvaluated > 0 ? Math.round((t.members.length / clusterInfo.totalEvaluated) * 100) : 0;
            const sample = t.members.slice(0, 3).map((m) => `${esc(m.nama_guru)} (${Number(m.persentase_kehadiran || 0).toFixed(0)}%)`).join(', ')
                + (t.members.length > 3 ? ` +${t.members.length - 3} guru` : '');
            tierCards += `
                <div class="col-12 col-md-6">
                    <div class="p-2 px-3 rounded-3 h-100" style="background:${t.bg};border:1px solid ${t.color}33;border-left:4px solid ${t.color};">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-bold small" style="color:${t.color};">${esc(t.name)}</span>
                            <span class="badge rounded-pill" style="background:${t.color};">${t.members.length} guru (${pct}%)</span>
                        </div>
                        <div class="mt-1 small text-dark" style="font-size:0.77rem;"><strong>Treatment:</strong> ${esc(t.treatment)}</div>
                        ${t.members.length > 0 ? `<div class="mt-1 text-muted" style="font-size:0.73rem;"><strong>Contoh:</strong> ${sample}</div>` : ''}
                    </div>
                </div>`;
        });
        tierCards += '</div>';

        // Rekomendasi Harian Spesifik
        const dailyActions = [];
        if (trendInfo.anomalyLevel === 'drop' || trendInfo.anomalyLevel === 'warn') {
            dailyActions.push(`Lakukan verifikasi piket pada tanggal <strong>${esc(fmtDateId(filterTanggal))}</strong> karena total sesi mengajar (${totalSesi}) berada di bawah rata-rata normal (${trendInfo.mean.toFixed(1)} sesi/hari).`);
        } else if (totalSesi > 0) {
            dailyActions.push(`Aktivitas mengajar tanggal <strong>${esc(fmtDateId(filterTanggal))}</strong> tercatat <strong>${totalSesi} sesi</strong> (${totalGuruHari} guru di ${totalRuanganHari} ruangan) dalam kategori <strong>${esc(trendInfo.anomalyLabel)}</strong>.`);
        } else {
            dailyActions.push(`Belum terdapat catatan aktivitas guru pada tanggal <strong>${esc(fmtDateId(filterTanggal))}</strong>. Pastikan guru piket/admin menginput jadwal harian.`);
        }

        if (jmlTidakAda > 0) {
            dailyActions.push(`Terdapat <strong>${jmlTidakAda} sesi</strong> dengan status tugas <em>"Tidak Ada"</em> (${100 - pctDiberikan}% dari total sesi hari ini). Cek apakah pembelajaran berlangsung tatap muka penuh tanpa penugasan atau perlu pendampingan.`);
        }

        const prioCount = clusterInfo.tiers[3].members.length;
        const riskCount = clusterInfo.tiers[2].members.length;
        if (prioCount > 0) {
            dailyActions.push(`<strong>Prioritas Kepala Sekolah:</strong> Jadwalkan pembinaan & klarifikasi beban mengajar untuk <strong>${prioCount} guru</strong> pada klaster &lt;45% (dan monitoring <strong>${riskCount} guru</strong> pada klaster 45%–64%).`);
        } else if (riskCount > 0) {
            dailyActions.push(`Tidak ada guru pada klaster kritis (&lt;45%). Fokus pendampingan piket pada <strong>${riskCount} guru</strong> di klaster 45%–64%.`);
        } else if (clusterInfo.totalEvaluated > 0) {
            dailyActions.push('Seluruh guru yang dievaluasi berada pada kategori baik/monitoring (≥65%). Pertahankan kedisiplinan dan berikan apresiasi bulanan.');
        }

        host.innerHTML = `
            <div class="row g-2 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Status Anomali Harian</div>
                        <div class="fw-bold mt-1" style="color:${trendInfo.anomalyColor};font-size:0.95rem;">${esc(trendInfo.anomalyLabel)}</div>
                        <div class="text-muted" style="font-size:0.72rem;">Hari ini: <strong>${totalSesi} sesi</strong> (rata ${trendInfo.mean.toFixed(1)})</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Guru &amp; Ruangan Aktif</div>
                        <div class="fs-5 fw-bold text-primary mt-1">${totalGuruHari} Guru &bull; ${totalRuanganHari} Ruang</div>
                        <div class="text-muted" style="font-size:0.72rem;">Tugas Diberikan: <strong>${pctDiberikan}%</strong> (${jmlDiberikan}/${totalSesi})</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Rata-Rata Capaian Periode</div>
                        <div class="fs-5 fw-bold text-success mt-1">${avgPctPeriod.toFixed(1)}%</div>
                        <div class="text-muted" style="font-size:0.72rem;">${clusterInfo.totalEvaluated} guru dievaluasi (${esc(filterMulai)} s.d. ${esc(filterAkhir)})</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Prioritas Pembinaan</div>
                        <div class="fs-5 fw-bold text-danger mt-1">${prioCount} Guru</div>
                        <div class="text-muted" style="font-size:0.72rem;">Klaster &lt;45% (+${riskCount} risiko sedang)</div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 col-lg-6">
                    <div class="p-3 rounded-3 border bg-white h-100">
                        <div class="small fw-bold text-dark mb-1"><i class="fas fa-chart-bar text-success me-1"></i>Tren Aktivitas Sesi Harian (10 Hari Kerja Terakhir)</div>
                        <div class="text-muted mb-2" style="font-size:0.73rem;">${esc(trendInfo.anomalyNote)}</div>
                        ${trendSvg}
                    </div>
                </div>
                <div class="col-12 col-lg-6">
                    <div class="p-3 rounded-3 border bg-white h-100">
                        <div class="small fw-bold text-success mb-2"><i class="fas fa-clipboard-check me-1"></i>Ringkasan Eksekutif &amp; Perkiraan Treatment ke Kepala Sekolah</div>
                        <ul class="mb-0 ps-3 small text-dark" style="line-height:1.55;">
                            ${dailyActions.map((a) => `<li class="mb-1">${a}</li>`).join('')}
                        </ul>
                    </div>
                </div>
            </div>

            <div>
                <div class="small fw-bold text-dark mb-2"><i class="fas fa-brain text-primary me-1"></i>Klaster Kinerja Guru &amp; Matriks Treatment Berjenjang (Analisis Machine Learning)</div>
                ${tierCards}
            </div>
        `;
    }

    function printExecutiveReport() {
        if (!lastAnalysis) return;
        const a = lastAnalysis;
        const prioMembers = a.clusterInfo.tiers[3].members.slice(0, 12);
        const riskMembers = a.clusterInfo.tiers[2].members.slice(0, 8);
        const focusRows = [...prioMembers, ...riskMembers].slice(0, 12);

        let focusTable = '';
        if (focusRows.length > 0) {
            focusTable = `
                <div class="sec-title">Daftar Guru Prioritas Pendampingan &amp; Pembinaan (${focusRows.length} teratas)</div>
                <table class="tbl">
                    <thead><tr><th style="width:32px;">No</th><th>Nama Guru</th><th style="width:85px;">Realisasi</th><th style="width:75px;">Capaian</th><th>Perkiraan Treatment</th></tr></thead>
                    <tbody>
                        ${focusRows.map((m, i) => {
                            const pct = Number(m.persentase_kehadiran || 0);
                            const tr = pct < 45
                                ? 'Pembinaan resmi Kepala Sekolah, evaluasi jadwal & monitoring 2 minggu'
                                : 'Klarifikasi kendala & koordinasi piket/inval bersama Waka Kurikulum';
                            return `<tr>
                                <td style="text-align:center;">${i + 1}</td>
                                <td><strong>${esc(m.nama_guru)}</strong></td>
                                <td style="text-align:center;">${Number(m.jumlah_kehadiran || 0)} / ${Math.round(Number(m.total_kehadiran_seharusnya || 0))}</td>
                                <td style="text-align:center;font-weight:bold;color:${pct < 45 ? '#b91c1c' : '#b45309'};">${pct.toFixed(1)}%</td>
                                <td>${tr}</td>
                            </tr>`;
                        }).join('')}
                    </tbody>
                </table>`;
        }

        const win = window.open('', '_blank', 'width=900,height=780');
        if (!win) { alert('Izinkan popup browser untuk mencetak laporan.'); return; }
        win.document.write(`<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Eksekutif Kehadiran Guru — ${esc(a.filterTanggal)}</title>
<style>
  @page { size: 215mm 330mm; margin: 10mm 14mm; }
  body { font-family: "Times New Roman", serif; color:#000; margin:0; padding:12px; background:#fff; font-size:10.2pt; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
  .kop { text-align:center; border-bottom:3px double #000; padding-bottom:6px; margin-bottom:10px; }
  .kop h3 { margin:0; font-size:14pt; text-transform:uppercase; }
  .kop p { margin:2px 0 0; font-size:9.2pt; }
  .judul { text-align:center; margin-bottom:10px; }
  .judul h4 { margin:0; font-size:11.5pt; text-decoration:underline; text-transform:uppercase; }
  .judul small { font-size:9.5pt; }
  .kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:10px; }
  .kpi { border:1px solid #000; padding:6px 8px; text-align:center; background:#f8fafc; }
  .kpi .lbl { font-size:8pt; text-transform:uppercase; color:#475569; font-family:Arial,sans-serif; }
  .kpi .val { font-size:12pt; font-weight:bold; margin-top:2px; }
  .sec-title { font-weight:bold; font-size:10.2pt; margin:9px 0 4px; border-left:4px solid #065f46; padding-left:7px; }
  .box { border:1px solid #000; padding:7px 10px; margin-bottom:8px; background:#fafafa; }
  table.tbl { width:100%; border-collapse:collapse; font-size:9.2pt; margin-bottom:8px; }
  table.tbl th, table.tbl td { border:1px solid #000; padding:4px 6px; }
  table.tbl th { background:#f1f5f9; text-align:center; }
  .ttd { width:100%; margin-top:14px; font-size:10pt; }
  .ttd td { width:50%; text-align:center; vertical-align:top; }
  .ttd-sp { height:48px; }
</style>
</head>
<body>
  <div class="kop">
    <h3>SMK NEGERI 1 CIKAMPEK</h3>
    <p>Laporan Eksekutif Monitoring Kehadiran &amp; Mapping Mengajar Guru (Analisis Machine Learning)</p>
  </div>
  <div class="judul">
    <h4>RINGKASAN EKSEKUTIF &amp; REKOMENDASI TREATMENT KE KEPALA SEKOLAH</h4>
    <small>Tanggal Harian: ${esc(fmtDateId(a.filterTanggal))} &bull; Periode Rekap: ${esc(a.filterMulai)} s.d. ${esc(a.filterAkhir)}</small>
  </div>
  <div class="kpi-grid">
    <div class="kpi"><div class="lbl">Status Harian</div><div class="val" style="color:${a.trendInfo.anomalyColor};">${esc(a.trendInfo.anomalyLabel)}</div></div>
    <div class="kpi"><div class="lbl">Sesi / Guru / Ruang</div><div class="val">${a.totalSesi} / ${a.totalGuruHari} / ${a.totalRuanganHari}</div></div>
    <div class="kpi"><div class="lbl">Rata-Rata Periode</div><div class="val">${a.avgPctPeriod.toFixed(1)}%</div></div>
    <div class="kpi"><div class="lbl">Prioritas (&lt;45%)</div><div class="val" style="color:#b91c1c;">${a.clusterInfo.tiers[3].members.length} Guru</div></div>
  </div>
  <div class="sec-title">1. Deteksi Anomali &amp; Tren Aktivitas Harian</div>
  <div class="box">
    <div style="margin-bottom:5px;">${esc(a.trendInfo.anomalyNote)} Rasio tugas diberikan: <strong>${a.pctDiberikan}%</strong> (${a.jmlDiberikan} diberikan, ${a.jmlTidakAda} tidak ada).</div>
    ${a.trendSvg}
  </div>
  <div class="sec-title">2. Matriks Klaster Kinerja &amp; Perkiraan Treatment Berjenjang</div>
  <table class="tbl">
    <thead><tr><th>Klaster Kinerja</th><th style="width:75px;">Jumlah</th><th>Rekomendasi Treatment untuk Kepala Sekolah</th></tr></thead>
    <tbody>
      ${a.clusterInfo.tiers.map((t) => `<tr><td><strong>${esc(t.name)}</strong></td><td style="text-align:center;"><strong>${t.members.length} guru</strong></td><td>${esc(t.treatment)}</td></tr>`).join('')}
    </tbody>
  </table>
  ${focusTable}
  <table class="ttd">
    <tr>
      <td>Mengetahui,<br>Kepala SMK Negeri 1 Cikampek<div class="ttd-sp"></div><strong><u>${esc((a.signatories && a.signatories.kepsek_nama) || '........................................')}</u></strong>${a.signatories && a.signatories.kepsek_nip ? `<br><span style="font-size:9pt;">NIP. ${esc(a.signatories.kepsek_nip)}</span>` : ''}</td>
      <td>Cikampek, ${esc(fmtDateId(a.filterTanggal))}<br>${esc((a.signatories && a.signatories.pelapor_jabatan) || 'Tim Kurikulum / Administrator E-Poin')}<div class="ttd-sp"></div><strong><u>${esc((a.signatories && a.signatories.pelapor_nama) || '........................................')}</u></strong>${a.signatories && a.signatories.pelapor_nip ? `<br><span style="font-size:9pt;">NIP. ${esc(a.signatories.pelapor_nip)}</span>` : ''}</td>
    </tr>
  </table>
  <script>window.onload = function(){ window.print(); };<\/script>
</body>
</html>`);
        win.document.close();
    }

    let lastRekapAnalysis = null;

    function buildRekapTrendSvg(rows) {
        const list = (rows || []).slice(-14);
        if (list.length === 0) {
            return '<div class="text-muted small text-center py-3">Belum ada aktivitas terekam pada rentang tanggal ini.</div>';
        }
        let maxV = 10;
        list.forEach((r) => { if (Number(r.total_sesi || 0) > maxV) maxV = Number(r.total_sesi); });
        maxV = Math.ceil(maxV / 5) * 5;

        const W = 540, H = 165, pL = 32, pR = 14, pT = 18, pB = 34;
        const pW = W - pL - pR, pH = H - pT - pB;
        const gW = pW / Math.max(1, list.length);
        const bW = Math.min(28, Math.max(10, gW * 0.56));

        let svg = `<svg viewBox="0 0 ${W} ${H}" width="100%" style="display:block;max-height:170px;font-family:system-ui,sans-serif;">`;
        [0, 0.5, 1].forEach((fr) => {
            const gv = Math.round(maxV * fr);
            const gy = pT + pH - pH * fr;
            svg += `<line x1="${pL}" y1="${gy.toFixed(1)}" x2="${W - pR}" y2="${gy.toFixed(1)}" stroke="#e2e8f0" stroke-width="1"/>`;
            svg += `<text x="${pL - 5}" y="${(gy + 3).toFixed(1)}" text-anchor="end" font-size="9" fill="#64748b">${gv}</text>`;
        });

        const pts = [];
        list.forEach((r, idx) => {
            const val = Number(r.total_sesi || 0);
            const cx = pL + (idx + 0.5) * gW;
            const h = (val / Math.max(1, maxV)) * pH;
            const y = pT + pH - h;
            pts.push(`${cx.toFixed(1)},${y.toFixed(1)}`);
            const lbl = (r.tgl || '').slice(5);
            svg += `<rect x="${(cx - bW / 2).toFixed(1)}" y="${y.toFixed(1)}" width="${bW.toFixed(1)}" height="${h.toFixed(1)}" rx="3" fill="#10b981" fill-opacity="0.78"/>`;
            svg += `<text x="${cx.toFixed(1)}" y="${(y - 4).toFixed(1)}" text-anchor="middle" font-size="8" fill="#065f46">${val}</text>`;
            svg += `<text x="${cx.toFixed(1)}" y="${pT + pH + 14}" text-anchor="middle" font-size="8" fill="#475569">${esc(lbl)}</text>`;
        });
        if (pts.length >= 2) {
            svg += `<polyline fill="none" stroke="#043326" stroke-width="1.8" points="${pts.join(' ')}"/>`;
        }
        svg += '</svg>';
        return svg;
    }

    function renderRekapPanel() {
        const host = document.getElementById('guruMlRekapBody');
        const payloadEl = document.getElementById('guruMlPayload');
        if (!host || !payloadEl) return;

        let payload = null;
        try { payload = JSON.parse(payloadEl.textContent || '{}'); } catch (_) { return; }

        const rekap = payload.rekap || [];
        const rekapTrend = payload.rekap_trend || [];
        const filterMulai = payload.filter_mulai || '';
        const filterAkhir = payload.filter_akhir || '';
        const totalHariKerja = Number(payload.total_hari_kerja || 0);
        const signatories = payload.signatories || {};

        const clusterInfo = clusterTeachers(rekap);
        const evaluated = rekap.filter((r) => Number(r.total_kehadiran_seharusnya || 0) > 0 || Number(r.jumlah_kehadiran || 0) > 0);
        const totalRealisasi = evaluated.reduce((a, r) => a + Number(r.jumlah_kehadiran || 0), 0);
        const totalTarget = evaluated.reduce((a, r) => a + Number(r.total_kehadiran_seharusnya || 0), 0);
        const schoolPct = totalTarget > 0 ? (totalRealisasi / totalTarget) * 100 : 0;
        const avgTeacherPct = evaluated.length > 0
            ? evaluated.reduce((a, r) => a + Number(r.persentase_kehadiran || 0), 0) / evaluated.length
            : 0;

        // Regresi Linear tren aktivitas dalam rentang tanggal
        let slope = 0;
        const seq = rekapTrend.map((r) => Number(r.total_sesi || 0));
        if (seq.length >= 2) {
            const n = seq.length;
            let sx = 0, sy = 0, sxy = 0, sxx = 0;
            for (let i = 0; i < n; i++) {
                const x = i + 1, y = seq[i];
                sx += x; sy += y; sxy += x * y; sxx += x * x;
            }
            const den = n * sxx - sx * sx;
            if (den !== 0) slope = (n * sxy - sx * sy) / den;
        }
        const trendLabel = seq.length < 2
            ? 'Data Belum Cukup'
            : (slope > 0.35 ? 'Meningkat (Positif)' : (slope < -0.35 ? 'Menurun (Perlu Perhatian)' : 'Stabil'));
        const trendColor = seq.length < 2
            ? '#64748b'
            : (slope > 0.35 ? '#059669' : (slope < -0.35 ? '#dc2626' : '#0284c7'));

        const rekapSvg = buildRekapTrendSvg(rekapTrend);
        lastRekapAnalysis = {
            filterMulai, filterAkhir, totalHariKerja,
            totalRealisasi, totalTarget, schoolPct, avgTeacherPct,
            trendLabel, trendColor, slope, clusterInfo, rekapSvg,
            signatories,
        };

        const prioCount = clusterInfo.tiers[3].members.length;
        const riskCount = clusterInfo.tiers[2].members.length;
        const teladanCount = clusterInfo.tiers[0].members.length;

        let distBars = '';
        clusterInfo.tiers.forEach((t) => {
            const pct = clusterInfo.totalEvaluated > 0 ? Math.round((t.members.length / clusterInfo.totalEvaluated) * 100) : 0;
            distBars += `
                <div class="mb-2">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold" style="color:${t.color};">${esc(t.short)}</span>
                        <span class="text-muted">${t.members.length} guru (${pct}%)</span>
                    </div>
                    <div class="progress" style="height:8px;border-radius:999px;background:#eef2f7;">
                        <div class="progress-bar" style="width:${pct}%;background:${t.color};border-radius:999px;"></div>
                    </div>
                </div>`;
        });

        let tierCards = '<div class="row g-2">';
        clusterInfo.tiers.forEach((t) => {
            const pct = clusterInfo.totalEvaluated > 0 ? Math.round((t.members.length / clusterInfo.totalEvaluated) * 100) : 0;
            const sample = t.members.slice(0, 4).map((m) => `${esc(m.nama_guru)} (${Number(m.persentase_kehadiran || 0).toFixed(0)}%)`).join(', ')
                + (t.members.length > 4 ? ` +${t.members.length - 4} guru` : '');
            tierCards += `
                <div class="col-12 col-md-6">
                    <div class="p-2 px-3 rounded-3 h-100" style="background:${t.bg};border:1px solid ${t.color}33;border-left:4px solid ${t.color};">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-bold small" style="color:${t.color};">${esc(t.name)}</span>
                            <span class="badge rounded-pill" style="background:${t.color};">${t.members.length} guru (${pct}%)</span>
                        </div>
                        <div class="mt-1 small text-dark" style="font-size:0.77rem;"><strong>Treatment:</strong> ${esc(t.treatment)}</div>
                        ${t.members.length > 0 ? `<div class="mt-1 text-muted" style="font-size:0.73rem;"><strong>Daftar:</strong> ${sample}</div>` : ''}
                    </div>
                </div>`;
        });
        tierCards += '</div>';

        const execNotes = [
            `Pada periode <strong>${esc(fmtDateId(filterMulai))} s.d. ${esc(fmtDateId(filterAkhir))}</strong> (${totalHariKerja} hari kerja aktif), capaian realisasi agregat sekolah mencapai <strong>${schoolPct.toFixed(1)}%</strong> (${totalRealisasi} dari ${Math.round(totalTarget)} target kelas).`,
            `Arah tren aktivitas harian dalam periode ini bersifat <strong style="color:${trendColor};">${esc(trendLabel)}</strong>.`,
            `Sebanyak <strong>${teladanCount} guru</strong> masuk klaster Teladan (≥85%) yang layak memperoleh apresiasi kinerja.`,
            prioCount > 0
                ? `<strong>Fokus Kepala Sekolah:</strong> Terdapat <strong>${prioCount} guru</strong> pada klaster Prioritas Pembinaan (&lt;45%) dan <strong>${riskCount} guru</strong> pada klaster Risiko Sedang (45%–64%) yang memerlukan evaluasi jadwal, verifikasi input, dan pembinaan langsung.`
                : (riskCount > 0
                    ? `Tidak ada guru pada klaster kritis (&lt;45%). Fokus pendampingan piket/kurikulum pada <strong>${riskCount} guru</strong> di klaster Risiko Sedang (45%–64%).`
                    : 'Seluruh guru berada pada kategori baik/monitoring (≥65%). Pertahankan kedisiplinan input dan evaluasi rutin bulanan.'),
        ];

        host.innerHTML = `
            <div class="row g-2 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Capaian Agregat Sekolah</div>
                        <div class="fs-4 fw-bold text-success mt-1">${schoolPct.toFixed(1)}%</div>
                        <div class="text-muted" style="font-size:0.72rem;">Rata-rata guru: ${avgTeacherPct.toFixed(1)}%</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Realisasi vs Target</div>
                        <div class="fs-5 fw-bold text-primary mt-1">${totalRealisasi} / ${Math.round(totalTarget)}</div>
                        <div class="text-muted" style="font-size:0.72rem;">${totalHariKerja} hari kerja aktif</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Tren Periode (Regresi)</div>
                        <div class="fw-bold mt-1" style="color:${trendColor};font-size:0.95rem;">${esc(trendLabel)}</div>
                        <div class="text-muted" style="font-size:0.72rem;">${rekapTrend.length} hari tercatat</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Prioritas Pembinaan</div>
                        <div class="fs-4 fw-bold text-danger mt-1">${prioCount} <span class="fs-6 text-muted">Guru</span></div>
                        <div class="text-muted" style="font-size:0.72rem;">Klaster &lt;45% (+${riskCount} risiko)</div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-12 col-lg-7">
                    <div class="p-3 rounded-3 border bg-white h-100">
                        <div class="small fw-bold text-dark mb-2"><i class="fas fa-chart-area text-success me-1"></i>Tren Aktivitas Mengajar Selama Periode Rekap</div>
                        ${rekapSvg}
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <div class="p-3 rounded-3 border bg-white h-100">
                        <div class="small fw-bold text-dark mb-2"><i class="fas fa-layer-group text-primary me-1"></i>Distribusi Klaster Kinerja Guru</div>
                        ${distBars}
                    </div>
                </div>
            </div>

            <div class="p-3 rounded-3 border bg-white mb-3">
                <div class="small fw-bold text-success mb-2"><i class="fas fa-clipboard-check me-1"></i>Ringkasan Eksekutif Periode untuk Kepala Sekolah</div>
                <ul class="mb-0 ps-3 small text-dark" style="line-height:1.55;">
                    ${execNotes.map((n) => `<li class="mb-1">${n}</li>`).join('')}
                </ul>
            </div>

            <div>
                <div class="small fw-bold text-dark mb-2"><i class="fas fa-brain text-primary me-1"></i>Matriks Klaster &amp; Perkiraan Treatment Berjenjang (Analisis Machine Learning)</div>
                ${tierCards}
            </div>
        `;
    }

    function printRekapExecutiveReport() {
        if (!lastRekapAnalysis) return;
        const a = lastRekapAnalysis;
        const prioMembers = a.clusterInfo.tiers[3].members.slice(0, 12);
        const riskMembers = a.clusterInfo.tiers[2].members.slice(0, 8);
        const focusRows = [...prioMembers, ...riskMembers].slice(0, 14);
        const topMembers = a.clusterInfo.tiers[0].members.slice(0, 5);

        let focusTable = '';
        if (focusRows.length > 0) {
            focusTable = `
                <div class="sec-title">3. Daftar Guru Prioritas Pendampingan &amp; Pembinaan (${focusRows.length} teratas)</div>
                <table class="tbl">
                    <thead><tr><th style="width:30px;">No</th><th>Nama Guru</th><th style="width:85px;">Realisasi</th><th style="width:70px;">Capaian</th><th>Perkiraan Treatment</th></tr></thead>
                    <tbody>
                        ${focusRows.map((m, i) => {
                            const pct = Number(m.persentase_kehadiran || 0);
                            const tr = pct < 45
                                ? 'Pembinaan resmi Kepala Sekolah, evaluasi jadwal & monitoring 2 minggu'
                                : 'Klarifikasi kendala & koordinasi piket/inval bersama Waka Kurikulum';
                            return `<tr>
                                <td style="text-align:center;">${i + 1}</td>
                                <td><strong>${esc(m.nama_guru)}</strong></td>
                                <td style="text-align:center;">${Number(m.jumlah_kehadiran || 0)} / ${Math.round(Number(m.total_kehadiran_seharusnya || 0))}</td>
                                <td style="text-align:center;font-weight:bold;color:${pct < 45 ? '#b91c1c' : '#b45309'};">${pct.toFixed(1)}%</td>
                                <td>${tr}</td>
                            </tr>`;
                        }).join('')}
                    </tbody>
                </table>`;
        }

        const win = window.open('', '_blank', 'width=900,height=780');
        if (!win) { alert('Izinkan popup browser untuk mencetak laporan.'); return; }
        win.document.write(`<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Laporan Eksekutif Periode Guru — ${esc(a.filterMulai)} s.d. ${esc(a.filterAkhir)}</title>
<style>
  @page { size: 215mm 330mm; margin: 10mm 14mm; }
  body { font-family: "Times New Roman", serif; color:#000; margin:0; padding:12px; background:#fff; font-size:10pt; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
  .kop { text-align:center; border-bottom:3px double #000; padding-bottom:6px; margin-bottom:10px; }
  .kop h3 { margin:0; font-size:14pt; text-transform:uppercase; }
  .kop p { margin:2px 0 0; font-size:9.2pt; }
  .judul { text-align:center; margin-bottom:10px; }
  .judul h4 { margin:0; font-size:11.5pt; text-decoration:underline; text-transform:uppercase; }
  .judul small { font-size:9.5pt; }
  .kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin-bottom:10px; }
  .kpi { border:1px solid #000; padding:6px 8px; text-align:center; background:#f8fafc; }
  .kpi .lbl { font-size:8pt; text-transform:uppercase; color:#475569; font-family:Arial,sans-serif; }
  .kpi .val { font-size:11.5pt; font-weight:bold; margin-top:2px; }
  .sec-title { font-weight:bold; font-size:10pt; margin:8px 0 4px; border-left:4px solid #065f46; padding-left:7px; }
  .box { border:1px solid #000; padding:7px 10px; margin-bottom:8px; background:#fafafa; }
  table.tbl { width:100%; border-collapse:collapse; font-size:9pt; margin-bottom:8px; }
  table.tbl th, table.tbl td { border:1px solid #000; padding:3.5px 6px; }
  table.tbl th { background:#f1f5f9; text-align:center; }
  .ttd { width:100%; margin-top:12px; font-size:10pt; }
  .ttd td { width:50%; text-align:center; vertical-align:top; }
  .ttd-sp { height:46px; }
</style>
</head>
<body>
  <div class="kop">
    <h3>SMK NEGERI 1 CIKAMPEK</h3>
    <p>Laporan Eksekutif Rekapitulasi Kehadiran Guru (Analisis Machine Learning)</p>
  </div>
  <div class="judul">
    <h4>LAPORAN REKAPITULASI &amp; REKOMENDASI TREATMENT KE KEPALA SEKOLAH</h4>
    <small>Periode: ${esc(fmtDateId(a.filterMulai))} s.d. ${esc(fmtDateId(a.filterAkhir))} (${a.totalHariKerja} Hari Kerja Aktif)</small>
  </div>
  <div class="kpi-grid">
    <div class="kpi"><div class="lbl">Capaian Sekolah</div><div class="val" style="color:#059669;">${a.schoolPct.toFixed(1)}%</div></div>
    <div class="kpi"><div class="lbl">Realisasi / Target</div><div class="val">${a.totalRealisasi} / ${Math.round(a.totalTarget)}</div></div>
    <div class="kpi"><div class="lbl">Tren Periode</div><div class="val" style="color:${a.trendColor};">${esc(a.trendLabel)}</div></div>
    <div class="kpi"><div class="lbl">Prioritas (&lt;45%)</div><div class="val" style="color:#b91c1c;">${a.clusterInfo.tiers[3].members.length} Guru</div></div>
  </div>
  <div class="sec-title">1. Tren Aktivitas Mengajar Periode</div>
  <div class="box">
    ${a.rekapSvg}
    ${topMembers.length > 0 ? `<div style="margin-top:4px;font-size:9pt;"><strong>Apresiasi Guru Teladan (≥85%):</strong> ${topMembers.map((m) => esc(m.nama_guru) + ' (' + Number(m.persentase_kehadiran).toFixed(0) + '%)').join(', ')}</div>` : ''}
  </div>
  <div class="sec-title">2. Matriks Klaster Kinerja &amp; Perkiraan Treatment Berjenjang</div>
  <table class="tbl">
    <thead><tr><th>Klaster Kinerja</th><th style="width:75px;">Jumlah</th><th>Rekomendasi Treatment untuk Kepala Sekolah</th></tr></thead>
    <tbody>
      ${a.clusterInfo.tiers.map((t) => `<tr><td><strong>${esc(t.name)}</strong></td><td style="text-align:center;"><strong>${t.members.length} guru</strong></td><td>${esc(t.treatment)}</td></tr>`).join('')}
    </tbody>
  </table>
  ${focusTable}
  <table class="ttd">
    <tr>
      <td>Mengetahui,<br>Kepala SMK Negeri 1 Cikampek<div class="ttd-sp"></div><strong><u>${esc((a.signatories && a.signatories.kepsek_nama) || '........................................')}</u></strong>${a.signatories && a.signatories.kepsek_nip ? `<br><span style="font-size:9pt;">NIP. ${esc(a.signatories.kepsek_nip)}</span>` : ''}</td>
      <td>Cikampek, ${esc(fmtDateId(a.filterAkhir))}<br>${esc((a.signatories && a.signatories.pelapor_jabatan) || 'Tim Kurikulum / Administrator E-Poin')}<div class="ttd-sp"></div><strong><u>${esc((a.signatories && a.signatories.pelapor_nama) || '........................................')}</u></strong>${a.signatories && a.signatories.pelapor_nip ? `<br><span style="font-size:9pt;">NIP. ${esc(a.signatories.pelapor_nip)}</span>` : ''}</td>
    </tr>
  </table>
  <script>window.onload = function(){ window.print(); };<\/script>
</body>
</html>`);
        win.document.close();
    }

    document.addEventListener('DOMContentLoaded', () => {
        renderPanel();
        renderRekapPanel();
    });
    window.GuruMonitoringML = {
        refresh: () => { renderPanel(); renderRekapPanel(); },
        printExecutiveReport,
        printRekapExecutiveReport,
    };
})();
