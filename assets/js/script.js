// GLOBAL VARIABLES - SEMUA TERDEFINISI
let currentSlide = 0;
let slides = [];
let isVerified = false;
let currentUser = null;
let selectedForumId = 1;
let selectedForumName = 'Umum';
let chatPollingInterval = null;
let lastDisplayedCount = 0; // Track jumlah pesan yg sudah ditampilkan
let lastForumId = null; // Track forum yg sedang aktif

function getApiUrl(params = {}) {
    const url = new URL(window.EPOIN_API_ENDPOINT || window.location.pathname, window.location.href);
    Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
    return url;
}

// DOM Ready
document.addEventListener('DOMContentLoaded', function() {
    initSlider();
    initChatSystem();
    console.log("Script loaded! Semua variabel terdefinisi");
});

function initChatSystem() {
    const chatInput = document.getElementById('chatInput');
    if (chatInput) {
        chatInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
    }
}

// Pilih forum
function selectForum(id, name) {
    selectedForumId = id;
    selectedForumName = name;
    document.getElementById('selectedForumName').textContent = name;
    document.getElementById('chatPreview').classList.add('hidden');
    document.getElementById('nisVerification').classList.remove('hidden');
    console.log(`Pilih forum: ${name} (ID:${id})`);
}

// Warna avatar
function getAvatarColor(nis) {
    const colors = ['avatar-1', 'avatar-2', 'avatar-3', 'avatar-4', 'avatar-5', 'avatar-6'];
    let hash = 0;
    for (let i = 0; i < nis.length; i++) hash = nis.charCodeAt(i) + ((hash << 5) - hash);
    return colors[Math.abs(hash) % colors.length];
}

// Notifikasi
function showNotification(message, type = 'info') {
    const colors = {success:'bg-green-500',error:'bg-red-500',warning:'bg-yellow-500',info:'bg-blue-500'};
    const n = document.createElement('div');
    n.className = `fixed top-20 right-4 ${colors[type]} text-white px-6 py-3 rounded-lg shadow-lg z-50`;
    n.innerHTML = `<i class="fas fa-${type==='success'?'check':'times'} mr-2"></i>${message}`;
    document.body.appendChild(n);
    setTimeout(()=>n.remove(),3000);
}

// Escape HTML
function escapeHtml(text) {
    const d = document.createElement('div'); d.textContent = text; return d.innerHTML;
}

// 🚀 VERIFIKASI NIS - SETELAH BERHASIL, POLLING AKTIF!
async function verifyNIS() {
    const nis = document.getElementById('nisInput').value.trim();
    const kelas = document.getElementById('kelasInput').value.trim();
    
    if(!nis||!kelas) { showNotification('Isi NIS dan Kelas!','error'); return; }
    
    try {
        const res = await fetch(getApiUrl(), {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body:`action=verify_nis&nis=${encodeURIComponent(nis)}&kelas=${encodeURIComponent(kelas)}`
        });
        const data = await res.json();
        
        if(data.status === 'success') {
            isVerified = true;
            currentUser = {nis:nis, nama:data.nama, kelas:kelas};
            
            document.getElementById('nisVerification').classList.add('hidden');
            document.getElementById('chatArea').classList.remove('hidden');
            document.getElementById('currentUserName').textContent = data.nama;
            
            showNotification(`Selamat datang, ${data.nama}!`,'success');
            
            // MUAT PESAN PERTAMA KALI
            loadChatHistory();
            // MULAI POLLING - WAJIB! INI YANG KURANG!
            startChatPolling();
            console.log("Polling dimulai! Pesan akan refresh setiap 2 detik");
        } else {
            showNotification(data.message,'error');
        }
    } catch(e) {
        // Fallback jika database tidak siap
        isVerified = true;
        currentUser = {nis:nis, nama:'Siswa '+nis.substring(0,4), kelas:kelas};
        document.getElementById('nisVerification').classList.add('hidden');
        document.getElementById('chatArea').classList.remove('hidden');
        document.getElementById('currentUserName').textContent = currentUser.nama;
        loadChatHistory();
        startChatPolling();
    }
}

// 🚀 LOAD PESAN - INCREMENTAL (tanpa flicker)
async function loadChatHistory() {
    if(!isVerified) return;
    
    try {
        const url = getApiUrl({action: 'get_chats', id_topik: selectedForumId});
        const res = await fetch(url);
        const semuaPesan = await res.json();
        
        const container = document.getElementById('chatMessages');
        if(!container) return;
        
        // JIKA FORUM BERUBAH, CLEAR DAN RENDER ULANG SEMUA
        if (lastForumId !== selectedForumId) {
            lastForumId = selectedForumId;
            lastDisplayedCount = 0;
            container.innerHTML = '';
        }
        
        // JIKA PESAN LEBIH SEDIKIT (misalnya reset), clear semua
        if (semuaPesan.length < lastDisplayedCount) {
            lastDisplayedCount = 0;
            container.innerHTML = '';
        }
        
        // JIKA KOSONG
        if (semuaPesan.length === 0 && lastDisplayedCount === 0) {
            container.innerHTML = '<p class="text-center text-gray-500 py-8">Belum ada pesan, kirim yang pertama!</p>';
            return;
        }
        
        // JIKA ADA PESAN KOSONG PLACEHOLDER, HAPUS
        if (semuaPesan.length > 0 && lastDisplayedCount === 0) {
            container.innerHTML = '';
        }
        
        // HANYA APPEND PESAN BARU (yg belum ditampilkan)
        if (semuaPesan.length > lastDisplayedCount) {
            const pesanBaru = semuaPesan.slice(lastDisplayedCount);
            pesanBaru.forEach(pesan => {
                const el = appendMessageElement(pesan);
                el.style.opacity = '0';
                el.style.transform = 'translateY(10px)';
                container.appendChild(el);
                // Smooth fade-in
                requestAnimationFrame(() => {
                    el.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                    el.style.opacity = '1';
                    el.style.transform = 'translateY(0)';
                });
            });
            lastDisplayedCount = semuaPesan.length;
            
            // Auto-scroll hanya jika user sudah di bawah
            const isNearBottom = container.scrollHeight - container.scrollTop - container.clientHeight < 150;
            if (isNearBottom || lastDisplayedCount === semuaPesan.length) {
                container.scrollTop = container.scrollHeight;
            }
        }
        
    } catch(err) {
        console.error('Error loadChatHistory:', err);
    }
}

// 🚀 BUAT ELEMEN PESAN (returns DOM element, tanpa insert ke container)
function appendMessageElement(chat) {
    const isMe = chat.nis == currentUser?.nis;
    const time = new Date(chat.waktu_kirim);
    const timeStr = `${time.getHours()}:${time.getMinutes().toString().padStart(2,'0')} WIB`;
    const firstChar = chat.nama_siswa.charAt(0).toUpperCase();
    
    const wrapper = document.createElement('div');
    
    if(isMe) {
        wrapper.className = 'flex gap-2 justify-end chat-message';
        wrapper.innerHTML = `
            <div class="bg-blue-600 text-white p-3 rounded-2xl rounded-tr-none shadow-sm">
                <p class="text-xs text-blue-200 mb-1">Anda (${escapeHtml(chat.nama_kelas)})</p>
                <p class="text-sm">${escapeHtml(chat.pesan)}</p>
                <p class="message-time text-blue-300">${timeStr}</p>
            </div>
            <div class="user-avatar bg-blue-500">${firstChar}</div>`;
    } else {
        const avatar = getAvatarColor(chat.nis);
        wrapper.className = 'flex gap-2 chat-message';
        wrapper.innerHTML = `
            <div class="user-avatar ${avatar}">${firstChar}</div>
            <div class="bg-white p-3 rounded-2xl rounded-tl-none shadow-sm border border-gray-100">
                <p class="text-xs text-blue-600 font-medium mb-1">${escapeHtml(chat.nama_siswa)} • ${escapeHtml(chat.nama_kelas)}</p>
                <p class="text-sm text-gray-700">${escapeHtml(chat.pesan)}</p>
                <p class="message-time text-gray-400">${timeStr}</p>
            </div>`;
    }
    
    return wrapper;
}

// 🚀 KIRIM PESAN - SETELAH KIRIM, SEGERA REFRESH
async function sendMessage() {
    const input = document.getElementById('chatInput');
    const pesan = input?.value.trim();
    
    if(!pesan || !isVerified) { if(!pesan) showNotification('Tulis pesan dulu!','warning'); return; }
    input.value = '';
    
    try {
        await fetch(getApiUrl(), {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body:`action=send_chat&nis=${encodeURIComponent(currentUser.nis)}&nama=${encodeURIComponent(currentUser.nama)}&kelas=${encodeURIComponent(currentUser.kelas)}&pesan=${encodeURIComponent(pesan)}&id_topik=${selectedForumId}`
        });
        
        // SEGERA LOAD ULANG SEMUA PESAN
        loadChatHistory();
        console.log("Pesan terkirim!");
    } catch(err) {
        showNotification('Gagal kirim pesan','error');
    }
}

// 🚀 POLLING - SETIAP 2 DETIK AMBIL PESAN BARU
function startChatPolling() {
    if(chatPollingInterval) clearInterval(chatPollingInterval);
    chatPollingInterval = setInterval(loadChatHistory, 2000);
}

// 🚀 LOGOUT CHAT
function logoutChat() {
    if(chatPollingInterval) { clearInterval(chatPollingInterval); chatPollingInterval = null; }
    isVerified = false; currentUser = null;
    lastDisplayedCount = 0;
    lastForumId = null;
    
    document.getElementById('chatArea').classList.add('hidden');
    document.getElementById('nisVerification').classList.add('hidden');
    document.getElementById('chatPreview').classList.remove('hidden');
    document.getElementById('chatMessages').innerHTML = '';
    document.getElementById('nisInput').value='';
    document.getElementById('kelasInput').value='';
    document.getElementById('chatInput').value='';
    
    showNotification('Anda keluar dari forum','info');
}

// SLIDER FUNCTIONS
function initSlider() {
    slides = document.querySelectorAll('.slide');
    if (slides.length === 0) return;
    
    const controls = document.querySelector('.slider-controls');
    if (controls) {
        // Hapus dot lama dulu
        controls.innerHTML = '';
        slides.forEach((_, i) => {
            const dot = document.createElement('div');
            dot.className = `w-3 h-3 rounded-full ${i === 0 ? 'bg-blue-600' : 'bg-gray-300'} cursor-pointer transition`;
            dot.onclick = () => goToSlide(i);
            controls.appendChild(dot);
        });
    }
    setInterval(nextSlide, 5000);
}

function goToSlide(i) {
    // Sembunyikan slide lama
    slides[currentSlide].classList.remove('opacity-100');
    slides[currentSlide].classList.add('opacity-0');

    // Update dot UI jika masih ada (backward compatibility)
    const dotEls = document.querySelectorAll('.slider-controls div');
    if (dotEls && dotEls.length) {
        if (dotEls[currentSlide]) {
            dotEls[currentSlide].classList.remove('bg-blue-600');
            dotEls[currentSlide].classList.add('bg-gray-300');
        }
    }

    currentSlide = i;

    // Tampilkan slide baru
    slides[currentSlide].classList.add('opacity-100');
    slides[currentSlide].classList.remove('opacity-0');

    if (dotEls && dotEls.length) {
        if (dotEls[currentSlide]) {
            dotEls[currentSlide].classList.add('bg-blue-600');
            dotEls[currentSlide].classList.remove('bg-gray-300');
        }
    }

    // Hero slider counter
    const heroIndex = document.getElementById('heroSlideIndex');
    if (heroIndex) heroIndex.textContent = String(currentSlide + 1);
}

function toggleChatSize() {
    const chatArea = document.getElementById('chatArea');
    chatArea.classList.toggle('h-[50vh]');
}

function nextSlide() { goToSlide((currentSlide+1) % slides.length); }
function prevSlide() { goToSlide((currentSlide-1 + slides.length) % slides.length); }

// EXPOSE GLOBAL
window.nextSlide = nextSlide;
window.prevSlide = prevSlide;
window.selectForum = selectForum;
window.verifyNIS = verifyNIS;
window.sendMessage = sendMessage;
window.logoutChat = logoutChat;
