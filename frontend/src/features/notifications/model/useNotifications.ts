import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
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

export const notificationKeys = {
  all: ['notifications'] as const,
  lists: () => [...notificationKeys.all, 'list'] as const,
  list: (unread: boolean, page: number) =>
    [...notificationKeys.lists(), { unread, page }] as const,
  unreadCount: () => [...notificationKeys.all, 'unread-count'] as const,
}

export interface UseNotificationsParams {
  unread?: boolean
  page?: number
  enabled?: boolean
}

export function useNotifications({
  unread = false,
  page = 1,
  enabled = true,
}: UseNotificationsParams = {}) {
  return useQuery({
    queryKey: notificationKeys.list(unread, page),
    queryFn: () => listNotifications({ unread, page }),
    enabled,
    refetchInterval: notificationsPollInterval,
    refetchIntervalInBackground: false,
  })
}

export function useUnreadCount() {
  return useQuery({
    queryKey: notificationKeys.unreadCount(),
    queryFn: fetchUnreadCount,
    refetchInterval: notificationsPollInterval,
    refetchIntervalInBackground: false,
  })
}

export function useMarkNotificationRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => markNotificationRead(id),
    onSuccess: (notification: NotificationItem, id: string) => {
      let wasUnread = false

      for (const [, list] of queryClient.getQueriesData<NotificationList>({
        queryKey: notificationKeys.lists(),
      })) {
        if (list?.data.some((item) => item.id === id && item.read_at === null)) {
          wasUnread = true
        }
      }

      queryClient.setQueriesData<NotificationList>(
        { queryKey: notificationKeys.lists() },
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
        queryClient.setQueryData<UnreadCount>(notificationKeys.unreadCount(), (old) =>
          old ? { count: Math.max(0, old.count - 1) } : old,
        )
      }
    },
  })
}

export function useMarkAllNotificationsRead() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: markAllNotificationsRead,
    onSuccess: (result: UnreadCount) => {
      queryClient.setQueryData<UnreadCount>(notificationKeys.unreadCount(), result)
      queryClient.setQueriesData<NotificationList>(
        { queryKey: notificationKeys.lists() },
        (old) =>
          old
            ? {
                ...old,
                data: old.data.map((item) => ({ ...item, read_at: item.read_at ?? new Date().toISOString() })),
                meta: { ...old.meta, unread: result.count },
              }
            : old,
      )
    },
  })
}
