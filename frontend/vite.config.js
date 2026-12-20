import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  server: {
    proxy: Object.fromEntries(
      ['/api', '/sanctum', '/auth', '/docs'].map(path => [path, 'http://localhost:8000']),
    ),
  },
})
