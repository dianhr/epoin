import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  base: './', // Menggunakan path relatif agar fleksibel di local maupun cloud subfolder
  plugins: [react()],
  server: {
    proxy: {
      '/api_piket.php': {
        target: 'http://localhost/epoin2025/reac',
        changeOrigin: true,
      },
      '/uploads': {
        target: 'http://localhost/epoin2025',
        changeOrigin: true,
      }
    }
  }
});