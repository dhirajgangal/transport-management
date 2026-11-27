import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router'
import { ApiRequestError } from '@/api/errors'
import { ErrorBoundary } from '@/app/ErrorBoundary'
import { router } from '@/app/router'
import { ThemeSync } from '@/app/ThemeSync'
import '@/i18n'
import '@/styles/app.css'
import '@fontsource/inter/400.css'
import '@fontsource/inter/600.css'
import '@fontsource/noto-sans-devanagari/400.css'
import '@fontsource/noto-sans-gujarati/400.css'

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: (count, error) => {
        if (error instanceof ApiRequestError && [401, 403, 419, 422].includes(error.status)) return false
        return count < 1
      },
    },
    mutations: { retry: false },
  },
})

const root = document.getElementById('root')
if (!root) throw new Error('Root element missing')

createRoot(root).render(
  <StrictMode>
    <ErrorBoundary>
      <QueryClientProvider client={queryClient}>
        <ThemeSync />
        <RouterProvider router={router} />
      </QueryClientProvider>
    </ErrorBoundary>
  </StrictMode>,
)
