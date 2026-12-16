import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { AuthUser } from '../api/authApi'
import { readStoredActiveRole, storeActiveRole } from '../model/activeRoleStorage'
import { ActiveRoleSelect } from './ActiveRoleSelect'

const mocks = vi.hoisted(() => ({
  user: null as AuthUser | null,
  switchActiveRole: vi.fn(),
}))

vi.mock('../api/authApi', () => ({
  switchActiveRole: mocks.switchActiveRole,
}))

vi.mock('../model/useUser', () => ({
  authKeys: { me: ['auth', 'me'] as const },
  useUser: () => ({ user: mocks.user }),
}))

vi.mock('sonner', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
}))

function user(overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 1,
    iin: '990000000009',
    last_name: 'Иванов',
    first_name: 'Иван',
    middle_name: null,
    full_name: 'Иванов Иван',
    email: null,
    status: 'active',
    auth_provider: 'local',
    must_change_password: false,
    course: null,
    roles: ['teacher', 'department_head'],
    role_labels: { teacher: 'Преподаватель', department_head: 'Заведующий кафедрой' },
    active_role: 'teacher',
    active_role_label: 'Преподаватель',
    active_role_scope: 'placement',
    permissions: [],
    ...overrides,
  }
}

function renderSelect() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })

  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <ActiveRoleSelect />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('ActiveRoleSelect', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    window.localStorage.clear()
  })

  it('restores only the current user remembered role', async () => {
    mocks.user = user()
    storeActiveRole(2, 'department_head')

    renderSelect()

    await Promise.resolve()
    expect(mocks.switchActiveRole).not.toHaveBeenCalled()
  })

  it('switches to the current user remembered role after login', async () => {
    mocks.user = user({ active_role: 'teacher' })
    storeActiveRole(1, 'department_head')

    renderSelect()

    await waitFor(() => expect(mocks.switchActiveRole.mock.calls[0]?.[0]).toBe('department_head'))
  })

  it('drops an unassigned remembered role instead of calling the API', async () => {
    mocks.user = user({ roles: ['teacher', 'department_head'], active_role: 'teacher' })
    storeActiveRole(1, 'student')

    renderSelect()

    await waitFor(() => expect(readStoredActiveRole(1)).toBeNull())
    expect(mocks.switchActiveRole).not.toHaveBeenCalled()
  })

  it('clears a remembered role when the user has only one role', async () => {
    mocks.user = user({ roles: ['teacher'], active_role: 'teacher' })
    storeActiveRole(1, 'teacher')

    renderSelect()

    await waitFor(() => expect(readStoredActiveRole(1)).toBeNull())
    expect(mocks.switchActiveRole).not.toHaveBeenCalled()
  })

  it('stores the switched role under the current user id', async () => {
    mocks.user = user({ active_role: 'teacher' })
    mocks.switchActiveRole.mockResolvedValue(user({ active_role: 'department_head' }))

    renderSelect()

    fireEvent.change(screen.getByLabelText('Активная роль'), {
      target: { value: 'department_head' },
    })

    await waitFor(() => expect(mocks.switchActiveRole.mock.calls[0]?.[0]).toBe('department_head'))
    await waitFor(() => expect(readStoredActiveRole(1)).toBe('department_head'))
    expect(window.localStorage.getItem('practice.active_role')).toBeNull()
    expect(readStoredActiveRole(2)).toBeNull()
  })
})
