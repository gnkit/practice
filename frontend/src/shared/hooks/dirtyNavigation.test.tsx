import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { useState } from 'react'
import {
  createMemoryRouter,
  MemoryRouter,
  Outlet,
  RouterProvider,
  useNavigate,
} from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { DirtyNavigationProvider } from './dirtyNavigation'
import { useRegisterDirty } from './dirtyNavigationContext'

function Probe() {
  const [dirty, setDirty] = useState(true)
  useRegisterDirty(dirty, 'Unsaved changes will be lost.')
  const navigate = useNavigate()

  return (
    <div>
      <p>Текущая страница</p>
      <button type="button" onClick={() => setDirty(false)}>
        Сохранить
      </button>
      <button type="button" onClick={() => navigate('/other')}>
        Уйти
      </button>
    </div>
  )
}

function Root() {
  return (
    <DirtyNavigationProvider>
      <Outlet />
    </DirtyNavigationProvider>
  )
}

function renderWithRouter() {
  const router = createMemoryRouter(
    [
      {
        element: <Root />,
        children: [
          { path: '/', element: <Probe /> },
          { path: '/other', element: <p>Другая страница</p> },
        ],
      },
    ],
    { initialEntries: ['/'] },
  )

  return render(<RouterProvider router={router} />)
}

function FallbackProbe() {
  useRegisterDirty(true, 'Unsaved changes will be lost.')

  return <a href="/other">Уйти</a>
}

describe('dirty navigation', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('blocks navigation while dirty and stays on cancel', async () => {
    renderWithRouter()

    fireEvent.click(screen.getByRole('button', { name: 'Уйти' }))

    expect(await screen.findByText('Покинуть страницу?')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Отмена' }))

    await waitFor(() => expect(screen.queryByText('Покинуть страницу?')).not.toBeInTheDocument())
    expect(screen.getByText('Текущая страница')).toBeInTheDocument()
  })

  it('navigates after confirming leave', async () => {
    renderWithRouter()

    fireEvent.click(screen.getByRole('button', { name: 'Уйти' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Покинуть' }))

    await waitFor(() => expect(screen.getByText('Другая страница')).toBeInTheDocument())
  })

  it('does not block after the dirty state is saved away', async () => {
    renderWithRouter()

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))
    fireEvent.click(screen.getByRole('button', { name: 'Уйти' }))

    await waitFor(() => expect(screen.getByText('Другая страница')).toBeInTheDocument())
    expect(screen.queryByText('Покинуть страницу?')).not.toBeInTheDocument()
  })

  it('still warns on tab close while dirty under the provider', async () => {
    renderWithRouter()

    const blocked = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(blocked)
    expect(blocked.defaultPrevented).toBe(true)

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() => {
      const cleared = new Event('beforeunload', { cancelable: true })
      window.dispatchEvent(cleared)
      expect(cleared.defaultPrevented).toBe(false)
    })
  })

  it('falls back to the confirm guard without a provider', () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)

    render(
      <MemoryRouter>
        <FallbackProbe />
      </MemoryRouter>,
    )

    const proceeded = fireEvent.click(screen.getByText('Уйти'))

    expect(confirm).toHaveBeenCalledWith('Unsaved changes will be lost.')
    expect(proceeded).toBe(false)
  })
})
