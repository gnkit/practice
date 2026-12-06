import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, useLocation } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { authKeys } from '@/features/auth/model/useUser'
import { ApiError } from '@/lib/api-error'
import { AuthErrorBridge } from './AuthErrorBridge'

const mocks = vi.hoisted(() => {
  const state: { handler: ((error: unknown) => void) | null } = { handler: null }

  return {
    state,
    setAuthErrorHandler: vi.fn(
      (handler: ((error: unknown) => void) | null): void => {
        state.handler = handler
      },
    ),
  }
})

vi.mock('@/shared/api/axiosApi', () => ({
  setAuthErrorHandler: mocks.setAuthErrorHandler,
}))

function LocationProbe() {
  const location = useLocation()

  return <span data-testid="location">{location.pathname}</span>
}

function renderBridge(client: QueryClient) {
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={['/']}>
        <AuthErrorBridge />
        <LocationProbe />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('AuthErrorBridge', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.state.handler = null
  })

  it('clears the previous account cache when the session expires', async () => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    client.setQueryData(['dashboard', 1, 'student'], { stale: true })
    client.setQueryData(authKeys.me, { id: 1, active_role: 'student' })

    renderBridge(client)

    await waitFor(() => expect(mocks.state.handler).not.toBeNull())

    act(() => {
      mocks.state.handler?.(new ApiError('Session expired', 401))
    })

    await waitFor(() => {
      expect(client.getQueryData(['dashboard', 1, 'student'])).toBeUndefined()
      expect(client.getQueryData(authKeys.me)).toBeNull()
      expect(screen.getByTestId('location')).toHaveTextContent('/login')
    })
  })
})
