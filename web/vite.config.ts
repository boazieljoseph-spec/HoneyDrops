import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  server: {
    host: '127.0.0.1',
    port: 5173,
    proxy: {
      // Close each proxied request. The PHP dev server is single-threaded and
      // stalls when a keep-alive connection stays open.
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
        agent: false,
        headers: { Connection: 'close' },
      },
      '/up': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
        agent: false,
        headers: { Connection: 'close' },
      },
    },
  },
});
