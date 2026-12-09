import path from 'node:path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: {
      '@': path.resolve(import.meta.dirname, './src'),
    },
  },
  build: {
    rolldownOptions: {
      output: {
        /**
         * Route-level chunks keep the screens separate, but React, the router
         * and a few form/i18n libraries are shared by every route and would
         * otherwise sit in the entry chunk above the 500 kB warning. Group
         * them by concern so the entry stays small and caches are stable.
         */
        manualChunks: (id) => {
          if (!id.includes('node_modules')) {
            return undefined
          }

          if (
            id.includes('/react/') ||
            id.includes('/react-dom/') ||
            id.includes('/react-router') ||
            id.includes('/scheduler/')
          ) {
            return 'react-vendor'
          }

          if (id.includes('@tanstack')) {
            return 'query-vendor'
          }

          if (id.includes('i18next')) {
            return 'i18n-vendor'
          }

          if (id.includes('radix')) {
            return 'radix-vendor'
          }

          if (id.includes('lucide')) {
            return 'icons-vendor'
          }

          if (id.includes('date-fns')) {
            return 'date-vendor'
          }

          if (
            id.includes('/zod/') ||
            id.includes('react-hook-form') ||
            id.includes('@hookform')
          ) {
            return 'form-vendor'
          }

          if (id.includes('axios')) {
            return 'axios-vendor'
          }

          return 'vendor'
        },
      },
    },
  },
  server: {
    host: '0.0.0.0',
    port: 5173,
    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      '/sanctum': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
    },
  },
})
