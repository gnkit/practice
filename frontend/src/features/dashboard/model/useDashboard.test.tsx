import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { ReactNode } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { DashboardData } from '../api/dashboardApi'
import { dashboardKeys, useDashboard } from './useDashboard'

const mocks = vi.hoisted(() => ({
  getDashboard: vi.fn(),
}))

vi.mock('../api/dashboardApi', () => ({
  getDashboard: mocks.getDashboard,
}))

const studentData: DashboardData = {
  role: 'student',
  family: 'student',
  card: {
    weeks_total: 4,
    weeks_checked: 2,
    weeks_submitted: 1,
    weeks_draft: 1,
    progress_percent: 50,
    next_deadline: '2026-12-14',
    comments: 1,
    final_grade: null,
    diaries: 1,
  },
}

const teacherData: DashboardData = {
  role: 'teacher',
  family: 'staff',
  card: {
    weeks_to_check: 2,
    students_without_reports: 1,
    average_grade: 88,
    diaries: 3,
  },
}

const otherStudentData: DashboardData = {
  role: 'student',
  family: 'student',
  card: {
    weeks_total: 2,
    weeks_checked: 2,
    weeks_submitted: 0,
    weeks_draft: 0,
    progress_percent: 100,
    next_deadline: null,
    comments: 0,
    final_grade: 91,
    diaries: 1,
  },
}

function wrapper(client: QueryClient) {
  return function Wrapper({ children }: { children: ReactNode }) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>
  }
}

describe('useDashboard', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('fetches a role-specific card and refetches after an active-role switch', async () => {
    mocks.getDashboard.mockResolvedValueOnce(studentData).mockResolvedValueOnce(teacherData)
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })

    const { result, rerender } = renderHook(
      ({ userId, role }: { userId: number; role: string }) => useDashboard(userId, role),
      { wrapper: wrapper(client), initialProps: { userId: 1, role: 'student' } },
    )

    await waitFor(() => expect(result.current.data).toEqual(studentData))
    expect(mocks.getDashboard).toHaveBeenCalledTimes(1)
    expect(result.current.updatedAt).toBeGreaterThan(0)
    expect(client.getQueryData(dashboardKeys.card(1, 'student'))).toEqual(studentData)

    rerender({ userId: 1, role: 'teacher' })

    await waitFor(() => expect(result.current.data).toEqual(teacherData))
    expect(mocks.getDashboard).toHaveBeenCalledTimes(2)
    expect(client.getQueryData(dashboardKeys.card(1, 'teacher'))).toEqual(teacherData)
  })

  it('does not reuse another user card with the same role', async () => {
    mocks.getDashboard
      .mockResolvedValueOnce(studentData)
      .mockResolvedValueOnce(otherStudentData)
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })

    const { result, rerender } = renderHook(
      ({ userId }: { userId: number }) => useDashboard(userId, 'student'),
      { wrapper: wrapper(client), initialProps: { userId: 1 } },
    )

    await waitFor(() => expect(result.current.data).toEqual(studentData))
    expect(mocks.getDashboard).toHaveBeenCalledTimes(1)

    rerender({ userId: 2 })

    await waitFor(() => expect(result.current.data).toEqual(otherStudentData))
    expect(mocks.getDashboard).toHaveBeenCalledTimes(2)
    expect(client.getQueryData(dashboardKeys.card(2, 'student'))).toEqual(otherStudentData)
  })

  it('does not request a card without an active role or user id', async () => {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })

    renderHook(() => useDashboard(1, null), { wrapper: wrapper(client) })
    renderHook(() => useDashboard(null, 'student'), { wrapper: wrapper(client) })

    await Promise.resolve()

    expect(mocks.getDashboard).not.toHaveBeenCalled()
  })
})
