import { AxiosError } from 'axios'
import { describe, expect, it } from 'vitest'
import { toApiError } from './api-error'

describe('toApiError', () => {
  it('keeps the Retry-After seconds from a 429 response', () => {
    const error = new AxiosError(
      'Too many requests',
      AxiosError.ERR_BAD_REQUEST,
      undefined,
      undefined,
      {
        data: { message: 'Too many requests' },
        status: 429,
        statusText: 'Too Many Requests',
        headers: { 'retry-after': '42' },
        config: {} as never,
      },
    )

    const apiError = toApiError(error)

    expect(apiError.status).toBe(429)
    expect(apiError.retryAfter).toBe(42)
  })

  it('maps a 413 to the upload message', () => {
    const error = new AxiosError(
      'Payload too large',
      AxiosError.ERR_BAD_REQUEST,
      undefined,
      undefined,
      {
        data: {},
        status: 413,
        statusText: 'Payload Too Large',
        headers: {},
        config: {} as never,
      },
    )

    expect(toApiError(error).message).toBe('Файл слишком большой для отправки.')
  })
})
