import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it } from 'vitest'
import { LoginPage } from './LoginPage'

function renderLoginPage() {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <LoginPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )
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

  it('links to the activation screen', () => {
    renderLoginPage()

    expect(screen.getByRole('link', { name: 'Активировать аккаунт' })).toHaveAttribute(
      'href',
      '/activate',
    )
  })
})
