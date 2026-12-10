import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { Toaster } from 'sonner'
import App from './App'
import { invalidateOnLocaleChange } from './i18n'
import { toApiError } from './lib/api-error'
import './index.css'

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      // Retry only transient failures; 4xx answers would fail again.
      retry: (failureCount, error) => {
        const status = toApiError(error).status

        return failureCount < 2 && (status === 0 || status >= 500)
      },
      retryDelay: (attempt) => Math.min(1000 * 2 ** attempt, 4000),
      refetchOnWindowFocus: false,
    },
  },
})

invalidateOnLocaleChange(queryClient)

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <App />
        <Toaster position="top-right" richColors />
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
)
