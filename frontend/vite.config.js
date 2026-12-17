import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// The proxy forwards /graphql to Laravel, so the API needs no CORS config.
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/graphql': 'http://localhost:8000',
    },
  },
})
