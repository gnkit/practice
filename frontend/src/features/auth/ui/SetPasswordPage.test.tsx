import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { AuthUser } from '../api/authApi'
import { SetPasswordPage } from './SetPasswordPage'

function authUser(overrides: Partial<AuthUser> = {}): AuthUser {
  return {
    id: 1,
    iin: '990000000001',
    last_name: 'Иванов',
    first_name: 'Иван',
    middle_name: null,
    full_name: 'Иванов Иван',
    email: null,
    status: 'active',
    auth_provider: 'local',
    must_change_password: false,
    course: null,
    roles: ['student'],
    role_labels: { student: 'Студент' },
    active_role: 'student',
    active_role_label: 'Студент',
    active_role_scope: 'placement',
    permissions: [],
    ...overrides,
  }
}

const mocks = vi.hoisted(() => ({
  setPasswordByToken: vi.fn(),
}))

vi.mock('../api/authApi', () => ({
  setPasswordByToken: mocks.setPasswordByToken,
}))

function renderPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <SetPasswordPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('SetPasswordPage', () => {
  afterEach(() => {
    window.location.hash = ''
    mocks.setPasswordByToken.mockReset()
  })

  it('reads the token from the url fragment and clears it after success', async () => {
    window.location.hash = '#one-time-token'
    mocks.setPasswordByToken.mockResolvedValue(authUser())

    renderPage()

    fireEvent.change(screen.getByLabelText('Пароль'), {
      target: { value: 'Autumn-Practice-2026' },
    })
    fireEvent.change(screen.getByLabelText('Повторите пароль'), {
      target: { value: 'Autumn-Practice-2026' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Установить пароль' }))

    await waitFor(() =>
      expect(mocks.setPasswordByToken).toHaveBeenCalledWith({
        token: 'one-time-token',
        password: 'Autumn-Practice-2026',
        password_confirmation: 'Autumn-Practice-2026',
      }),
    )

    await waitFor(() => expect(window.location.hash).toBe(''))
  })

  it('rejects a link without a fragment token', () => {
    renderPage()

    expect(screen.getByText('В ссылке нет токена.')).toBeInTheDocument()
  })
})
