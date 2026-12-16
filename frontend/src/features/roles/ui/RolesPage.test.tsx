import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { fireEvent, render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { PermissionGroup, Role } from '../api/rolesApi'
import type * as UseRolesModule from '../model/useRoles'
import { RolesPage } from './RolesPage'

const mocks = vi.hoisted(() => ({
  roles: [] as Role[],
  groups: [] as PermissionGroup[],
  saveMatrix: vi.fn(),
  deleteRole: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, permissions: ['roles.view', 'roles.manage'] } }),
}))

vi.mock('../model/useRoles', async (importOriginal) => {
  const original = await importOriginal<typeof UseRolesModule>()

  return {
    ...original,
    useRoles: () => ({ roles: mocks.roles, isLoading: false, error: null, refetch: vi.fn() }),
    usePermissionCatalog: () => ({ groups: mocks.groups, isLoading: false }),
    useSaveMatrix: () => ({ mutateAsync: mocks.saveMatrix, isPending: false }),
    useDeleteRole: () => ({ mutateAsync: mocks.deleteRole, isPending: false }),
  }
})

const groups: PermissionGroup[] = [
  {
    key: 'diary',
    label: 'Дневники',
    permissions: [
      { name: 'diaries.view', label: 'Просмотр дневников' },
      { name: 'diaries.manage', label: 'Изменение дневников' },
    ],
  },
  {
    key: 'roles',
    label: 'Роли и права',
    permissions: [{ name: 'roles.manage', label: 'Изменение ролей' }],
  },
  {
    key: 'audit',
    label: 'Аудит',
    permissions: [{ name: 'audit.view', label: 'Просмотр журнала аудита' }],
  },
]

function roleFixture(overrides: Partial<Role> = {}): Role {
  return {
    id: 1,
    name: 'dean',
    label: 'Декан',
    is_system: true,
    users_count: 0,
    permissions: [],
    grantable_permissions: ['diaries.view', 'diaries.manage', 'orders.manage'],
    ...overrides,
  }
}

function renderMatrix(roles: Role[]) {
  mocks.roles = roles
  mocks.groups = groups

  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false }, mutations: { retry: false } },
  })

  return render(
    <QueryClientProvider client={queryClient}>
      <RolesPage />
    </QueryClientProvider>,
  )
}

describe('RolesPage matrix guardrails', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.roles = []
    mocks.groups = []
  })

  it('disables a permission that the role cannot receive', () => {
    const dean = roleFixture({ grantable_permissions: ['diaries.view', 'diaries.manage'] })

    renderMatrix([dean])

    const locked = screen.getByRole('checkbox', { name: 'Декан: Изменение ролей' })

    expect(locked).toBeDisabled()
    expect(locked).not.toBeChecked()
    expect(locked).toHaveAttribute('title', 'Недоступно для этой роли')
    expect(locked).toHaveAccessibleDescription('Недоступно для этой роли')
  })

  it('disables scoped writes for the teacher role', () => {
    const teacher = roleFixture({
      name: 'teacher',
      label: 'Преподаватель',
      grantable_permissions: ['diaries.view'],
    })

    renderMatrix([teacher])

    expect(
      screen.getByRole('checkbox', { name: 'Преподаватель: Изменение дневников' }),
    ).toBeDisabled()
    expect(
      screen.getByRole('checkbox', { name: 'Преподаватель: Просмотр дневников' }),
    ).toBeEnabled()
  })

  it('keeps the student column active only for diaries.view', () => {
    const student = roleFixture({
      name: 'student',
      label: 'Студент',
      permissions: ['diaries.view'],
      grantable_permissions: ['diaries.view'],
    })

    renderMatrix([student])

    expect(screen.getByRole('checkbox', { name: 'Студент: Просмотр дневников' })).toBeEnabled()
    expect(screen.getByRole('checkbox', { name: 'Студент: Изменение дневников' })).toBeDisabled()
    expect(screen.getByRole('checkbox', { name: 'Студент: Изменение ролей' })).toBeDisabled()
  })

  it('lets a legacy permission be removed but not re-added', () => {
    const dean = roleFixture({
      permissions: ['diaries.view', 'diaries.manage'],
      grantable_permissions: ['diaries.view'],
    })

    renderMatrix([dean])

    expect(
      screen.getByText(
        'У некоторых ролей есть права, запрещённые текущими правилами. Снимите их, чтобы привести матрицу в соответствие.',
      ),
    ).toBeInTheDocument()

    const legacy = screen.getByRole('checkbox', { name: 'Декан: Изменение дневников' })

    expect(legacy).toBeChecked()
    expect(legacy).toBeEnabled()
    expect(legacy).toHaveAttribute('title', 'Право недоступно по текущим правилам; снимите его')
    expect(legacy).toHaveAccessibleDescription('Право недоступно по текущим правилам; снимите его')

    fireEvent.click(legacy)

    expect(screen.getByRole('checkbox', { name: 'Декан: Изменение дневников' })).not.toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'Декан: Изменение дневников' })).toBeDisabled()
    expect(screen.getByText('Несохранённых изменений: 1')).toBeInTheDocument()
  })

  it('puts the admin column first and shows audit.view as admin-only', () => {
    const admin = roleFixture({
      id: 1,
      name: 'admin',
      label: 'Администратор',
      permissions: ['audit.view'],
      grantable_permissions: ['audit.view'],
    })
    const dean = roleFixture({
      id: 2,
      name: 'dean',
      label: 'Декан',
      grantable_permissions: ['diaries.view'],
    })

    renderMatrix([dean, admin])

    const headers = screen.getAllByRole('columnheader').map((header) => header.textContent ?? '')
    expect(headers[1]).toContain('Администратор')
    expect(headers[2]).toContain('Декан')

    const adminAudit = screen.getByRole('checkbox', {
      name: 'Администратор: Просмотр журнала аудита',
    })
    expect(adminAudit).toBeChecked()
    expect(adminAudit).toBeDisabled()

    const deanAudit = screen.getByRole('checkbox', {
      name: 'Декан: Просмотр журнала аудита',
    })
    expect(deanAudit).not.toBeChecked()
    expect(deanAudit).toBeDisabled()
    expect(deanAudit).toHaveAttribute('title', 'Недоступно для этой роли')
  })

  it('keeps the admin column fully disabled', () => {
    const admin = roleFixture({
      name: 'admin',
      label: 'Администратор',
      permissions: ['diaries.view'],
      grantable_permissions: ['diaries.view', 'diaries.manage', 'roles.manage'],
    })

    renderMatrix([admin])

    const editable = screen.getByRole('checkbox', { name: 'Администратор: Просмотр дневников' })

    expect(editable).toBeDisabled()
    expect(editable).toHaveAttribute('title', 'Права администратора фиксированы.')
    expect(editable).toHaveAccessibleDescription('Права администратора фиксированы.')
    expect(
      screen.getByRole('checkbox', { name: 'Администратор: Изменение дневников' }),
    ).toBeDisabled()
  })

  it('toggles an editable permission and records the change', () => {
    const dean = roleFixture()

    renderMatrix([dean])

    const editable = screen.getByRole('checkbox', { name: 'Декан: Просмотр дневников' })

    expect(editable).toBeEnabled()
    expect(editable).not.toBeChecked()
    expect(editable).toHaveAccessibleDescription('')

    fireEvent.click(editable)

    expect(screen.getByRole('checkbox', { name: 'Декан: Просмотр дневников' })).toBeChecked()
    expect(screen.getByText('Несохранённых изменений: 1')).toBeInTheDocument()
  })

  it('shows no legacy warning without legacy permissions', () => {
    renderMatrix([roleFixture()])

    expect(
      screen.queryByText(
        'У некоторых ролей есть права, запрещённые текущими правилами. Снимите их, чтобы привести матрицу в соответствие.',
      ),
    ).not.toBeInTheDocument()
    expect(
      screen.getByText(
        'Серые права недоступны для этой роли. Права, отмеченные как устаревшие, можно только снять.',
      ),
    ).toBeInTheDocument()
  })
})
