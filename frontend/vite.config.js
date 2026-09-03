import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  base: '/csir/sensorsync/dist/',
  server: {
    proxy: {
      // Your real PHP backend lives at:
      //   C:\xampp\htdocs\lostdevs\backend\ctrl2\authentication.php
      // i.e. http://localhost/lostdevs/backend/ctrl2/authentication.php
      //
      // NOTE: the folder is "lostdevs" (with an S), not "lostdev".
      '/lostdevs': {
        target: 'http://localhost',
        changeOrigin: true,
        secure: false, // ignore self-signed/invalid SSL (harmless for http)
      }
    }
  }
})
