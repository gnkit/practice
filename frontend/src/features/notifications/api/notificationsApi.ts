import { axiosApi } from '@/shared/api/axiosApi'

export interface NotificationItem {
  id: string
  key: string
  params: Record<string, string | number>
  url: string
  read_at: string | null
  created_at: string | null
}

export interface NotificationList {
  data: NotificationItem[]
  meta: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    unread: number
  }
}

export interface UnreadCount {
  count: number
}

export interface ListNotificationsParams {
  unread?: boolean | undefined
  page?: number | undefined
  perPage?: number | undefined
}

export async function listNotifications({
  unread = false,
  page = 1,
  perPage = 20,
}: ListNotificationsParams = {}): Promise<NotificationList> {
  const { data } = await axiosApi.get<NotificationList>('/api/v1/notifications', {
    params: { filter: unread ? 'unread' : 'all', page, per_page: perPage },
    skipAuthRedirect: true,
  })

  return data
}

export async function fetchUnreadCount(): Promise<UnreadCount> {
  const { data } = await axiosApi.get<{ data: UnreadCount }>('/api/v1/notifications/unread-count', {
    skipAuthRedirect: true,
  })

  return data.data
}

export async function markNotificationRead(id: string): Promise<NotificationItem> {
  const { data } = await axiosApi.post<{ data: NotificationItem }>(
    `/api/v1/notifications/${encodeURIComponent(id)}/read`,
  )

  return data.data
}

export async function markAllNotificationsRead(): Promise<UnreadCount> {
  const { data } = await axiosApi.post<{ data: UnreadCount }>('/api/v1/notifications/read-all')

  return data.data
}
