import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import i18n, { DEFAULT_LOCALE } from '@/i18n'
import type { AuthUser } from '@/features/auth/api/authApi'
import { addDaysIso, formatIsoDate } from '@/lib/dates'
import type { DashboardData } from '../api/dashboardApi'
import { DashboardPage } from './DashboardPage'

const mocks = vi.hoisted(() => ({
  user: null as AuthUser | null,
  useDashboard: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: mocks.user }),
}))

vi.mock('../model/useDashboard', () => ({
  useDashboard: (userId: number | null | undefined, role: string | null | undefined) =>
    mocks.useDashboard(userId, role),
}))

function user(role: string, permissions: string[]): AuthUser {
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
    roles: [role],
    role_labels: {},
    active_role: role,
    active_role_label: null,
    permissions,
  }
}

function todayIso(): string {
  const now = new Date()
  const pad = (value: number) => String(value).padStart(2, '0')

  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}

const studentDeadline = addDaysIso(todayIso(), 2)

const studentData: DashboardData = {
  role: 'student',
  family: 'student',
  card: {
    weeks_total: 12,
    weeks_checked: 1,
    weeks_submitted: 2,
    weeks_draft: 9,
    progress_percent: 8,
    next_deadline: studentDeadline,
    comments: 3,
    final_grade: 88,
    diaries: 2,
  },
}

const adminData: DashboardData = {
  role: 'admin',
  family: 'admin',
  card: {
    users: 12,
    orders: 5,
    diaries: 9,
    overdue_weeks: 2,
  },
}

const externalData: DashboardData = {
  role: 'external_reviewer',
  family: 'external',
  card: {
    students: 5,
    diaries: 7,
    weeks_without_confirmation: 2,
    weeks_without_grade: 3,
    diaries_without_grade: 1,
  },
}

const staffData: DashboardData = {
  role: 'department_head',
  family: 'staff',
  card: {
    students: 4,
    orders: 2,
    diaries: 3,
    overdue_weeks: 1,
    weeks_checked: 5,
    weeks_total: 10,
    progress_percent: 50,
  },
}

function dashboardResult(
  data: DashboardData | undefined,
  overrides: Partial<{
    isLoading: boolean
    isFetching: boolean
    updatedAt: number
    error: { message: string } | null
    refetch: () => void
  }> = {},
) {
  return {
    data,
    isLoading: false,
    isFetching: false,
    updatedAt: Date.now(),
    error: null,
    refetch: vi.fn(),
    ...overrides,
  }
}

function renderPage() {
  return render(
    <MemoryRouter>
      <DashboardPage />
    </MemoryRouter>,
  )
}

describe('DashboardPage', () => {
  beforeEach(async () => {
    vi.clearAllMocks()
    await i18n.changeLanguage(DEFAULT_LOCALE)
  })

  it('renders the student progress with a fraction, deadline, comments and final grade', () => {
    mocks.user = user('student', ['diaries.view'])
    const refetch = vi.fn()
    mocks.useDashboard.mockReturnValue(
      dashboardResult(studentData, {
        updatedAt: Date.now() - 2 * 60_000,
        refetch,
      }),
    )

    renderPage()

    expect(screen.getByText('Здравствуйте, Иванов Иван')).toBeInTheDocument()
    expect(screen.getByText(/Активная роль/)).toHaveTextContent('Студент')
    expect(screen.getByText('8%')).toBeInTheDocument()
    expect(screen.getByText('1 / 12 недель')).toBeInTheDocument()
    expect(screen.getByText('Ближайший срок')).toBeInTheDocument()
    expect(screen.getByText(formatIsoDate(studentDeadline))).toBeInTheDocument()
    expect(screen.getByText('Комментарии проверяющих')).toBeInTheDocument()
    expect(screen.getByText('Итоговая оценка')).toBeInTheDocument()
    expect(screen.getByText('88')).toBeInTheDocument()
    expect(screen.getByText(/Обновлено 2 мин назад/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Дневники' })).toHaveAttribute('href', '/diaries')
    expect(mocks.useDashboard).toHaveBeenCalledWith(1, 'student')

    fireEvent.click(screen.getByRole('button', { name: 'Обновить' }))
    expect(refetch).toHaveBeenCalled()
  })

  it('refetches when the tab becomes visible or focused', () => {
    mocks.user = user('student', ['diaries.view'])
    const refetch = vi.fn()
    mocks.useDashboard.mockReturnValue(dashboardResult(studentData, { refetch }))

    renderPage()

    document.dispatchEvent(new Event('visibilitychange'))
    window.dispatchEvent(new Event('focus'))

    expect(refetch).toHaveBeenCalledTimes(1)
  })

  it('shows <1% when at least one week is checked but the rounded percentage is zero', () => {
    mocks.user = user('student', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(
      dashboardResult({
        role: 'student',
        family: 'student',
        card: {
          weeks_total: 300,
          weeks_checked: 1,
          weeks_submitted: 0,
          weeks_draft: 299,
          progress_percent: 0,
          next_deadline: null,
          comments: 0,
          final_grade: null,
          diaries: 1,
        },
      }),
    )

    renderPage()

    expect(screen.getByText('<1%')).toBeInTheDocument()
    expect(screen.getByText('1 / 300 недель')).toBeInTheDocument()
    expect(screen.getAllByText('—').length).toBeGreaterThan(0)
  })

  it('renders admin counters and only admin links', () => {
    mocks.user = user('admin', [
      'users.view',
      'orders.view',
      'reports.view',
      'diaries.view',
    ])
    mocks.useDashboard.mockReturnValue(dashboardResult(adminData))

    renderPage()

    expect(screen.getAllByText('Пользователи').length).toBeGreaterThan(0)
    expect(screen.getByText('12')).toBeInTheDocument()
    expect(screen.getByText('Просроченные недели')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Пользователи' })).toHaveAttribute('href', '/users')
    expect(screen.getByRole('link', { name: 'Приказы' })).toHaveAttribute('href', '/orders')
    expect(screen.getByRole('link', { name: 'Отчёты' })).toHaveAttribute(
      'href',
      '/reports/performance',
    )
    expect(screen.queryByRole('link', { name: 'Дневники' })).not.toBeInTheDocument()
  })

  it('renders the staff card with progress and role links', () => {
    mocks.user = user('department_head', [
      'diaries.view',
      'orders.view',
      'users.view',
      'reports.view',
    ])
    mocks.useDashboard.mockReturnValue(dashboardResult(staffData))

    renderPage()

    expect(screen.getByText('Моя область')).toBeInTheDocument()
    expect(screen.getByText('50%')).toBeInTheDocument()
    expect(screen.getByText('5 / 10 недель')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Дневники' })).toHaveAttribute('href', '/diaries')
    expect(screen.getByRole('link', { name: 'Приказы' })).toHaveAttribute('href', '/orders')
    expect(screen.getByRole('link', { name: 'Пользователи' })).toHaveAttribute('href', '/users')
    expect(screen.getByRole('link', { name: 'Отчёты' })).toHaveAttribute(
      'href',
      '/reports/performance',
    )
    expect(mocks.useDashboard).toHaveBeenCalledWith(1, 'department_head')
  })

  it('renders external weeks without a grade and a confirmation warning', () => {
    mocks.user = user('external_reviewer', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(dashboardResult(externalData))

    renderPage()

    expect(screen.getByText('Недели без оценки')).toBeInTheDocument()
    expect(screen.getByText('3')).toBeInTheDocument()
    expect(screen.getByText('Без подтверждения школы: 2 нед.')).toBeInTheDocument()
    expect(screen.queryByText('Дневники без оценки')).not.toBeInTheDocument()
  })

  it('hides the confirmation warning when nothing is missing', () => {
    mocks.user = user('external_reviewer', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(
      dashboardResult({
        role: 'external_reviewer',
        family: 'external',
        card: {
          students: 5,
          diaries: 7,
          weeks_without_confirmation: 0,
          weeks_without_grade: 3,
          diaries_without_grade: 1,
        },
      }),
    )

    renderPage()

    expect(screen.getByText('Недели без оценки')).toBeInTheDocument()
    expect(screen.queryByText(/Без подтверждения школы/)).not.toBeInTheDocument()
  })

  it('shows the no-active-role prompt without requesting a card', () => {
    mocks.user = { ...user('student', ['diaries.view']), active_role: null }
    mocks.useDashboard.mockReturnValue(dashboardResult(undefined))

    renderPage()

    expect(screen.getByText('Роль не выбрана')).toBeInTheDocument()
    expect(screen.getByText('Выберите активную роль, чтобы увидеть карточку рабочего стола.'))
      .toBeInTheDocument()
    expect(screen.queryByText('Моя практика')).not.toBeInTheDocument()
    expect(mocks.useDashboard).toHaveBeenCalledWith(1, null)
  })

  it('shows a skeleton, an error with retry, and an empty hint', () => {
    mocks.user = user('student', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(
      dashboardResult(undefined, { isLoading: true }),
    )

    const { rerender } = renderPage()

    expect(screen.getByText('Загрузка данных рабочего стола…')).toBeInTheDocument()

    const refetch = vi.fn()
    mocks.useDashboard.mockReturnValue(
      dashboardResult(undefined, { error: { message: 'Сбой' }, refetch }),
    )

    rerender(
      <MemoryRouter>
        <DashboardPage />
      </MemoryRouter>,
    )

    expect(screen.getByText('Не удалось загрузить рабочий стол')).toBeInTheDocument()
    expect(screen.getByText('Сбой')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }))
    expect(refetch).toHaveBeenCalled()

    mocks.useDashboard.mockReturnValue(
      dashboardResult({
        role: 'student',
        family: 'student',
        card: {
          weeks_total: 0,
          weeks_checked: 0,
          weeks_submitted: 0,
          weeks_draft: 0,
          progress_percent: 0,
          next_deadline: null,
          comments: 0,
          final_grade: null,
          diaries: 0,
        },
      }),
    )

    rerender(
      <MemoryRouter>
        <DashboardPage />
      </MemoryRouter>,
    )

    expect(screen.getByText('Пока нет данных для отображения.')).toBeInTheDocument()
    expect(screen.getByText('Прогресс')).toBeInTheDocument()
  })

  it('keeps the last successful card when a refresh fails', () => {
    mocks.user = user('student', ['diaries.view'])
    const refetch = vi.fn()
    mocks.useDashboard.mockReturnValue(
      dashboardResult(studentData, { refetch }),
    )

    const { rerender } = renderPage()

    expect(screen.getByText('Моя практика')).toBeInTheDocument()
    expect(screen.getByText('1 / 12 недель')).toBeInTheDocument()

    mocks.useDashboard.mockReturnValue(
      dashboardResult(studentData, { error: { message: 'Сбой' }, refetch }),
    )

    rerender(
      <MemoryRouter>
        <DashboardPage />
      </MemoryRouter>,
    )

    expect(screen.getByText('Не удалось загрузить рабочий стол')).toBeInTheDocument()
    expect(screen.getByText('Моя практика')).toBeInTheDocument()
    expect(screen.getByText('1 / 12 недель')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }))
    expect(refetch).toHaveBeenCalled()
  })

  it('does not show the empty note when only the teacher average grade is present', () => {
    mocks.user = user('teacher', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(
      dashboardResult({
        role: 'teacher',
        family: 'staff',
        card: {
          weeks_to_check: 0,
          students_without_reports: 0,
          average_grade: 88,
          diaries: 0,
        },
      }),
    )

    renderPage()

    expect(screen.getByText('Средний балл')).toBeInTheDocument()
    expect(screen.getByText('88')).toBeInTheDocument()
    expect(screen.queryByText('Пока нет данных для отображения.')).not.toBeInTheDocument()
  })

  it('requests the new card after the active role changes', () => {
    mocks.user = user('student', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(dashboardResult(studentData))

    const { rerender } = renderPage()

    mocks.user = user('teacher', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(
      dashboardResult({
        role: 'teacher',
        family: 'staff',
        card: {
          weeks_to_check: 2,
          students_without_reports: 1,
          average_grade: 88,
          diaries: 3,
        },
      }),
    )

    rerender(
      <MemoryRouter>
        <DashboardPage />
      </MemoryRouter>,
    )

    expect(mocks.useDashboard).toHaveBeenLastCalledWith(1, 'teacher')
    expect(screen.getByText('Недели на проверке')).toBeInTheDocument()
    expect(screen.getByText('Студенты без отчётов')).toBeInTheDocument()
    expect(screen.getByText('Средний балл')).toBeInTheDocument()
    expect(screen.queryByText('Дневники', { selector: 'p' })).not.toBeInTheDocument()
  })

  it('renders labels in the selected locale', async () => {
    mocks.user = user('student', ['diaries.view'])
    mocks.useDashboard.mockReturnValue(dashboardResult(studentData))

    await i18n.changeLanguage('en')
    renderPage()

    expect(screen.getByText('Hello, Иванов Иван')).toBeInTheDocument()
    expect(screen.getByText('Progress')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Diaries' })).toBeInTheDocument()
  })
})
