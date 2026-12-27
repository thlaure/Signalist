import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { fileURLToPath } from 'node:url'
import { loadEnv } from 'vite'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  const config = loadEnv(mode, process.cwd(), 'SIGNALIST_');
  const backend = config.SIGNALIST_DEV_BACKEND_URL || `http://localhost:${config.SIGNALIST_HTTP_PORT || '8000'}`;
  return {
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    port: 5173,
    proxy: {
      '/oauth': { target: backend, changeOrigin: true },
      '/api': {
        target: backend,
        changeOrigin: true,
      },
    },
  },
  test: {
    globals: true,
    environment: 'jsdom',
    setupFiles: './src/test/setup.ts',
    testTimeout: 15_000,
    // Node 25+ defines its own localStorage, which hides the one from jsdom.
    // Node 24 already knows this flag, so it is safe on both.
    execArgv: ['--no-experimental-webstorage'],
  },
  };
})
