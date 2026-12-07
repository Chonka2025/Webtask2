import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  // Порт nginx берём из общего .env в корне репозитория.
  const rootEnv = loadEnv(mode, '..', '')
  const apiTarget = `http://127.0.0.1:${rootEnv.NGINX_PORT || '8080'}`

  return {
    // SPA живёт по /app/, чтобы не перекрывать HTML-страницы заданий
    // (/boards, /login, /register), которые остаются доступными.
    base: '/app/',
    plugins: [react(), tailwindcss()],
    server: {
      port: 5173,
      proxy: {
        '/api': {
          target: apiTarget,
          changeOrigin: true,
        },
      },
    },
    build: {
      // Сборка попадает в public/app и раздаётся nginx по /app/.
      outDir: '../app/public/app',
      emptyOutDir: true,
    },
  }
})
