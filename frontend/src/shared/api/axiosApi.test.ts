import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import { axiosApi } from './axiosApi'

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
    axiosApi.defaults.adapter = originalAdapter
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
