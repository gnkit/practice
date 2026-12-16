import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import type { AuthUser } from '../api/authApi'
import { authKeys } from '../model/useUser'
import { LoginPage } from './LoginPage'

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
  login: vi.fn(),
}))

vi.mock('../api/authApi', () => ({
  login: mocks.login,
}))

function renderLoginPage(existingClient?: QueryClient) {
  const queryClient =
    existingClient ??
    new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })

  return {
    queryClient,
    ...render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter>
          <LoginPage />
        </MemoryRouter>
      </QueryClientProvider>,
    ),
  }
}

describe('LoginPage', () => {
  it('renders the IIN and password fields', () => {
    renderLoginPage()

    expect(screen.getByLabelText('ИИН')).toBeInTheDocument()
    expect(screen.getByLabelText('Пароль')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Войти' })).toBeInTheDocument()
  })

  it('rejects an IIN that is not twelve digits', async () => {
    renderLoginPage()

    fireEvent.change(screen.getByLabelText('ИИН'), { target: { value: '123' } })
    fireEvent.change(screen.getByLabelText('Пароль'), { target: { value: 'secret-password' } })
    fireEvent.click(screen.getByRole('button', { name: 'Войти' }))

    await waitFor(() => {
      expect(screen.getByText('ИИН состоит из 12 цифр')).toBeInTheDocument()
    })
  })

  it('clears the previous query cache after a successful login', async () => {
    const user = authUser({ id: 2, full_name: 'Новый пользователь' })
    mocks.login.mockResolvedValue(user)
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
    })
    client.setQueryData(['dashboard', 1, 'student'], { stale: true })

    const { queryClient } = renderLoginPage(client)

    fireEvent.change(screen.getByLabelText('ИИН'), {
      target: { value: '123456789012' },
    })
    fireEvent.change(screen.getByLabelText('Пароль'), {
      target: { value: 'secret-password' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Войти' }))

    await waitFor(() => expect(mocks.login).toHaveBeenCalledTimes(1))

    await waitFor(() => {
      expect(queryClient.getQueryData(['dashboard', 1, 'student'])).toBeUndefined()
      expect(queryClient.getQueryData(authKeys.me)).toEqual(user)
    })
  })

  it('does not render removed activation and reset links', () => {
    renderLoginPage()

    expect(screen.queryByRole('link', { name: 'Активировать аккаунт' })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Сбросить пароль по коду' })).not.toBeInTheDocument()
  })
})
