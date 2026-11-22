import axios from 'axios'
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
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
  },
})

export async function initCsrf() {
  await axiosApi.get('/sanctum/csrf-cookie')
}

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
  (error: unknown) => {
    if (authErrorHandler && axios.isAxiosError(error)) {
      const url = error.config?.url ?? ''
      const isAuthEndpoint = url.includes('/auth/')

      if (!isAuthEndpoint && error.response?.status === 401) {
        authErrorHandler(toApiError(error))
      }
    }

    return Promise.reject(error)
  },
)
