import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import type { ReactNode } from 'react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import { PermissionRoute } from '@/features/auth/components/AuthGate'
import { addDaysIso, isoDateInTimeZone } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import type * as RemoteSelectModule from '@/shared/ui/RemoteSelect'
import type { AuditLogEntry, AuditLogsQuery } from '../api/auditApi'
import { AUDIT_TIMEZONE } from '../model/auditFormat'
import { AuditLogPage } from './AuditLogPage'

const mocks = vi.hoisted(() => ({
  queries: [] as AuditLogsQuery[],
  result: {
    rows: [] as AuditLogEntry[],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    isLoading: false,
    error: null as { message: string } | null,
    refetch: () => {},
  },
  user: { permissions: ['audit.view'] } as { permissions: string[] } | null,
  getUser: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: mocks.user, isLoading: false }),
}))

vi.mock('@/features/users/api/usersApi', () => ({
  listUsers: vi.fn(),
  getUser: mocks.getUser,
}))

vi.mock('../model/useAuditLogs', () => ({
  useAuditLogs: (query: AuditLogsQuery) => {
    mocks.queries.push(query)

    return mocks.result
  },
}))

vi.mock('@/shared/ui/RemoteSelect', () => ({
  RemoteSelect: ({
    id,
    label,
    value,
    onChange,
    placeholder,
  }: RemoteSelectModule.RemoteSelectProps) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
        <option value="7">Иванов Иван</option>
      </select>
    </div>
  ),
}))

function entry(overrides: Partial<AuditLogEntry> = {}): AuditLogEntry {
  return {
    id: 1,
    created_at: '2026-12-16T09:00:00+05:00',
    action: 'order.approved',
    entity_type: 'App\\Models\\Order',
    entity_id: 42,
    user: { id: 1, full_name: 'Иванов Иван Иванович', email: 'admin@example.kz' },
    before: { status: 'draft' },
    after: { status: 'approved' },
    ip: '10.0.0.1',
    user_agent: 'Mozilla/5.0',
    request_id: 'req-1',
    ...overrides,
  }
}

function withClient(ui: ReactNode) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })

  return <QueryClientProvider client={queryClient}>{ui}</QueryClientProvider>
}

function renderPage(initialEntry = '/audit-logs') {
  return render(
    withClient(
      <MemoryRouter initialEntries={[initialEntry]}>
        <AuditLogPage />
      </MemoryRouter>,
    ),
  )
}

function lastQuery(): AuditLogsQuery {
  return mocks.queries[mocks.queries.length - 1] ?? {}
}

describe('AuditLogPage', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    mocks.queries = []
    mocks.user = { permissions: ['audit.view'] }
    mocks.getUser.mockResolvedValue({
      id: 7,
      full_name: 'Иванов Иван',
      iin: null,
    })
    mocks.result = {
      rows: [],
      meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      isLoading: false,
      error: null,
      refetch: () => {},
    }
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('renders events and requests the default last-seven-days range', () => {
    mocks.result.rows = [
      entry(),
      entry({
        id: 2,
        action: 'system.event',
        entity_type: 'system',
        entity_id: null,
        user: null,
        ip: null,
        before: { old: true },
        after: null,
        request_id: null,
      }),
    ]
    mocks.result.meta = { current_page: 1, last_page: 1, per_page: 20, total: 2 }

    renderPage()

    expect(screen.getByRole('heading', { name: 'Журнал аудита' })).toBeInTheDocument()
    expect(screen.getByText('order.approved')).toBeInTheDocument()
    expect(screen.getByText('Иванов Иван Иванович')).toBeInTheDocument()
    expect(screen.getByText('Система')).toBeInTheDocument()
    expect(screen.getByText('Order #42')).toBeInTheDocument()

    const query = lastQuery()
    const to = isoDateInTimeZone(AUDIT_TIMEZONE)
    const from = addDaysIso(to, -6)

    expect(query.page).toBe(1)
    expect(query.perPage).toBe(20)
    expect(query.filter?.date_from).toBe(from)
    expect(query.filter?.date_to).toBe(to)
  })

  it('paginates on the server and resets the page when a filter changes', async () => {
    mocks.result.rows = [entry()]
    mocks.result.meta = { current_page: 1, last_page: 3, per_page: 20, total: 45 }

    renderPage()

    fireEvent.click(screen.getByRole('button', { name: 'Вперёд' }))
    await waitFor(() => expect(lastQuery().page).toBe(2))

    fireEvent.change(screen.getByLabelText('ID сущности'), { target: { value: '42' } })
    await waitFor(() => {
      expect(lastQuery().page).toBe(1)
      expect(lastQuery().filter?.entity_id).toBe('42')
    })
  })

  it('sends action, entity type, user and request filters with the debounced action', async () => {
    renderPage()

    fireEvent.change(screen.getByLabelText('Действие'), { target: { value: 'order' } })
    await waitFor(() => expect(lastQuery().filter?.action).toBe('order'), { timeout: 2000 })

    fireEvent.change(screen.getByLabelText('Тип сущности'), {
      target: { value: 'App\\Models\\Order' },
    })
    await waitFor(() => expect(lastQuery().filter?.entity_type).toBe('App\\Models\\Order'))

    fireEvent.change(screen.getByLabelText('Пользователь'), { target: { value: '7' } })
    await waitFor(() => expect(lastQuery().filter?.user_id).toBe('7'))

    fireEvent.change(screen.getByLabelText('ID запроса'), { target: { value: 'req-1' } })
    await waitFor(() => expect(lastQuery().filter?.request_id).toBe('req-1'))
  })

  it('keeps custom dates from the URL and resets filters and page to defaults', async () => {
    renderPage(
      '/audit-logs?page=2&action=order&entity_type=App%5CModels%5COrder&date_from=2026-01-01&date_to=2026-01-31',
    )

    expect(lastQuery().page).toBe(2)
    expect(lastQuery().filter?.action).toBe('order')
    expect(lastQuery().filter?.entity_type).toBe('App\\Models\\Order')
    expect(lastQuery().filter?.date_from).toBe('2026-01-01')
    expect(lastQuery().filter?.date_to).toBe('2026-01-31')

    fireEvent.click(screen.getAllByRole('button', { name: 'Сбросить фильтры' })[0]!)

    const to = isoDateInTimeZone(AUDIT_TIMEZONE)
    const from = addDaysIso(to, -6)

    await waitFor(
      () => {
        expect(lastQuery().page).toBe(1)
        expect(lastQuery().filter?.entity_type).toBeUndefined()
        expect(lastQuery().filter?.action).toBeUndefined()
        expect(lastQuery().filter?.date_from).toBe(from)
        expect(lastQuery().filter?.date_to).toBe(to)
      },
      { timeout: 2000 },
    )
  })

  it('opens details with pretty before/after payloads and the system actor', () => {
    mocks.result.rows = [
      entry(),
      entry({
        id: 2,
        action: 'system.event',
        entity_type: 'system',
        entity_id: null,
        user: null,
        before: null,
        after: { ok: true },
        ip: null,
        user_agent: null,
        request_id: null,
      }),
    ]
    mocks.result.meta = { current_page: 1, last_page: 1, per_page: 20, total: 2 }

    renderPage()

    fireEvent.click(screen.getAllByRole('button', { name: 'Подробнее' })[0]!)

    const dialog = screen.getByRole('dialog')

    expect(within(dialog).getByRole('heading', { name: 'Событие аудита' })).toBeInTheDocument()
    expect(within(dialog).getByText('App\\Models\\Order')).toBeInTheDocument()
    expect(within(dialog).getByText('req-1')).toBeInTheDocument()
    expect(within(dialog).getByText('Mozilla/5.0')).toBeInTheDocument()
    expect(within(dialog).getByText(/"status": "draft"/)).toBeInTheDocument()
    expect(within(dialog).getByText(/"status": "approved"/)).toBeInTheDocument()

    fireEvent.click(within(dialog).getByRole('button', { name: 'Закрыть окно' }))
    fireEvent.click(screen.getAllByRole('button', { name: 'Подробнее' })[1]!)

    const systemDialog = screen.getByRole('dialog')

    expect(within(systemDialog).getByText('Система')).toBeInTheDocument()
    expect(within(systemDialog).getAllByText('—').length).toBeGreaterThan(0)
    expect(within(systemDialog).getByText(/"ok": true/)).toBeInTheDocument()
  })

  it('shows loading, error with retry and empty states', () => {
    mocks.result.isLoading = true
    const { rerender } = renderPage()

    expect(screen.getByRole('status')).toBeInTheDocument()

    const refetch = vi.fn()
    mocks.result.isLoading = false
    mocks.result.error = { message: 'Сбой' }
    mocks.result.refetch = refetch

    rerender(
      withClient(
        <MemoryRouter initialEntries={['/audit-logs']}>
          <AuditLogPage />
        </MemoryRouter>,
      ),
    )

    expect(screen.getByText('Сбой')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }))
    expect(refetch).toHaveBeenCalled()

    mocks.result.error = null
    rerender(
      withClient(
        <MemoryRouter initialEntries={['/audit-logs']}>
          <AuditLogPage />
        </MemoryRouter>,
      ),
    )

    expect(screen.getByText('Событий нет')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Сбросить фильтры' })).toBeInTheDocument()
  })

  it('denies the route without audit.view and allows it with the permission', () => {
    mocks.user = { permissions: ['diaries.view'] }

    const routes = (
      <Routes>
        <Route
          path="/audit-logs"
          element={
            <PermissionRoute permission={PERMISSIONS.auditView}>
              <AuditLogPage />
            </PermissionRoute>
          }
        />
        <Route path="/forbidden" element={<div>forbidden</div>} />
      </Routes>
    )

    const { unmount } = render(
      withClient(<MemoryRouter initialEntries={['/audit-logs']}>{routes}</MemoryRouter>),
    )

    expect(screen.getByText('forbidden')).toBeInTheDocument()
    unmount()

    mocks.user = { permissions: ['audit.view'] }

    render(withClient(<MemoryRouter initialEntries={['/audit-logs']}>{routes}</MemoryRouter>))

    expect(screen.getByRole('heading', { name: 'Журнал аудита' })).toBeInTheDocument()
  })
})
