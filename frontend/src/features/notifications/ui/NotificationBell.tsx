import { Bell } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { useUser } from '@/features/auth/model/useUser'
import { Button } from '@/components/ui/button'
import { toApiError } from '@/lib/api-error'
import { cn } from '@/lib/utils'
import { useVisibilityRefetch } from '@/shared/hooks/useVisibilityRefetch'
import type { NotificationItem } from '../api/notificationsApi'
import { notificationKey, notificationRoleKey } from '../model/notificationText'
import { relativeTime } from '../model/relativeTime'
import {
  useMarkAllNotificationsRead,
  useMarkNotificationRead,
  useNotifications,
  useUnreadCount,
} from '../model/useNotifications'

export function NotificationBell() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { user } = useUser()
  const [open, setOpen] = useState(false)
  const [page, setPage] = useState(1)
  const panelRef = useRef<HTMLDivElement>(null)
  const bellRef = useRef<HTMLSpanElement>(null)

  const unread = useUnreadCount()
  const notifications = useNotifications({ page, enabled: open && user !== null })
  const markRead = useMarkNotificationRead()
  const markAll = useMarkAllNotificationsRead()

  const refetch = notifications.refetch
  useEffect(() => {
    if (open) void refetch()
  }, [open, refetch])

  // Polling pauses in a hidden tab; catch up as soon as it is visible again.
  useVisibilityRefetch(() => {
    void unread.refetch()

    if (open) {
      void refetch()
    }
  })

  useEffect(() => {
    if (!open) {
      return
    }

    const focusables = (): HTMLElement[] =>
      Array.from(
        panelRef.current?.querySelectorAll<HTMLElement>(
          'button:not([disabled]), a[href], input:not([disabled]), [tabindex]:not([tabindex="-1"])',
        ) ?? [],
      )

    // Move focus into the panel and keep Tab inside it until it closes.
    const focusTimer = window.setTimeout(() => focusables()[0]?.focus(), 0)

    const handleKey = (event: KeyboardEvent): void => {
      if (event.key === 'Escape') {
        setOpen(false)
        bellRef.current?.querySelector('button')?.focus()

        return
      }

      if (event.key !== 'Tab') {
        return
      }

      const elements = focusables()

      if (elements.length === 0) {
        return
      }

      const first = elements[0]!
      const last = elements[elements.length - 1]!

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
      }
    }

    const handlePointer = (event: MouseEvent): void => {
      const target = event.target as Node | null

      if (
        target !== null &&
        !panelRef.current?.contains(target) &&
        !bellRef.current?.contains(target)
      ) {
        setOpen(false)
      }
    }

    document.addEventListener('keydown', handleKey)
    document.addEventListener('mousedown', handlePointer)

    return () => {
      window.clearTimeout(focusTimer)
      document.removeEventListener('keydown', handleKey)
      document.removeEventListener('mousedown', handlePointer)
    }
  }, [open])

  if (user === null) {
    return null
  }

  const count = unread.data?.count ?? 0
  const items = notifications.data?.data ?? []
  const meta = notifications.data?.meta
  const pending = markRead.isPending || markAll.isPending

  const toggle = (): void => {
    if (!open) {
      setPage(1)
    }

    setOpen(!open)
  }

  const handleItem = async (item: NotificationItem): Promise<void> => {
    try {
      await markRead.mutateAsync(item.id)
    } catch (failure) {
      // The diary link stays useful; the unread flag will be retried by the
      // next poll, but the user still needs to know the read call failed.
      toast.error(toApiError(failure).message)
    } finally {
      setOpen(false)
      navigate(item.url)
    }
  }

  const handleMarkAll = async (): Promise<void> => {
    try {
      await markAll.mutateAsync()
    } catch (failure) {
      toast.error(toApiError(failure).message)
    }
  }

  return (
    <div className="relative">
      <span ref={bellRef} className="inline-flex">
        <Button
          variant="ghost"
          size="icon"
          aria-label={t('notifications.title')}
          aria-expanded={open}
          aria-haspopup="dialog"
          onClick={toggle}
        >
          <Bell className="size-5" />
          {count > 0 ? (
            <span
              className="absolute -right-0.5 -top-0.5 flex min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-white"
              aria-label={`${t('notifications.unread')}: ${count}`}
            >
              {count > 99 ? '99+' : count}
            </span>
          ) : null}
        </Button>
      </span>

      {open ? (
        <div
          ref={panelRef}
          role="dialog"
          aria-labelledby="notification-panel-title"
          className="absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-md border bg-background shadow-lg"
        >
          <div className="flex items-center justify-between border-b px-3 py-2">
            <p id="notification-panel-title" className="text-sm font-semibold">
              {t('notifications.title')}
            </p>
            <Button
              variant="ghost"
              size="sm"
              disabled={count === 0 || pending}
              onClick={() => void handleMarkAll()}
            >
              {t('notifications.markAll')}
            </Button>
          </div>

          {notifications.isError ? (
            <div className="space-y-2 px-3 py-6 text-center text-sm text-muted-foreground">
              <p>{t('common.loadListFailed')}</p>
              <Button variant="outline" size="sm" onClick={() => void notifications.refetch()}>
                {t('common.retry')}
              </Button>
            </div>
          ) : notifications.isPending ? (
            <p className="px-3 py-6 text-center text-sm text-muted-foreground">
              {t('common.loading')}
            </p>
          ) : items.length === 0 ? (
            <p className="px-3 py-6 text-center text-sm text-muted-foreground">
              {t('notifications.empty')}
            </p>
          ) : (
            <ul className="max-h-96 divide-y overflow-y-auto">
              {items.map((item) => {
                const responsibility = item.params.responsibility
                const params = { ...item.params }

                if (typeof responsibility === 'string') {
                  const roleKey = notificationRoleKey(responsibility)

                  if (roleKey !== null) {
                    params.responsibility = t(roleKey)
                  }
                }

                return (
                  <li key={item.id}>
                    <button
                      type="button"
                      data-unread={item.read_at === null ? 'true' : 'false'}
                      className={cn(
                        'flex w-full items-start gap-2 px-3 py-2 text-left text-sm transition-colors',
                        item.read_at === null
                          ? 'border-l-2 border-primary bg-primary/5 font-medium hover:bg-primary/10'
                          : 'border-l-2 border-transparent text-muted-foreground hover:bg-muted/40',
                      )}
                      disabled={pending}
                      onClick={() => void handleItem(item)}
                    >
                      <span
                        aria-hidden="true"
                        className={cn(
                          'mt-1.5 size-2 shrink-0 rounded-full',
                          item.read_at === null ? 'bg-primary' : 'bg-transparent',
                        )}
                      />
                      <span className="min-w-0 flex-1">
                        <span className="block">{t(notificationKey(item.key), params)}</span>
                        <span className="mt-1 flex items-center justify-between text-xs text-muted-foreground">
                          <span>{relativeTime(item.created_at)}</span>
                          <span>{t('notifications.openDiary')}</span>
                        </span>
                      </span>
                    </button>
                  </li>
                )
              })}
            </ul>
          )}

          {meta && meta.last_page > 1 ? (
            <div className="flex items-center justify-between border-t px-3 py-2 text-xs text-muted-foreground">
              <Button
                variant="ghost"
                size="sm"
                aria-label={t('common.back')}
                disabled={meta.current_page <= 1 || pending}
                onClick={() => setPage((value) => Math.max(1, value - 1))}
              >
                ‹
              </Button>
              <span>
                {t('common.page', {
                  current: meta.current_page,
                  last: meta.last_page,
                  total: meta.total,
                })}
              </span>
              <Button
                variant="ghost"
                size="sm"
                aria-label={t('common.next')}
                disabled={meta.current_page >= meta.last_page || pending}
                onClick={() => setPage((value) => value + 1)}
              >
                ›
              </Button>
            </div>
          ) : null}
        </div>
      ) : null}
    </div>
  )
}
