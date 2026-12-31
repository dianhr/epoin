const inputs = Array.from(document.querySelectorAll('.nilai-input'));

function updateLiveStats() {
    let filled = 0, sum = 0;
    inputs.forEach(inp => {
        const raw = inp.value.trim();
        inp.classList.remove('is-low', 'is-ok');
        if (raw !== '') {
            const v = parseInt(raw, 10);
            if (!isNaN(v) && v >= 0 && v <= 100) {
                filled++;
                sum += v;
                inp.classList.add(v < 75 ? 'is-low' : 'is-ok');
            }
        }
    });
    const elF = document.getElementById('liveFilled');
    const elA = document.getElementById('liveAvg');
    if (elF) elF.textContent = filled + ' / ' + inputs.length;
    if (elA) elA.textContent = filled > 0 ? (sum / filled).toFixed(1) : '0.0';
}

function fillEmptyInputs() {
    const raw = (document.getElementById('massFillVal')?.value || '').trim();
    const v = parseInt(raw, 10);
    if (raw === '' || isNaN(v) || v < 0 || v > 100) {
        alert('Masukkan angka 0 sampai 100 terlebih dahulu.');
        return;
    }
    inputs.forEach(inp => {
        if (inp.value.trim() === '') inp.value = String(v);
    });
    updateLiveStats();
}

// Enter untuk pindah cepat ke baris input berikutnya (Mode 1 & 2)
inputs.forEach((inp, idx) => {
    inp.addEventListener('input', updateLiveStats);
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (inputs[idx + 1]) {
                inputs[idx + 1].focus();
                inputs[idx + 1].select();
            }
        }
    });
});

// === LOGIKA MODE 3: MATRIKS SEMUA SISWA x SEMUA MAPEL x SEM 1-6 ===
const mxInputs = Array.from(document.querySelectorAll('.mx-input'));
const dirtyMap = new Map();

function updateDirtyBadge() {
    const badge = document.getElementById('dirtyBadge');
    if (badge) {
        badge.textContent = dirtyMap.size + ' perubahan';
        badge.className = dirtyMap.size > 0
            ? 'badge bg-warning text-dark rounded-pill px-3 py-2 fw-bold'
            : 'badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill px-3 py-2';
    }
}

mxInputs.forEach(inp => {
    inp.addEventListener('input', function () {
        const raw = inp.value.trim();
        const orig = inp.dataset.orig ?? '';
        const key = `${inp.dataset.s}_${inp.dataset.m}_${inp.dataset.sm}`;
        inp.classList.remove('is-low', 'is-ok', 'is-dirty');

        if (raw !== '' && raw !== orig) {
            const v = parseInt(raw, 10);
            if (!isNaN(v) && v >= 0 && v <= 100) {
                inp.classList.add('is-dirty');
                dirtyMap.set(key, { s: inp.dataset.s, m: inp.dataset.m, sm: inp.dataset.sm, v: v });
            }
        } else {
            dirtyMap.delete(key);
            if (raw !== '') {
                const v = parseInt(raw, 10);
                if (!isNaN(v)) inp.classList.add(v < 75 ? 'is-low' : 'is-ok');
            }
        }
        updateDirtyBadge();
    });

    // Enter turun ke siswa berikutnya di kolom (mapel + semester) yang sama
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const m = inp.dataset.m;
            const sm = inp.dataset.sm;
            const colInputs = mxInputs.filter(el => el.dataset.m === m && el.dataset.sm === sm && el.closest('tr').style.display !== 'none');
            const curPos = colInputs.indexOf(inp);
            if (curPos >= 0 && colInputs[curPos + 1]) {
                colInputs[curPos + 1].focus();
                colInputs[curPos + 1].select();
            }
        }
    });
});

function prepareMatrixSubmit() {
    if (dirtyMap.size === 0) {
        alert('Belum ada perubahan nilai yang diinput pada matriks.');
        return false;
    }
    const hidden = document.getElementById('matrixJson');
    if (hidden) {
        hidden.value = JSON.stringify(Array.from(dirtyMap.values()));
    }
    return true;
}

function toggleMatrixSemesters() {
    const activeSems = new Set();
    document.querySelectorAll('.sem-toggle:checked').forEach(cb => activeSems.add(cb.value));
    if (activeSems.size === 0) {
        alert('Minimal 1 semester harus ditampilkan.');
        document.getElementById('semChk1').checked = true;
        activeSems.add('1');
    }
    ['1','2','3','4','5','6'].forEach(sm => {
        const show = activeSems.has(sm);
        document.querySelectorAll('.sem-col-' + sm).forEach(el => {
            el.style.display = show ? '' : 'none';
        });
    });
    document.querySelectorAll('.mapel-group-th').forEach(th => {
        th.colSpan = activeSems.size;
    });
}

function filterMatrixSiswa() {
    const q = (document.getElementById('mxSearchSiswa')?.value || '').trim().toLowerCase();
    document.querySelectorAll('.mx-siswa-row').forEach(tr => {
        const hay = tr.getAttribute('data-search') || '';
        tr.style.display = (q === '' || hay.includes(q)) ? '' : 'none';
    });
}
if (window.WALAS_NILAI_CONFIG && window.WALAS_NILAI_CONFIG.isLocked) {
(function lockWalasInputs() {
    document.querySelectorAll('button[name="simpan_nilai"], button[name="reset_nilai_semester"], #btnResetNilaiSem, button[name="import_excel"], input[name="file_excel"], #massFillVal').forEach(el => {
        el.disabled = true;
    });
    document.querySelectorAll('form[method="post"] input[type="number"], form[method="post"] input.mx-input').forEach(el => {
        el.readOnly = true;
        el.style.backgroundColor = '#f1f5f9';
    });
})();
}