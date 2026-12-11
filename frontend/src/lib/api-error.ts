import axios from 'axios'
import i18n from '@/i18n'

export interface ApiErrorBody {
  message?: string | undefined
  code?: string | undefined
  errors?: Record<string, string[]> | undefined
  [key: string]: unknown
}

export class ApiError extends Error {
  readonly status: number
  readonly code?: string | undefined
  readonly errors?: Record<string, string[]> | undefined
  readonly body?: ApiErrorBody | undefined
  readonly retryAfter?: number | undefined

  constructor(
    message: string,
    status: number,
    code?: string | undefined,
    errors?: Record<string, string[]> | undefined,
    body?: ApiErrorBody | undefined,
    retryAfter?: number | undefined,
  ) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.errors = errors
    this.body = body
    this.retryAfter = retryAfter
  }
}

const networkMessage = () => i18n.t('errors.network')
const defaultMessage = () => i18n.t('errors.requestFailed')
const sessionExpiredMessage = () => i18n.t('errors.sessionExpired')

export function toApiError(error: unknown): ApiError {
  if (error instanceof ApiError) {
    return error
  }

  if (axios.isAxiosError<ApiErrorBody>(error)) {
    const status = error.response?.status ?? 0
    const body = error.response?.data
    const retryAfterHeader = error.response?.headers?.['retry-after']
    const retryAfter = retryAfterHeader === undefined ? undefined : Number(retryAfterHeader)
    const message =
      body?.message ??
      (status === 0
        ? networkMessage()
        : status === 413
          ? i18n.t('errors.uploadTooLarge')
          : status === 419
            ? sessionExpiredMessage()
            : defaultMessage())

    return new ApiError(
      message,
      status,
      body?.code,
      body?.errors,
      body,
      Number.isFinite(retryAfter) ? retryAfter : undefined,
    )
  }

  if (error instanceof Error) {
    return new ApiError(error.message, 0)
  }

  return new ApiError(defaultMessage(), 0)
}
