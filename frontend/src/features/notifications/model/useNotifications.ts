import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useUser } from '@/features/auth/model/useUser'
import {
  fetchUnreadCount,
  listNotifications,
  markAllNotificationsRead,
  markNotificationRead,
  type NotificationItem,
  type NotificationList,
  type UnreadCount,
} from '../api/notificationsApi'

/** Polling interval for the bell and its list (ТЗ §9.2 B allows 30–60s). */
export const NOTIFICATIONS_POLL_MS = 60_000

/** Do not poll while the tab is hidden; focus/visibility refetch catches up. */
export function notificationsPollInterval(): number | false {
  return typeof document !== 'undefined' && document.hidden ? false : NOTIFICATIONS_POLL_MS
}

/**
 * Notification data is account-specific. The user id is part of every key, so
 * a logout/login in the same browser (without a full reload) cannot reuse the
 * previous account's list or badge. A `['notifications']` prefix still
 * invalidates every account's entries, which is what mutations need.
 */
export const notificationKeys = {
  all: (userId: number | string | null | undefined) =>
    ['notifications', userId ?? 'guest'] as const,
  lists: (userId: number | string | null | undefined) =>
    [...notificationKeys.all(userId), 'list'] as const,
  list: (userId: number | string | null | undefined, unread: boolean, page: number) =>
    [...notificationKeys.lists(userId), { unread, page }] as const,
  unreadCount: (userId: number | string | null | undefined) =>
    [...notificationKeys.all(userId), 'unread-count'] as const,
}

export interface UseNotificationsParams {
  unread?: boolean | undefined
  page?: number | undefined
  enabled?: boolean | undefined | undefined
}

export function useNotifications({
  unread = false,
  page = 1,
  enabled = true,
}: UseNotificationsParams = {}) {
  const { user } = useUser()

  return useQuery({
    queryKey: notificationKeys.list(user?.id, unread, page),
    queryFn: () => listNotifications({ unread, page }),
    enabled: enabled && user !== null,
    refetchInterval: notificationsPollInterval,
    refetchIntervalInBackground: false,
  })
}

export function useUnreadCount() {
  const { user } = useUser()

  return useQuery({
    queryKey: notificationKeys.unreadCount(user?.id),
    queryFn: fetchUnreadCount,
    enabled: user !== null,
    refetchInterval: notificationsPollInterval,
    refetchIntervalInBackground: false,
  })
}

export function useMarkNotificationRead() {
  const queryClient = useQueryClient()
  const { user } = useUser()

  return useMutation({
    mutationFn: (id: string) => markNotificationRead(id),
    onSuccess: (notification: NotificationItem, id: string) => {
      let wasUnread = false

      for (const [, list] of queryClient.getQueriesData<NotificationList>({
        queryKey: notificationKeys.lists(user?.id),
      })) {
        if (list?.data.some((item) => item.id === id && item.read_at === null)) {
          wasUnread = true
        }
      }

      queryClient.setQueriesData<NotificationList>(
        { queryKey: notificationKeys.lists(user?.id) },
        (old) =>
          old
            ? {
                ...old,
                data: old.data.map((item) => (item.id === id ? notification : item)),
                meta: {
                  ...old.meta,
                  unread: Math.max(0, old.meta.unread - (wasUnread ? 1 : 0)),
                },
              }
            : old,
      )

      if (wasUnread) {
        queryClient.setQueryData<UnreadCount>(notificationKeys.unreadCount(user?.id), (old) =>
          old ? { count: Math.max(0, old.count - 1) } : old,
        )
      }
    },
  })
}

export function useMarkAllNotificationsRead() {
  const queryClient = useQueryClient()
  const { user } = useUser()

  return useMutation({
    mutationFn: markAllNotificationsRead,
    onSuccess: (result: UnreadCount) => {
      queryClient.setQueryData<UnreadCount>(notificationKeys.unreadCount(user?.id), result)
      queryClient.setQueriesData<NotificationList>(
        { queryKey: notificationKeys.lists(user?.id) },
        (old) =>
          old
            ? {
                ...old,
                data: old.data.map((item) => ({
                  ...item,
                  read_at: item.read_at ?? new Date().toISOString(),
                })),
                meta: { ...old.meta, unread: result.count },
              }
            : old,
      )
    },
  })
}
