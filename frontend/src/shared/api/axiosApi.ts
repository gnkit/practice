import axios from 'axios'
import { currentLocale } from '@/i18n'
import { toApiError, type ApiError } from '@/lib/api-error'

export type ApiResponse<T> = { data: T }

export interface PaginatedResponse<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export const axiosApi = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '',
  withCredentials: true,
  withXSRFToken: true,
  timeout: 30_000,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
  },
})

declare module 'axios' {
  export interface AxiosRequestConfig {
    /** Keep a 403 on this request local instead of redirecting to /forbidden. */
    skipAuthRedirect?: boolean | undefined | undefined
    /** Internal: the 419 interceptor retries a request only once. */
    _csrfRetried?: boolean | undefined
  }
}

export async function initCsrf() {
  await axiosApi.get('/sanctum/csrf-cookie')
}

// The locale can change at runtime, so the header is set per request.
axiosApi.interceptors.request.use((config) => {
  config.headers.set('Accept-Language', currentLocale())

  return config
})

type AuthErrorHandler = (error: ApiError) => void

let authErrorHandler: AuthErrorHandler | null = null

/**
 * Registers the single place that reacts to expired sessions and forced
 * password changes. Auth endpoints are excluded: the pages handle their own
 * error codes so the user sees a specific message instead of a redirect.
 */
export function setAuthErrorHandler(handler: AuthErrorHandler | null) {
  authErrorHandler = handler
}

axiosApi.interceptors.response.use(
  (response) => response,
  async (error: unknown) => {
    if (axios.isAxiosError(error)) {
      const url = error.config?.url ?? ''

      // CSRF cookie expired: refresh it once and replay the same request. A
      // second 419 is returned to the caller, so a broken cookie cannot loop.
      if (
        error.response?.status === 419 &&
        !error.config?._csrfRetried &&
        !url.includes('/sanctum/csrf-cookie') &&
        error.config
      ) {
        error.config._csrfRetried = true

        try {
          await initCsrf()

          return await axiosApi.request(error.config)
        } catch {
          return Promise.reject(error)
        }
      }

      if (authErrorHandler) {
        const isAuthEndpoint = url.includes('/auth/')
        const status = error.response?.status

        // 401 → login, 403 → /forbidden (or a more specific screen, decided by
        // the handler). Auth endpoints handle their own codes on the page; a
        // request may opt out of the 403 redirect to show a policy error inline
        // (093 bulk), but never out of the 401 session redirect.
        const isForbidden = status === 403

        if (
          !isAuthEndpoint &&
          (status === 401 || (isForbidden && !error.config?.skipAuthRedirect))
        ) {
          authErrorHandler(toApiError(error))
        }
      }
    }

    return Promise.reject(error)
  },
)
