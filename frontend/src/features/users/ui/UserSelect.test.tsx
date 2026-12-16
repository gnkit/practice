import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import type { ComponentProps } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { AdminUser } from '../api/usersApi'
import { UserSelect } from './UserSelect'

const mocks = vi.hoisted(() => ({
  listUsers: vi.fn(),
  getUser: vi.fn(),
}))

vi.mock('../api/usersApi', () => ({
  listUsers: mocks.listUsers,
  getUser: mocks.getUser,
}))

function user(id: number, fullName: string, iin: string | null): AdminUser {
  return {
    id,
    iin,
    last_name: null,
    first_name: null,
    middle_name: null,
    full_name: fullName,
    email: null,
    status: 'active',
    must_change_password: false,
    course: null,
    created_at: null,
    roles: ['external_reviewer'],
  }
}

function result(rows: AdminUser[]) {
  return {
    data: rows,
    meta: {
      current_page: 1,
      last_page: 1,
      per_page: 20,
      total: rows.length,
    },
  }
}

function renderSelect(props: Partial<ComponentProps<typeof UserSelect>> = {}) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  const onChange = vi.fn()

  render(
    <QueryClientProvider client={queryClient}>
      <UserSelect
        id="reviewer"
        label="Пользователь"
        value=""
        onChange={onChange}
        placeholder="Выберите"
        role="external_reviewer"
        {...props}
      />
    </QueryClientProvider>,
  )

  return { onChange }
}

describe('UserSelect', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.listUsers.mockResolvedValue(result([]))
    mocks.getUser.mockResolvedValue(user(7, 'Иван Иванов', '123456789012'))
  })

  it('renders the label and searches the server with the role', async () => {
    mocks.listUsers.mockResolvedValue(result([user(7, 'Иван Иванов', '123456789012')]))

    renderSelect()

    await waitFor(() =>
      expect(mocks.listUsers).toHaveBeenCalledWith({
        perPage: 20,
        q: undefined,
        role: 'external_reviewer',
      }),
    )

    expect(
      await screen.findByRole('option', { name: 'Иван Иванов · 123456789012' }),
    ).toBeInTheDocument()
  })

  it('passes the placement filter to the server when provided', async () => {
    renderSelect({ role: 'department_head', filter: { department_id: 33 } })

    await waitFor(() =>
      expect(mocks.listUsers).toHaveBeenCalledWith({
        perPage: 20,
        q: undefined,
        role: 'department_head',
        filter: { department_id: 33 },
      }),
    )
  })

  it('debounces the query by name or IIN', async () => {
    renderSelect()

    await waitFor(() => expect(mocks.listUsers).toHaveBeenCalled())
    mocks.listUsers.mockClear()

    fireEvent.change(screen.getByPlaceholderText('Поиск…'), {
      target: { value: 'Иван' },
    })

    expect(mocks.listUsers).not.toHaveBeenCalled()

    await waitFor(
      () =>
        expect(mocks.listUsers).toHaveBeenCalledWith({
          perPage: 20,
          q: 'Иван',
          role: 'external_reviewer',
        }),
      { timeout: 1500 },
    )
  })

  it('calls onChange and keeps the selected label', async () => {
    mocks.listUsers.mockResolvedValue(result([user(7, 'Иван Иванов', '123456789012')]))

    const { onChange } = renderSelect()

    const select = screen.getByLabelText('Пользователь')
    await within(select).findByRole('option', {
      name: 'Иван Иванов · 123456789012',
    })

    fireEvent.change(select, { target: { value: '7' } })

    expect(onChange).toHaveBeenCalledWith('7', 'Иван Иванов · 123456789012')
  })

  it('omits the IIN separator when the user has no IIN', async () => {
    mocks.listUsers.mockResolvedValue(result([user(7, 'Иван Иванов', null)]))

    renderSelect({ role: 'student' })

    expect(await screen.findByRole('option', { name: 'Иван Иванов' })).toBeInTheDocument()
    expect(mocks.listUsers).toHaveBeenCalledWith({
      perPage: 20,
      q: undefined,
      role: 'student',
    })
  })

  it('resolves the selected label when the value comes from URL state', async () => {
    mocks.listUsers.mockResolvedValue(result([]))

    renderSelect({ value: '7', resolveSelectedLabel: true })

    expect(
      await screen.findByRole('option', { name: 'Иван Иванов · 123456789012' }),
    ).toBeInTheDocument()
    expect(mocks.getUser).toHaveBeenCalledWith(7)
  })
})
