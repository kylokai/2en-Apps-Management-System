import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        vue(),
        tailwindcss(),
    ],
    server: {
        // Dev-only proxy. Production should serve frontend behind a reverse proxy
        // that routes /api to the Laravel backend, OR set VITE_API_BASE_URL.
        proxy: {
            '/api': {
                target: 'http://127.0.0.1:8000',
                changeOrigin: true,
            },
        },
    },
});
