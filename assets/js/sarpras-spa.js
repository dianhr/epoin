/**
 * SPA Modular Controller — Dashboard Sarana & Prasarana (Sarpras)
 */
(function () {
    let activeTab = 'beranda';

    window.toggleSpSidebar = function () {
        const sb = document.getElementById('spSidebar');
        const ov = document.getElementById('spOverlay');
        if (sb) sb.classList.toggle('open');
        if (ov) ov.classList.toggle('show');
    };
    window.closeSpSidebar = function () {
        const sb = document.getElementById('spSidebar');
        const ov = document.getElementById('spOverlay');
        if (sb) sb.classList.remove('open');
        if (ov) ov.classList.remove('show');
    };

    function showToast(msg, ok) {
        const box = document.getElementById('spToastBox');
        if (!box) { alert(msg); return; }
        const el = document.createElement('div');
        el.className = 'alert alert-' + (ok ? 'success' : 'danger') + ' shadow-sm py-2 px-3 mb-2 rounded-3 small fw-semibold';
        el.textContent = msg;
        box.appendChild(el);
        setTimeout(function () { el.remove(); }, 3600);
    }

    window.loadSarprasTab = function (tab, pushHash) {
        activeTab = tab || 'beranda';
        const main = document.getElementById('sarprasMain');
        const titleEl = document.getElementById('spTopbarTitle');
        if (!main) return;

        window.closeSpSidebar();
        document.querySelectorAll('.sp-nav-btn[data-tab]').forEach(function (b) {
            const isAct = b.getAttribute('data-tab') === activeTab;
            b.classList.toggle('active', isAct);
            if (isAct && titleEl) {
                titleEl.textContent = b.getAttribute('data-title') || 'Sarana & Prasarana';
            }
        });
        if (pushHash !== false) {
            try { history.replaceState(null, '', '#' + activeTab); } catch (e) {}
        }

        main.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border text-primary mb-2"></div><div class="small fw-semibold">Memuat modul...</div></div>';
        fetch('api/data_loader.php?tab=' + encodeURIComponent(activeTab) + '&_=' + Date.now(), { credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then(function (html) {
                main.innerHTML = html;
                main.querySelectorAll('script').forEach(function (oldS) {
                    const ns = document.createElement('script');
                    ns.textContent = oldS.textContent;
                    oldS.parentNode.replaceChild(ns, oldS);
                });
            })
            .catch(function () {
                main.innerHTML = '<div class="alert alert-danger">Gagal memuat modul. Silakan coba lagi.</div>';
            });
    };

    window.sarprasSubmitForm = function (form, event) {
        if (event) event.preventDefault();
        const btn = form.querySelector('button[type="submit"]');
        const oldHtml = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...'; }

        fetch('api/actions.php', {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                showToast((res && res.message) || 'Selesai.', !!(res && res.ok));
                if (res && res.ok) {
                    const modalEl = form.closest('.modal');
                    if (modalEl) {
                        const inst = bootstrap.Modal.getInstance(modalEl);
                        if (inst) inst.hide();
                    }
                    window.loadSarprasTab(activeTab, false);
                }
            })
            .catch(function () { showToast('Kesalahan jaringan saat menyimpan data.', false); })
            .finally(function () {
                if (btn) { btn.disabled = false; btn.innerHTML = oldHtml; }
            });
        return false;
    };

    window.sarprasPostAction = function (payload, confirmMsg) {
        if (confirmMsg && !confirm(confirmMsg)) return;
        const fd = new FormData();
        Object.keys(payload || {}).forEach(function (k) { fd.append(k, String(payload[k])); });
        fetch('api/actions.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                showToast((res && res.message) || 'Selesai.', !!(res && res.ok));
                if (res && res.ok) window.loadSarprasTab(activeTab, false);
            })
            .catch(function () { showToast('Kesalahan jaringan.', false); });
    };

    window.sarprasFilterList = function (inputId, tableId, mobileWrapId) {
        const q = (document.getElementById(inputId)?.value || '').trim().toLowerCase();
        if (tableId) {
            document.querySelectorAll('#' + tableId + ' tbody tr').forEach(function (tr) {
                tr.classList.toggle('d-none', !!q && tr.textContent.toLowerCase().indexOf(q) === -1);
            });
        }
        if (mobileWrapId) {
            document.querySelectorAll('#' + mobileWrapId + ' .sp-mobile-card').forEach(function (c) {
                c.classList.toggle('d-none', !!q && c.textContent.toLowerCase().indexOf(q) === -1);
            });
        }
    };

    window.openQrInventaris = function (kode, nama, ruang) {
        const wrap = document.getElementById('spQrCanvasWrap');
        const lblKode = document.getElementById('spQrKode');
        const lblNama = document.getElementById('spQrNama');
        const lblRuang = document.getElementById('spQrRuang');
        if (!wrap) return;
        wrap.innerHTML = '';
        if (lblKode) lblKode.textContent = kode || '-';
        if (lblNama) lblNama.textContent = nama || '-';
        if (lblRuang) lblRuang.textContent = ruang || 'Belum ditempatkan';
        if (typeof window.QRCode === 'function') {
            new window.QRCode(wrap, {
                text: 'EPOIN-SARPRAS|' + kode + '|' + nama + '|' + (ruang || '-'),
                width: 180,
                height: 180
            });
        } else {
            wrap.innerHTML = '<div class="small text-muted">QRCode library tidak termuat.</div>';
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('spQrModal')).show();
    };

    document.addEventListener('DOMContentLoaded', function () {
        const hash = (window.location.hash || '').replace('#', '').trim().toLowerCase();
        const valid = ['beranda', 'inventaris', 'ruangan', 'kerusakan', 'peminjaman', 'pengadaan', 'mutasi', 'laporan'];
        window.loadSarprasTab(valid.indexOf(hash) !== -1 ? hash : 'beranda', false);
    });
})();
