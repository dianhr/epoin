/**
 * SPA Hydrated Modular Controller untuk Dashboard Hubin (hubin/index.php)
 */
(function () {
    let isLoading = false;

    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtNum(n) {
        return Number(n || 0).toLocaleString('id-ID');
    }

    function applyDudiFilter() {
        const inp = document.getElementById('cariSerapanDudi');
        const q = (inp ? inp.value : '').trim().toLowerCase();
        document.querySelectorAll('#tabelSerapanDudi tbody tr.row-dudi-item').forEach(function (tr) {
            tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
        });
    }

    function applyRecentPklFilter() {
        const inp = document.getElementById('cariRecentPkl');
        const q = (inp ? inp.value : '').trim().toLowerCase();
        document.querySelectorAll('#tabelRecentPkl tbody tr.row-pkl-item').forEach(function (tr) {
            tr.style.display = (!q || tr.textContent.toLowerCase().includes(q)) ? '' : 'none';
        });
    }

    function renderKpi(kpi) {
        const elTot  = document.getElementById('kpiTotalPesertaPkl');
        const elSel  = document.getElementById('kpiPklSelesaiSub');
        const elBer  = document.getElementById('kpiPklBerlangsung');
        const elPer  = document.getElementById('kpiTotalPerusahaan');
        const elPemb = document.getElementById('kpiTotalPembimbing');

        if (elTot)  elTot.textContent  = fmtNum(kpi.total_peserta_pkl);
        if (elSel)  elSel.textContent  = fmtNum(kpi.pkl_selesai) + ' sudah selesai';
        if (elBer)  elBer.textContent  = fmtNum(kpi.pkl_berlangsung);
        if (elPer)  elPer.textContent  = fmtNum(kpi.total_perusahaan);
        if (elPemb) elPemb.textContent = fmtNum(kpi.total_pembimbing);
    }

    function renderTopDudi(list) {
        const tbody = document.getElementById('tbodySerapanDudi');
        const subEl = document.getElementById('subSerapanDudi');
        if (subEl) {
            subEl.textContent = 'Menampilkan semua ' + fmtNum(list.length) + ' mitra industri';
        }
        if (!tbody) return;

        if (!list.length) {
            tbody.innerHTML = '<tr><td colspan="3" class="text-center text-muted py-4">Belum ada data perusahaan mitra.</td></tr>';
            return;
        }

        let html = '';
        list.forEach(function (dd, idx) {
            const jml = Number(dd.jml_siswa || 0);
            const pct = Number(dd.pct || 0);
            const badgeCls = jml > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary';
            const alamatHtml = dd.alamat
                ? '<div class="text-muted text-truncate" style="font-size:0.72rem; max-width: 260px;" title="' + escHtml(dd.alamat) + '">' + escHtml(dd.alamat) + '</div>'
                : '';

            html += '<tr class="row-dudi-item hubin-fade-in">'
                + '<td class="text-center text-muted align-middle">' + (idx + 1) + '</td>'
                + '<td>'
                    + '<div class="fw-semibold text-dark" title="' + escHtml(dd.nama_perusahaan) + '">' + escHtml(dd.nama_perusahaan) + '</div>'
                    + '<div class="progress rounded-pill my-1" style="height: 6px; background: #e8f1ee;">'
                        + '<div class="progress-bar rounded-pill" style="width: ' + pct + '%; background: linear-gradient(90deg, #065f46, #0284c7);"></div>'
                    + '</div>'
                    + alamatHtml
                + '</td>'
                + '<td class="text-end align-middle text-nowrap">'
                    + '<span class="badge ' + badgeCls + ' rounded-pill">' + jml + ' siswa</span>'
                + '</td>'
            + '</tr>';
        });
        tbody.innerHTML = html;
        applyDudiFilter();
    }

    function renderRecentPkl(list) {
        const tbody = document.getElementById('tbodyRecentPkl');
        if (!tbody) return;

        if (!list.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">Belum ada data penempatan PKL.</td></tr>';
            return;
        }

        let html = '';
        list.forEach(function (rp) {
            const nisHtml = rp.nis ? ' &bull; ' + escHtml(rp.nis) : '';
            html += '<tr class="row-pkl-item hubin-fade-in">'
                + '<td>'
                    + '<div class="fw-semibold text-dark">' + escHtml(rp.nama_siswa) + '</div>'
                    + '<div class="text-muted" style="font-size:0.73rem;">' + escHtml(rp.nama_kelas) + nisHtml + '</div>'
                + '</td>'
                + '<td>'
                    + '<div class="fw-semibold text-dark">' + escHtml(rp.nama_perusahaan) + '</div>'
                    + '<div class="text-muted" style="font-size:0.73rem;"><i class="bi bi-person-badge me-1"></i>' + escHtml(rp.nama_guru) + '</div>'
                + '</td>'
                + '<td class="text-nowrap" style="font-size:0.76rem;">'
                    + escHtml(rp.mulai_indo) + '<br><span class="text-muted">s.d. ' + escHtml(rp.akhir_indo) + '</span>'
                + '</td>'
                + '<td class="text-center">'
                    + '<span class="badge ' + escHtml(rp.status_class) + ' rounded-pill px-2">' + escHtml(rp.status_label) + '</span>'
                + '</td>'
                + '<td class="text-center">'
                    + '<a href="editPKL.php?id=' + Number(rp.id_pkl) + '" class="btn btn-outline-secondary btn-sm rounded-pill px-2 py-0" title="Edit Data PKL">'
                        + '<i class="bi bi-pencil"></i>'
                    + '</a>'
                + '</td>'
            + '</tr>';
        });
        tbody.innerHTML = html;
        applyRecentPklFilter();
    }

    window.loadHubinBeranda = function () {
        if (isLoading) return;
        isLoading = true;

        const btnRef = document.getElementById('btnRefreshHubin');
        const icoRef = btnRef ? btnRef.querySelector('i') : null;
        if (btnRef) btnRef.disabled = true;
        if (icoRef) icoRef.classList.add('hubin-spin');

        fetch('api/beranda_data.php', { credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) {
                    window.location.href = '../login.php';
                    return null;
                }
                return r.json();
            })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    throw new Error((res && res.message) || 'Gagal memuat data dashboard Hubin.');
                }
                renderKpi(res.kpi || {});
                renderTopDudi(Array.isArray(res.top_dudi) ? res.top_dudi : []);
                renderRecentPkl(Array.isArray(res.recent_pkl) ? res.recent_pkl : []);

                const updEl = document.getElementById('hubinUpdatedAt');
                if (updEl && res.updated_at) {
                    updEl.textContent = 'Diperbarui ' + res.updated_at;
                }
            })
            .catch(function (err) {
                const msg = (err && err.message) ? err.message : 'Terjadi kesalahan jaringan.';
                const errRow = '<tr><td colspan="5" class="text-center text-danger py-4 small">'
                    + '<i class="bi bi-exclamation-triangle me-1"></i>' + escHtml(msg)
                    + ' <button type="button" class="btn btn-sm btn-outline-danger rounded-pill ms-2" onclick="loadHubinBeranda()">Coba Lagi</button>'
                    + '</td></tr>';
                const tbD = document.getElementById('tbodySerapanDudi');
                const tbP = document.getElementById('tbodyRecentPkl');
                if (tbD) tbD.innerHTML = errRow.replace('colspan="5"', 'colspan="3"');
                if (tbP) tbP.innerHTML = errRow;
            })
            .finally(function () {
                isLoading = false;
                if (btnRef) btnRef.disabled = false;
                if (icoRef) icoRef.classList.remove('hubin-spin');
            });
    };

    document.addEventListener('DOMContentLoaded', function () {
        const inpPkl  = document.getElementById('cariRecentPkl');
        const inpDudi = document.getElementById('cariSerapanDudi');
        if (inpPkl)  inpPkl.addEventListener('input', applyRecentPklFilter);
        if (inpDudi) inpDudi.addEventListener('input', applyDudiFilter);

        window.loadHubinBeranda();
    });
})();
