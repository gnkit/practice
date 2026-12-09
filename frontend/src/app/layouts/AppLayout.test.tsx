import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AppLayout } from './AppLayout'

const mocks = vi.hoisted(() => ({
  authKeys: ['auth', 'me'] as const,
  logout: vi.fn(),
  toastSuccess: vi.fn(),
  toastError: vi.fn(),
}))

vi.mock('@/features/auth/api/authApi', () => ({
  logout: mocks.logout,
}))

vi.mock('@/features/auth/model/useUser', () => ({
  authKeys: { me: mocks.authKeys },
  useUser: () => ({ user: null }),
}))

vi.mock('@/features/auth/ui/ActiveRoleSelect', () => ({
  ActiveRoleSelect: () => null,
}))

vi.mock('@/features/notifications/ui/NotificationBell', () => ({
  NotificationBell: () => null,
}))

vi.mock('./AppSidebar', () => ({
  AppSidebar: ({ onLogout }: { onLogout: () => void }) => (
    <button type="button" onClick={onLogout}>
      Logout
    </button>
  ),
}))

vi.mock('./MobileNav', () => ({
  MobileNav: () => null,
}))

vi.mock('sonner', () => ({
  toast: {
    success: mocks.toastSuccess,
    error: mocks.toastError,
  },
}))

function LocationProbe() {
  const location = useLocation()

  return <span data-testid="location">{location.pathname}</span>
}

function renderLayout(client: QueryClient) {
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={['/']}>
        <Routes>
          <Route element={<AppLayout />}>
            <Route index element={<div>page</div>} />
          </Route>
          <Route path="/login" element={<div>login</div>} />
        </Routes>
        <LocationProbe />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('AppLayout', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    window.localStorage.clear()
    mocks.logout.mockResolvedValue(undefined)
  })

  it('clears the previous account cache after logout', async () => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    client.setQueryData(['dashboard', 1, 'student'], { stale: true })
    client.setQueryData(mocks.authKeys, { id: 1, active_role: 'student' })
    window.localStorage.setItem('practice.active_role.1', 'student')
    window.localStorage.setItem('practice.active_role.2', 'teacher')
    window.localStorage.setItem('practice.active_role', 'legacy')

    renderLayout(client)

    fireEvent.click(screen.getByRole('button', { name: 'Logout' }))

    await waitFor(() => expect(mocks.logout).toHaveBeenCalledTimes(1))
    await waitFor(() => {
      expect(client.getQueryData(['dashboard', 1, 'student'])).toBeUndefined()
      expect(client.getQueryData(mocks.authKeys)).toBeNull()
      expect(screen.getByTestId('location')).toHaveTextContent('/login')
    })
    expect(window.localStorage.getItem('practice.active_role.1')).toBeNull()
    expect(window.localStorage.getItem('practice.active_role.2')).toBeNull()
    expect(window.localStorage.getItem('practice.active_role')).toBeNull()
    expect(mocks.toastSuccess).toHaveBeenCalled()
  })
})
