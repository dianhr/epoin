/**
 * Analisis Machine Learning & Standar Kebugaran Nasional (TKJI Usia 16-19 Tahun)
 * - K-Means Clustering profil kebugaran siswa
 * - Deteksi anomali / Z-Score & kelemahan dominan kelas
 * - Pemetaan Standar Nasional TKJI (Kemenpora / Kemendikbudristek) + Korelasi IMT Kemenkes
 * - Regresi Linear sederhana untuk prediksi tren semester berikutnya per siswa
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

    // Normalisasi skor ke indeks kebugaran 0..100 (mendukung skala 0-20 per item maupun 0-100)
    function detectMaxScale(allScores) {
        let maxV = 0;
        allScores.forEach((v) => {
            if (v !== null && !isNaN(v) && v > maxV) maxV = v;
        });
        return maxV > 20 ? 100 : 20;
    }

    function toIndex100(val, maxScale) {
        if (val === null || isNaN(val)) return 0;
        const pct = (val / (maxScale || 20)) * 100;
        return Math.max(0, Math.min(100, pct));
    }

    // Klasifikasi Resmi TKJI (Tes Kebugaran Jasmani Indonesia — Kemenpora / Kemendikbudristek)
    function classifyTKJI(index100) {
        if (index100 >= 88) return { code: 'BS', label: 'Baik Sekali', color: '#059669', badge: 'bg-success', clusterHint: 'Optimal / Potensi Atlet (O2SN)' };
        if (index100 >= 72) return { code: 'B',  label: 'Baik',        color: '#0284c7', badge: 'bg-primary', clusterHint: 'Bugar Seimbang' };
        if (index100 >= 56) return { code: 'S',  label: 'Sedang',      color: '#d97706', badge: 'bg-warning text-dark', clusterHint: 'Perlu Penguatan Spesifik' };
        if (index100 >= 40) return { code: 'K',  label: 'Kurang',      color: '#ea580c', badge: 'bg-danger',  clusterHint: 'Prioritas Pembinaan' };
        return                     { code: 'KS', label: 'Kurang Sekali', color: '#991b1b', badge: 'bg-dark',  clusterHint: 'Pembinaan Intensif' };
    }

    // K-Means Clustering (multi-dimensi, deterministik berbasis kuantil indeks)
    function runKMeans(students, k) {
        if (students.length === 0) return [];
        const nClusters = Math.min(k, students.length);
        const sorted = [...students].sort((a, b) => b.index100 - a.index100);
        const dims = students[0].vec.length;

        // Inisialisasi centroid secara merata dari kuantil skor (stabil & deterministik)
        let centroids = [];
        for (let c = 0; c < nClusters; c++) {
            const idx = Math.min(sorted.length - 1, Math.floor((c * (sorted.length - 1)) / Math.max(1, nClusters - 1)));
            centroids.push([...sorted[idx].vec]);
        }

        let assignments = new Array(students.length).fill(0);
        for (let iter = 0; iter < 15; iter++) {
            let changed = false;
            for (let i = 0; i < students.length; i++) {
                let bestC = 0;
                let bestDist = Infinity;
                for (let c = 0; c < nClusters; c++) {
                    let dist = 0;
                    for (let d = 0; d < dims; d++) {
                        const diff = students[i].vec[d] - centroids[c][d];
                        dist += diff * diff;
                    }
                    if (dist < bestDist) {
                        bestDist = dist;
                        bestC = c;
                    }
                }
                if (assignments[i] !== bestC) {
                    assignments[i] = bestC;
                    changed = true;
                }
            }
            if (!changed) break;

            // Hitung ulang centroid
            const sums = Array.from({ length: nClusters }, () => new Array(dims).fill(0));
            const counts = new Array(nClusters).fill(0);
            for (let i = 0; i < students.length; i++) {
                const c = assignments[i];
                counts[c]++;
                for (let d = 0; d < dims; d++) sums[c][d] += students[i].vec[d];
            }
            for (let c = 0; c < nClusters; c++) {
                if (counts[c] > 0) {
                    for (let d = 0; d < dims; d++) centroids[c][d] = sums[c][d] / counts[c];
                }
            }
        }

        // Urutkan klaster dari rata-rata tertinggi ke terendah agar label konsisten
        const clusterStats = Array.from({ length: nClusters }, (_, c) => ({ c, members: [], avgIdx: 0 }));
        students.forEach((s, i) => clusterStats[assignments[i]].members.push(s));
        clusterStats.forEach((cl) => {
            cl.avgIdx = cl.members.length > 0
                ? cl.members.reduce((acc, m) => acc + m.index100, 0) / cl.members.length
                : 0;
        });
        clusterStats.sort((a, b) => b.avgIdx - a.avgIdx);

        const clusterMeta = [
            { name: 'Klaster Optimal / Potensi Atlet', color: '#059669', bg: '#ecfdf5', desc: 'Performa sangat baik di hampir seluruh aspek TKJI, layak dibina untuk prestasi/O2SN.' },
            { name: 'Klaster Bugar Seimbang',          color: '#0284c7', bg: '#f0f9ff', desc: 'Kebugaran di atas standar rata-rata; pertahankan latihan rutin terstruktur.' },
            { name: 'Klaster Perlu Penguatan Spesifik', color: '#d97706', bg: '#fffbeb', desc: 'Ada 1–2 komponen kebugaran yang tertinggal dibanding standar nasional.' },
            { name: 'Klaster Prioritas Pembinaan',     color: '#dc2626', bg: '#fef2f2', desc: 'Memerlukan program latihan dasar bertahap & pemantauan kesehatan/IMT.' },
        ];

        return clusterStats.filter((cl) => cl.members.length > 0).map((cl, rank) => {
            const meta = clusterMeta[Math.min(rank, clusterMeta.length - 1)];
            return {
                name: meta.name,
                color: meta.color,
                bg: meta.bg,
                desc: meta.desc,
                avgIdx: cl.avgIdx,
                members: cl.members,
            };
        });
    }

    // Rekomendasi latihan spesifik berdasarkan nama aspek PJOK/TKJI & status IMT
    function getTrainingAdvice(weakItemName, imtKat) {
        const w = String(weakItemName || '').toLowerCase();
        let advice = '';
        if (w.includes('vertical') || w.includes('loncat')) {
            advice = 'Fokus latihan daya ledak tungkai (pliometrik: squat jump, box jump, skipping 3×/minggu).';
        } else if (w.includes('sit') || w.includes('perut')) {
            advice = 'Fokus penguatan otot inti/core (plank 3×45 dtk, crunch progresif, leg raise 3×/minggu).';
        } else if (w.includes('pull') || w.includes('gantung') || w.includes('siku')) {
            advice = 'Fokus kekuatan otot lengan & bahu (push-up bertahap, inverted row, latihan gantung aktif 3×/minggu).';
        } else if (w.includes('sprint') || w.includes('cepat') || w.includes('60')) {
            advice = 'Fokus kecepatan & akselerasi (drill lari 30–60 m, high knees, reaksi start 2–3×/minggu).';
        } else if (w.includes('lari') || w.includes('daya tahan') || w.includes('1200') || w.includes('1000')) {
            advice = 'Fokus daya tahan kardiorespirasi (jogging zona aerobik 20–30 menit & interval ringan 3×/minggu).';
        } else {
            advice = 'Tingkatkan latihan rutin bertahap pada aspek "' + weakItemName + '" minimal 3× per minggu.';
        }

        const imtLower = String(imtKat || '').toLowerCase();
        if (imtLower.includes('obesitas') || imtLower.includes('berlebih')) {
            advice += ' Kombinasikan dengan latihan kardio low-impact & pengaturan pola makan (IMT ' + imtKat + ').';
        } else if (imtLower.includes('kurang')) {
            advice += ' Dukung dengan asupan gizi seimbang tinggi protein & latihan beban tubuh (IMT ' + imtKat + ').';
        }
        return advice;
    }

    // Regresi Linear sederhana (y = a + b*x) untuk prediksi nilai semester berikutnya
    function predictNextSemester(avgList) {
        const n = avgList.length;
        if (n < 2) return null;
        let sumX = 0, sumY = 0, sumXY = 0, sumXX = 0;
        for (let i = 0; i < n; i++) {
            const x = i + 1;
            const y = Number(avgList[i] || 0);
            sumX += x;
            sumY += y;
            sumXY += x * y;
            sumXX += x * x;
        }
        const denom = (n * sumXX) - (sumX * sumX);
        if (denom === 0) return avgList[n - 1];
        const slope = ((n * sumXY) - (sumX * sumY)) / denom;
        const intercept = (sumY - slope * sumX) / n;
        const nextVal = intercept + slope * (n + 1);
        return {
            predicted: Math.max(0, nextVal),
            slope,
        };
    }

    // Baca data live dari DOM tabel + JSON metadata (sehingga ikut update saat guru mengetik!)
    function collectClassData() {
        const metaEl = document.getElementById('pjokMlData');
        if (!metaEl) return null;
        let meta = null;
        try { meta = JSON.parse(metaEl.textContent || '{}'); } catch (_) { return null; }
        const items = Array.isArray(meta.items) ? meta.items : [];
        const baseStudents = Array.isArray(meta.students) ? meta.students : [];
        if (items.length === 0 || baseStudents.length === 0) return null;

        const allFlatScores = [];
        const parsed = baseStudents.map((st) => {
            const scores = items.map((_, idx) => {
                const inp = document.querySelector(`input[name="nilai_${idx + 1}_${st.id_siswa}"]`);
                if (inp) {
                    const raw = inp.value.trim();
                    if (raw !== '' && !isNaN(parseFloat(raw))) {
                        const v = parseFloat(raw);
                        allFlatScores.push(v);
                        return v;
                    }
                    return null;
                }
                const fallback = (st.scores && st.scores[idx] !== null && st.scores[idx] !== undefined) ? parseFloat(st.scores[idx]) : null;
                if (fallback !== null && !isNaN(fallback)) allFlatScores.push(fallback);
                return (fallback !== null && !isNaN(fallback)) ? fallback : null;
            });
            return { ...st, scores };
        });

        const maxScale = detectMaxScale(allFlatScores);
        const evaluated = [];
        parsed.forEach((st) => {
            const validScores = st.scores.filter((v) => v !== null);
            if (validScores.length === 0) return;
            const avgRaw = validScores.reduce((a, b) => a + b, 0) / validScores.length;
            const index100 = toIndex100(avgRaw, maxScale);
            const vec = st.scores.map((v) => toIndex100(v !== null ? v : avgRaw, maxScale));
            const tkji = classifyTKJI(index100);
            evaluated.push({ ...st, avgRaw, index100, vec, tkji });
        });

        return { items, totalStudents: baseStudents.length, evaluated, maxScale };
    }

    function renderClassPanel() {
        const host = document.getElementById('pjokMlPanelBody');
        if (!host) return;
        const data = collectClassData();
        if (!data) return;

        const { items, totalStudents, evaluated, maxScale } = data;
        if (evaluated.length === 0) {
            host.innerHTML =
                '<div class="alert alert-light border rounded-3 mb-0 small text-muted">' +
                    '<i class="fas fa-info-circle text-success me-2"></i>' +
                    'Belum ada nilai ujian praktek yang terisi pada kelas ini. Isi atau import nilai siswa untuk melihat hasil <strong>Analisis Machine Learning</strong> dan pemetaan <strong>Standar Kebugaran Nasional (TKJI)</strong> secara otomatis.' +
                '</div>';
            return;
        }

        // 1. Rata-rata kelas & Distribusi TKJI
        const classAvgIdx = evaluated.reduce((a, s) => a + s.index100, 0) / evaluated.length;
        const classTkji = classifyTKJI(classAvgIdx);
        const dist = { BS: 0, B: 0, S: 0, K: 0, KS: 0 };
        evaluated.forEach((s) => { dist[s.tkji.code]++; });

        // 2. Rata-rata per aspek & cari terlemah / terkuat
        const itemStats = items.map((lbl, idx) => {
            const vals = evaluated.map((s) => s.scores[idx]).filter((v) => v !== null);
            const meanRaw = vals.length > 0 ? vals.reduce((a, b) => a + b, 0) / vals.length : 0;
            const meanIdx = toIndex100(meanRaw, maxScale);
            return { label: lbl, meanRaw, meanIdx, count: vals.length };
        });
        const sortedItems = [...itemStats].sort((a, b) => a.meanIdx - b.meanIdx);
        const weakest = sortedItems[0];
        const strongest = sortedItems[sortedItems.length - 1];

        // 3. Z-Score & Deteksi Siswa Prioritas (Outlier bawah / Risiko IMT)
        const variance = evaluated.reduce((acc, s) => acc + Math.pow(s.index100 - classAvgIdx, 2), 0) / evaluated.length;
        const stdDev = Math.sqrt(variance);
        const priorityList = evaluated
            .map((s) => {
                const z = stdDev > 0.5 ? (s.index100 - classAvgIdx) / stdDev : 0;
                const imtRisk = /obesitas|berlebih|kurang/i.test(String(s.kategori_imt || ''));
                return { ...s, z, imtRisk };
            })
            .filter((s) => s.index100 < 56 || s.z < -1.15 || (s.imtRisk && s.index100 < 72))
            .sort((a, b) => a.index100 - b.index100)
            .slice(0, 6);

        // 4. K-Means Clustering (3-4 klaster)
        const clusters = runKMeans(evaluated, evaluated.length >= 6 ? 4 : Math.min(3, evaluated.length));

        // 5. Korelasi IMT vs Indeks Kebugaran
        const imtGroups = {};
        evaluated.forEach((s) => {
            const key = s.kategori_imt ? s.kategori_imt : 'Belum Diisi';
            if (!imtGroups[key]) imtGroups[key] = { sum: 0, cnt: 0 };
            imtGroups[key].sum += s.index100;
            imtGroups[key].cnt++;
        });

        // SVG Profil Kelas Per Aspek vs Target Standar TKJI "Baik" (72%)
        const svgW = 540, svgH = 185, pL = 34, pR = 14, pT = 18, pB = 40;
        const pW = svgW - pL - pR, pH = svgH - pT - pB;
        const gW = pW / Math.max(1, itemStats.length);
        const bW = Math.min(42, Math.max(18, gW * 0.48));
        const targetY = pT + pH - (0.72 * pH);

        let svgBars = `<svg viewBox="0 0 ${svgW} ${svgH}" width="100%" style="display:block;max-height:190px;font-family:system-ui,sans-serif;">`;
        [0, 25, 50, 75, 100].forEach((gv) => {
            const gy = pT + pH - (gv / 100) * pH;
            svgBars += `<line x1="${pL}" y1="${gy.toFixed(1)}" x2="${svgW - pR}" y2="${gy.toFixed(1)}" stroke="#e2e8f0" stroke-width="1"/>`;
            svgBars += `<text x="${pL - 5}" y="${(gy + 3).toFixed(1)}" text-anchor="end" font-size="9" fill="#64748b">${gv}</text>`;
        });
        // Garis target TKJI Baik (72)
        svgBars += `<line x1="${pL}" y1="${targetY.toFixed(1)}" x2="${svgW - pR}" y2="${targetY.toFixed(1)}" stroke="#0284c7" stroke-width="1.4" stroke-dasharray="5,4"/>`;
        svgBars += `<text x="${svgW - pR - 2}" y="${(targetY - 4).toFixed(1)}" text-anchor="end" font-size="8.5" font-weight="bold" fill="#0284c7">Target TKJI Baik (72)</text>`;

        itemStats.forEach((st, idx) => {
            const cx = pL + (idx + 0.5) * gW;
            const h = (st.meanIdx / 100) * pH;
            const y = pT + pH - h;
            const col = st.meanIdx >= 72 ? '#059669' : (st.meanIdx >= 56 ? '#d97706' : '#dc2626');
            const shortLbl = st.label.length > 15 ? st.label.slice(0, 14) + '…' : st.label;
            svgBars += `<rect x="${(cx - bW / 2).toFixed(1)}" y="${y.toFixed(1)}" width="${bW.toFixed(1)}" height="${h.toFixed(1)}" rx="4" fill="${col}"/>`;
            svgBars += `<text x="${cx.toFixed(1)}" y="${(y - 4).toFixed(1)}" text-anchor="middle" font-size="9" font-weight="bold" fill="${col}">${st.meanIdx.toFixed(0)}%</text>`;
            svgBars += `<text x="${cx.toFixed(1)}" y="${pT + pH + 15}" text-anchor="middle" font-size="9" fill="#1e293b">${esc(shortLbl)}</text>`;
            svgBars += `<text x="${cx.toFixed(1)}" y="${pT + pH + 27}" text-anchor="middle" font-size="8" fill="#64748b">(${st.meanRaw.toFixed(1)})</text>`;
        });
        svgBars += '</svg>';

        // Render Distribusi TKJI
        const tkjiDefs = [
            { code: 'BS', name: 'Baik Sekali', color: '#059669' },
            { code: 'B',  name: 'Baik',        color: '#0284c7' },
            { code: 'S',  name: 'Sedang',      color: '#d97706' },
            { code: 'K',  name: 'Kurang',      color: '#ea580c' },
            { code: 'KS', name: 'Kurang Sekali', color: '#991b1b' },
        ];
        let distHtml = '';
        tkjiDefs.forEach((td) => {
            const cnt = dist[td.code] || 0;
            const pct = Math.round((cnt / evaluated.length) * 100);
            distHtml += `
                <div class="mb-2">
                    <div class="d-flex justify-content-between small mb-1">
                        <span class="fw-semibold">${td.name} (${td.code})</span>
                        <span class="text-muted">${cnt} siswa (${pct}%)</span>
                    </div>
                    <div class="progress" style="height:8px;border-radius:999px;background:#eef2f7;">
                        <div class="progress-bar" style="width:${pct}%;background:${td.color};border-radius:999px;"></div>
                    </div>
                </div>`;
        });

        // Render Klaster K-Means
        let clusterHtml = '<div class="row g-2">';
        clusters.forEach((cl) => {
            const sampleNames = cl.members.slice(0, 3).map((m) => esc(m.nama_siswa)).join(', ') + (cl.members.length > 3 ? ` +${cl.members.length - 3} lainnya` : '');
            clusterHtml += `
                <div class="col-12 col-md-6">
                    <div class="p-2 px-3 rounded-3 h-100" style="background:${cl.bg};border:1px solid ${cl.color}33;border-left:4px solid ${cl.color};">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-bold small" style="color:${cl.color};">${esc(cl.name)}</span>
                            <span class="badge rounded-pill" style="background:${cl.color};">${cl.members.length} siswa</span>
                        </div>
                        <div class="text-muted mt-1" style="font-size:0.75rem;">Rata-rata Indeks: <strong>${cl.avgIdx.toFixed(1)}/100</strong> &bull; ${esc(cl.desc)}</div>
                        <div class="mt-1" style="font-size:0.73rem;color:#334155;"><strong>Anggota:</strong> ${sampleNames}</div>
                    </div>
                </div>`;
        });
        clusterHtml += '</div>';

        // Render Korelasi IMT
        let imtHtml = '<div class="d-flex flex-wrap gap-2">';
        Object.keys(imtGroups).forEach((k) => {
            const g = imtGroups[k];
            const avg = g.sum / g.cnt;
            imtHtml += `<span class="badge rounded-pill text-bg-light border px-3 py-2 text-dark fw-normal" style="font-size:0.76rem;">
                <strong>${esc(k)}</strong>: ${g.cnt} siswa &bull; Indeks <strong class="text-success">${avg.toFixed(1)}</strong>
            </span>`;
        });
        imtHtml += '</div>';

        // Render Daftar Siswa Prioritas Pembinaan
        let prioHtml = '';
        if (priorityList.length > 0) {
            prioHtml = '<div class="mt-3 p-2 px-3 rounded-3 border bg-white">' +
                '<div class="small fw-bold text-danger mb-2"><i class="fas fa-exclamation-triangle me-1"></i>Deteksi Outlier &amp; Prioritas Pembinaan (Z-Score / Risiko IMT)</div>' +
                '<div class="d-flex flex-wrap gap-2">';
            priorityList.forEach((s) => {
                prioHtml += `<span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-semibold" style="font-size:0.75rem;">
                    ${esc(s.nama_siswa)} (${s.index100.toFixed(0)}/100${s.imtRisk ? ' • IMT ' + esc(s.kategori_imt) : ''})
                </span>`;
            });
            prioHtml += '</div></div>';
        }

        host.innerHTML = `
            <!-- 4 KPI Ringkas -->
            <div class="row g-2 mb-3">
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Indeks Kebugaran Kelas</div>
                        <div class="fs-4 fw-bold mt-1" style="color:${classTkji.color};">${classAvgIdx.toFixed(1)} <span class="fs-6 text-muted">/100</span></div>
                        <span class="badge ${classTkji.badge} rounded-pill" style="font-size:0.7rem;">TKJI: ${classTkji.label}</span>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Siswa Terevaluasi</div>
                        <div class="fs-4 fw-bold text-dark mt-1">${evaluated.length} <span class="fs-6 text-muted">/ ${totalStudents}</span></div>
                        <div class="small text-muted" style="font-size:0.72rem;">Skala input: 0–${maxScale}</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Aspek Terkuat</div>
                        <div class="fw-bold text-success mt-1 text-truncate" title="${esc(strongest.label)}">${esc(strongest.label)}</div>
                        <div class="small text-muted" style="font-size:0.72rem;">Indeks ${strongest.meanIdx.toFixed(1)}% (rata ${strongest.meanRaw.toFixed(1)})</div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="p-2 px-3 rounded-3 border bg-white h-100">
                        <div class="text-muted text-uppercase fw-bold" style="font-size:0.68rem;">Kelemahan Dominan</div>
                        <div class="fw-bold text-danger mt-1 text-truncate" title="${esc(weakest.label)}">${esc(weakest.label)}</div>
                        <div class="small text-muted" style="font-size:0.72rem;">Indeks ${weakest.meanIdx.toFixed(1)}% (rata ${weakest.meanRaw.toFixed(1)})</div>
                    </div>
                </div>
            </div>

            <!-- Grafik Profil Kelas & Distribusi TKJI -->
            <div class="row g-3 mb-3">
                <div class="col-12 col-lg-7">
                    <div class="p-3 rounded-3 border bg-white h-100">
                        <div class="small fw-bold text-dark mb-2"><i class="fas fa-chart-column text-success me-1"></i>Profil Rata-Rata Kelas vs Target Standar Nasional TKJI</div>
                        ${svgBars}
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <div class="p-3 rounded-3 border bg-white h-100">
                        <div class="small fw-bold text-dark mb-2"><i class="fas fa-medal text-warning me-1"></i>Distribusi Kategori Standar TKJI</div>
                        ${distHtml}
                    </div>
                </div>
            </div>

            <!-- Clustering K-Means -->
            <div class="mb-3">
                <div class="small fw-bold text-dark mb-2"><i class="fas fa-brain text-primary me-1"></i>Segmentasi Klaster Kebugaran (K-Means Analisis Machine Learning)</div>
                ${clusterHtml}
            </div>

            <!-- Rekomendasi Kelas & Korelasi IMT -->
            <div class="p-3 rounded-3 border bg-light">
                <div class="small fw-bold text-success mb-1"><i class="fas fa-dumbbell me-1"></i>Rekomendasi Program Latihan Kelas</div>
                <div class="small text-dark mb-2">${esc(getTrainingAdvice(weakest.label, ''))}</div>
                <div class="small fw-bold text-muted mb-1">Korelasi Status IMT (Kemenkes RI) vs Indeks Kebugaran:</div>
                ${imtHtml}
                ${prioHtml}
            </div>
        `;
    }

    // Insight Analisis Machine Learning & Standar TKJI per siswa (untuk Modal Grafik)
    function renderStudentInsight(apiData) {
        const hist = (apiData && apiData.history) ? apiData.history : [];
        const items = (apiData && apiData.items) ? apiData.items : [];
        const fisik = (apiData && apiData.fisik) ? apiData.fisik : [];
        if (hist.length === 0 || items.length === 0) return '';

        const allVals = [];
        hist.forEach((h) => (h.scores || []).forEach((v) => { if (v !== null) allVals.push(v); }));
        const maxScale = detectMaxScale(allVals);
        const latest = hist[hist.length - 1];
        const idx100 = toIndex100(latest.avg, maxScale);
        const tkji = classifyTKJI(idx100);

        // Cari aspek terlemah & terkuat siswa
        let weakIdx = -1, strongIdx = -1, minV = Infinity, maxV = -Infinity;
        items.forEach((_, i) => {
            const v = (latest.scores && latest.scores[i] !== null) ? latest.scores[i] : null;
            if (v !== null) {
                if (v < minV) { minV = v; weakIdx = i; }
                if (v > maxV) { maxV = v; strongIdx = i; }
            }
        });
        const weakName = weakIdx >= 0 ? items[weakIdx] : '-';
        const strongName = strongIdx >= 0 ? items[strongIdx] : '-';
        const latestImtKat = fisik.length > 0 ? (fisik[fisik.length - 1].kategori || '') : '';

        // Prediksi tren regresi linear bila >= 2 semester
        let predHtml = '';
        if (hist.length >= 2) {
            const pred = predictNextSemester(hist.map((h) => h.avg));
            if (pred) {
                const arrow = pred.slope > 0.05 ? '&#9650; Naik' : (pred.slope < -0.05 ? '&#9660; Turun' : '&#8226; Stabil');
                const clr = pred.slope > 0.05 ? 'text-success' : (pred.slope < -0.05 ? 'text-danger' : 'text-secondary');
                predHtml = `<div class="mt-1 small"><strong>Prediksi Semester Berikutnya (Regresi Linear):</strong> <span class="fw-bold ${clr}">${Math.min(maxScale, pred.predicted).toFixed(1)} (${arrow})</span></div>`;
            }
        }

        return `
            <div class="mt-3 p-3 rounded-3 border" style="background:linear-gradient(135deg,#f0fdf4 0%,#ffffff 100%);border-color:#a7f3d0 !important;">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <strong class="small text-success"><i class="fas fa-brain me-1"></i>Analisis Machine Learning &amp; Standar Nasional TKJI</strong>
                    <span class="badge ${tkji.badge} rounded-pill">TKJI: ${tkji.label} (${idx100.toFixed(1)}/100)</span>
                </div>
                <div class="small text-dark">
                    <div><strong>Klaster Profil:</strong> ${esc(tkji.clusterHint)} &bull; <strong>Terkuat:</strong> <span class="text-success fw-semibold">${esc(strongName)}</span> &bull; <strong>Perlu Ditingkatkan:</strong> <span class="text-danger fw-semibold">${esc(weakName)}</span></div>
                    ${predHtml}
                    <div class="mt-2 p-2 rounded-2 bg-white border small">
                        <i class="fas fa-dumbbell text-success me-1"></i><strong>Rekomendasi Latihan:</strong> ${esc(getTrainingAdvice(weakName, latestImtKat))}
                    </div>
                </div>
            </div>
        `;
    }

    document.addEventListener('DOMContentLoaded', () => {
        renderClassPanel();
        let debounceTimer = null;
        document.addEventListener('input', (e) => {
            if (e.target && e.target.classList && e.target.classList.contains('nilai-input')) {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(renderClassPanel, 250);
            }
        });
    });

    window.PjokMLAnalytics = {
        refresh: renderClassPanel,
        renderStudentInsight,
    };
})();
