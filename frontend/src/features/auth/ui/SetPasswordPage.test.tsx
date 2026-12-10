import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import type { AuthUser } from '../api/authApi'
import { SetPasswordPage } from './SetPasswordPage'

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
    mocks.setPasswordByToken.mockResolvedValue({ id: 1 } as AuthUser)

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
