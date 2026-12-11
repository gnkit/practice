import { AxiosError, type AxiosAdapter } from 'axios'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import type { ApiError } from '@/lib/api-error'
import { axiosApi, setAuthErrorHandler } from './axiosApi'

describe('axiosApi Accept-Language', () => {
  const originalAdapter = axiosApi.defaults.adapter
  const sent: string[] = []

  beforeEach(async () => {
    sent.length = 0
    await i18n.changeLanguage(DEFAULT_LOCALE)
    axiosApi.defaults.adapter = async (config) => {
      sent.push(String(config.headers.get('Accept-Language')))

      return { data: {}, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('sends the current locale on every request', async () => {
    await axiosApi.get('/test')

    await i18n.changeLanguage('kk')
    await axiosApi.get('/test')

    await i18n.changeLanguage('en')
    await axiosApi.get('/test')

    expect(sent).toEqual(['ru', 'kk', 'en'])
  })

  it('sends russian when the active locale is unsupported', async () => {
    await i18n.changeLanguage('kz')
    await axiosApi.get('/test')

    expect(sent).toEqual(['ru'])
  })
})

describe('axiosApi auth error bridge', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let handled: ApiError[] = []

  const errorAdapter =
    (status: number): AxiosAdapter =>
    async (config) => {
      throw new AxiosError('Request failed', AxiosError.ERR_BAD_REQUEST, config, undefined, {
        data: { message: 'Request failed' },
        status,
        statusText: 'Error',
        headers: {},
        config,
      })
    }

  beforeEach(() => {
    handled = []
    setAuthErrorHandler((error) => handled.push(error))
  })

  afterEach(() => {
    setAuthErrorHandler(null)
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('routes a 403 to the global handler by default', async () => {
    axiosApi.defaults.adapter = errorAdapter(403)

    await expect(axiosApi.get('/api/v1/test')).rejects.toBeInstanceOf(AxiosError)

    expect(handled).toHaveLength(1)
    expect(handled[0]!.status).toBe(403)
  })

  it('keeps a 403 local when the request opts out', async () => {
    axiosApi.defaults.adapter = errorAdapter(403)

    await expect(axiosApi.get('/api/v1/test', { skipAuthRedirect: true })).rejects.toBeInstanceOf(
      AxiosError,
    )

    expect(handled).toHaveLength(0)
  })

  it('still routes a 401 to the global handler when the request opts out', async () => {
    axiosApi.defaults.adapter = errorAdapter(401)

    await expect(axiosApi.get('/api/v1/test', { skipAuthRedirect: true })).rejects.toBeInstanceOf(
      AxiosError,
    )

    expect(handled).toHaveLength(1)
    expect(handled[0]!.status).toBe(401)
  })

  it('retries a 419 once after refreshing the CSRF cookie', async () => {
    let attempts = 0
    let csrfCalls = 0

    axiosApi.defaults.adapter = async (config) => {
      if (String(config.url).includes('/sanctum/csrf-cookie')) {
        csrfCalls++

        return { data: {}, status: 204, statusText: 'No Content', headers: {}, config }
      }

      attempts++

      if (attempts === 1) {
        throw new AxiosError('CSRF token mismatch', AxiosError.ERR_BAD_REQUEST, config, undefined, {
          data: { message: 'CSRF token mismatch' },
          status: 419,
          statusText: 'Page Expired',
          headers: {},
          config,
        })
      }

      return { data: { ok: true }, status: 200, statusText: 'OK', headers: {}, config }
    }

    const response = await axiosApi.get('/api/v1/test')

    expect(csrfCalls).toBe(1)
    expect(attempts).toBe(2)
    expect(response.data).toEqual({ ok: true })
  })
})

describe('axiosApi timeout', () => {
  it('uses a 30 second request timeout', () => {
    expect(axiosApi.defaults.timeout).toBe(30_000)
  })
})
