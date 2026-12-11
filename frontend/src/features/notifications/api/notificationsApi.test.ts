import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { axiosApi } from '@/shared/api/axiosApi'
import {
  fetchUnreadCount,
  listNotifications,
  markAllNotificationsRead,
  markNotificationRead,
} from './notificationsApi'
import { NOTIFICATIONS_POLL_MS, notificationsPollInterval } from '../model/useNotifications'

interface CapturedCall {
  method?: string | undefined
  url?: string | undefined
  params?: Record<string, unknown> | undefined
}

describe('notifications API', () => {
  const originalAdapter = axiosApi.defaults.adapter
  let calls: CapturedCall[] = []

  beforeEach(() => {
    calls = []
    axiosApi.defaults.adapter = async (config) => {
      calls.push({ method: config.method, url: config.url, params: config.params })

      return { data: { data: {} }, status: 200, statusText: 'OK', headers: {}, config }
    }
  })

  afterEach(() => {
    axiosApi.defaults.adapter = originalAdapter!
  })

  it('lists own notifications with the unread filter and pagination', async () => {
    await listNotifications({ unread: true, page: 2, perPage: 10 })

    expect(calls[0]!).toMatchObject({
      method: 'get',
      url: '/api/v1/notifications',
      params: { filter: 'unread', page: 2, per_page: 10 },
    })
  })

  it('defaults to all notifications on page one', async () => {
    await listNotifications()

    expect(calls[0]!.params).toEqual({ filter: 'all', page: 1, per_page: 20 })
  })

  it('reads the unread count', async () => {
    await fetchUnreadCount()

    expect(calls[0]!).toMatchObject({ method: 'get', url: '/api/v1/notifications/unread-count' })
  })

  it('marks one notification as read with an escaped id', async () => {
    await markNotificationRead('uuid-1')

    expect(calls[0]!).toMatchObject({
      method: 'post',
      url: '/api/v1/notifications/uuid-1/read',
    })
  })

  it('marks all notifications as read', async () => {
    await markAllNotificationsRead()

    expect(calls[0]!).toMatchObject({ method: 'post', url: '/api/v1/notifications/read-all' })
  })

  it('pauses polling while the tab is hidden', () => {
    Object.defineProperty(document, 'hidden', { configurable: true, value: false })
    expect(notificationsPollInterval()).toBe(NOTIFICATIONS_POLL_MS)

    Object.defineProperty(document, 'hidden', { configurable: true, value: true })
    expect(notificationsPollInterval()).toBe(false)

    Object.defineProperty(document, 'hidden', { configurable: true, value: false })
  })
})
