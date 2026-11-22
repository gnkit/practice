import axios from 'axios'

export interface ApiErrorBody {
  message?: string
  code?: string
  errors?: Record<string, string[]>
  [key: string]: unknown
}

export class ApiError extends Error {
  readonly status: number
  readonly code?: string
  readonly errors?: Record<string, string[]>
  readonly body?: ApiErrorBody

  constructor(
    message: string,
    status: number,
    code?: string,
    errors?: Record<string, string[]>,
    body?: ApiErrorBody,
  ) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.errors = errors
    this.body = body
  }
}

const NETWORK_MESSAGE = 'Нет связи с сервером. Проверьте подключение.'
const DEFAULT_MESSAGE = 'Не удалось выполнить запрос.'

export function toApiError(error: unknown): ApiError {
  if (error instanceof ApiError) {
    return error
  }

  if (axios.isAxiosError<ApiErrorBody>(error)) {
    const status = error.response?.status ?? 0
    const body = error.response?.data
    const message =
      body?.message ??
      (status === 0
        ? NETWORK_MESSAGE
        : status === 419
          ? 'Сессия истекла. Обновите страницу и войдите снова.'
          : DEFAULT_MESSAGE)

    return new ApiError(message, status, body?.code, body?.errors, body)
  }

  if (error instanceof Error) {
    return new ApiError(error.message, 0)
  }

  return new ApiError(DEFAULT_MESSAGE, 0)
}
