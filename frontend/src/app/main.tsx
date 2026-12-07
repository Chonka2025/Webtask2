import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router'
import { AuthProvider } from '../shared/lib/auth'
import { App } from './App'
import './index.css'

// Vite подставляет сюда base из vite.config.ts: '/app/'.
// Тот же префикс использует React Router, поэтому ссылки в приложении
// можно писать от корня SPA: /boards, /login.
const basename = import.meta.env.BASE_URL.replace(/\/$/, '')

createRoot(document.getElementById('app')!).render(
  <StrictMode>
    <BrowserRouter basename={basename}>
      <AuthProvider>
        <App />
      </AuthProvider>
    </BrowserRouter>
  </StrictMode>,
)
