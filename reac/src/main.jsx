import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.jsx'

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <App />
  </StrictMode>,
)

// ===== PWA: daftarkan Service Worker setelah halaman selesai dimuat =====
// Path relatif supaya cocok untuk subfolder (mis. /epoin2025/reac/)
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker
      .register('./sw.js')
      .then((reg) => console.log('Service Worker terdaftar:', reg.scope))
      .catch((err) => console.error('Gagal mendaftarkan Service Worker:', err));
  });
}
