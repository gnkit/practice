import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { ReactNode } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  notificationKeys,
  useNotifications,
  useUnreadCount,
} from './useNotifications'

const mocks = vi.hoisted(() => ({
  user: null as { id: number } | null,
  fetchUnreadCount: vi.fn(),
  listNotifications: vi.fn(),
  markNotificationRead: vi.fn(),
  markAllNotificationsRead: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: mocks.user }),
}))

vi.mock('../api/notificationsApi', () => ({
  fetchUnreadCount: mocks.fetchUnreadCount,
  listNotifications: mocks.listNotifications,
  markNotificationRead: mocks.markNotificationRead,
  markAllNotificationsRead: mocks.markAllNotificationsRead,
}))

function wrapper(client: QueryClient) {
  return function Wrapper({ children }: { children: ReactNode }) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>
  }
}

describe('notification cache keys', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.user = { id: 1 }
    mocks.fetchUnreadCount.mockResolvedValue({ count: 3 })
    mocks.listNotifications.mockResolvedValue({
      data: [],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 0, unread: 3 },
    })
  })

  it('includes the user id in list and unread-count keys', () => {
    expect(notificationKeys.all(1)).toEqual(['notifications', 1])
    expect(notificationKeys.lists(1)).toEqual(['notifications', 1, 'list'])
    expect(notificationKeys.list(1, true, 2)).toEqual([
      'notifications',
      1,
      'list',
      { unread: true, page: 2 },
    ])
    expect(notificationKeys.unreadCount(1)).toEqual(['notifications', 1, 'unread-count'])
    expect(notificationKeys.unreadCount(2)).not.toEqual(
      notificationKeys.unreadCount(1),
    )
  })

  it('caches the unread count per user', async () => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    const { rerender } = renderHook(() => useUnreadCount(), {
      wrapper: wrapper(client),
    })

    await waitFor(() =>
      expect(client.getQueryData(notificationKeys.unreadCount(1))).toEqual({ count: 3 }),
    )

    mocks.user = { id: 2 }
    rerender()

    await waitFor(() => expect(mocks.fetchUnreadCount).toHaveBeenCalledTimes(2))
    expect(client.getQueryData(notificationKeys.unreadCount(2))).toEqual({ count: 3 })
    expect(client.getQueryData(notificationKeys.unreadCount(1))).toEqual({ count: 3 })
  })

  it('keys the notification list by user and does not request it for a guest', async () => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    renderHook(() => useNotifications({ page: 2 }), { wrapper: wrapper(client) })

    await waitFor(() => expect(mocks.listNotifications).toHaveBeenCalledTimes(1))
    expect(client.getQueryData(notificationKeys.list(1, false, 2))).toBeDefined()

    mocks.user = null
    renderHook(() => useNotifications(), { wrapper: wrapper(client) })

    await Promise.resolve()
    expect(mocks.listNotifications).toHaveBeenCalledTimes(1)
  })
})
