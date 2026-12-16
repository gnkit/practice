import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import type * as NotificationsModel from '../model/useNotifications'
import type { NotificationItem } from '../api/notificationsApi'
import { NotificationBell } from './NotificationBell'

const mocks = vi.hoisted(() => ({
  markRead: vi.fn(),
  markAll: vi.fn(),
  refetch: vi.fn(),
  unrefetch: vi.fn(),
  useNotifications: vi.fn(),
  notificationsError: false,
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, full_name: 'Студент' } }),
}))

function item(overrides: Partial<NotificationItem> = {}): NotificationItem {
  return {
    id: 'n-1',
    key: 'notifications.weekChecked',
    params: { student: 'Иванов Иван', week: 2, diary_id: 7 },
    url: '/diaries/7',
    read_at: null,
    created_at: '2026-12-05T10:00:00Z',
    ...overrides,
  }
}

vi.mock('../model/useNotifications', async (importOriginal) => {
  const original = await importOriginal<typeof NotificationsModel>()

  return {
    ...original,
    useUnreadCount: () => ({ data: { count: 2 }, isPending: false, refetch: mocks.unrefetch }),
    useNotifications: (params: { page?: number }) => {
      mocks.useNotifications(params)

      return {
        data: {
          data: [
            item(),
            item({
              id: 'n-2',
              key: 'notifications.slaOverdue',
              params: { responsibility: 'school', week: 3, diary_id: 7 },
              read_at: '2026-12-04T10:00:00Z',
            }),
            item({
              id: 'n-3',
              key: 'notifications.unknownEvent',
              params: {},
              read_at: '2026-12-03T10:00:00Z',
            }),
          ],
          meta: {
            current_page: 1,
            last_page: 2,
            per_page: 20,
            total: 21,
            unread: 2,
          },
        },
        isPending: false,
        isError: mocks.notificationsError,
        refetch: mocks.refetch,
      }
    },
    useMarkNotificationRead: () => ({ mutateAsync: mocks.markRead, isPending: false }),
    useMarkAllNotificationsRead: () => ({ mutateAsync: mocks.markAll, isPending: false }),
  }
})

function renderBell() {
  return render(
    <MemoryRouter initialEntries={['/']}>
      <Routes>
        <Route path="/" element={<NotificationBell />} />
        <Route path="/diaries/7" element={<p>Diary page</p>} />
      </Routes>
    </MemoryRouter>,
  )
}

describe('NotificationBell', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    mocks.notificationsError = false
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('shows the unread badge and refreshes the list when opened', () => {
    renderBell()

    expect(screen.getByRole('button', { name: 'Уведомления' })).toBeInTheDocument()
    expect(screen.getByText('2')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))

    expect(screen.getByRole('dialog', { name: 'Уведомления' })).toBeInTheDocument()
    expect(mocks.refetch).toHaveBeenCalled()
  })

  it('catches up on visibility and focus while it stays closed', () => {
    renderBell()

    document.dispatchEvent(new Event('visibilitychange'))
    window.dispatchEvent(new Event('focus'))

    expect(mocks.unrefetch).toHaveBeenCalledTimes(1)
    expect(mocks.refetch).not.toHaveBeenCalled()
  })

  it('translates event keys, SLA roles and unknown keys', () => {
    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))

    expect(screen.getByText('Неделя 2 проверена')).toBeInTheDocument()
    expect(screen.getByText('Организация: срок по неделе 3 просрочен')).toBeInTheDocument()
    expect(screen.getByText('Новое уведомление по практике')).toBeInTheDocument()
    expect(screen.getAllByText('Открыть дневник')).toHaveLength(3)
  })

  it('makes unread rows visually distinct from read rows', () => {
    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))

    const unread = screen.getByText('Неделя 2 проверена').closest('button')
    const read = screen.getByText('Организация: срок по неделе 3 просрочен').closest('button')

    expect(unread).toHaveAttribute('data-unread', 'true')
    expect(unread).toHaveClass('font-medium')
    expect(read).toHaveAttribute('data-unread', 'false')
    expect(read).not.toHaveClass('font-medium')
  })

  it('marks an item read and navigates to its diary', async () => {
    mocks.markRead.mockResolvedValue({})

    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))
    fireEvent.click(screen.getByText('Неделя 2 проверена'))

    await waitFor(() => expect(mocks.markRead).toHaveBeenCalledWith('n-1'))
    expect(await screen.findByText('Diary page')).toBeInTheDocument()
  })

  it('marks everything read', () => {
    mocks.markAll.mockResolvedValue({ count: 0 })

    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))
    fireEvent.click(screen.getByRole('button', { name: 'Прочитать все' }))

    expect(mocks.markAll).toHaveBeenCalled()
  })

  it('pages through the notification list', () => {
    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))

    fireEvent.click(screen.getByRole('button', { name: 'Вперёд' }))

    expect(mocks.useNotifications).toHaveBeenLastCalledWith({ page: 2, enabled: true })
  })

  it('closes on Escape and returns focus to the bell', () => {
    renderBell()
    const bell = screen.getByRole('button', { name: 'Уведомления' })
    fireEvent.click(bell)

    fireEvent.keyDown(document, { key: 'Escape' })

    expect(screen.queryByRole('dialog', { name: 'Уведомления' })).not.toBeInTheDocument()
    expect(bell).toHaveFocus()
  })

  it('closes when clicking outside the panel', () => {
    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))

    fireEvent.mouseDown(document.body)

    expect(screen.queryByRole('dialog', { name: 'Уведомления' })).not.toBeInTheDocument()
  })

  it('shows an error with retry instead of an empty list', () => {
    mocks.notificationsError = true

    renderBell()
    fireEvent.click(screen.getByRole('button', { name: 'Уведомления' }))

    expect(screen.getByText('Не удалось загрузить список')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }))

    expect(mocks.refetch).toHaveBeenCalled()
  })
})
