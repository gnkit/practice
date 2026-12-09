import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  useAddDiaryReviewer,
  useBulkCreate,
  useBulkOpenSubmission,
  useCheckWeek,
  useCloseWeekSubmission,
  useConfirmSchoolWeek,
  useCorrectDiaryPeriod,
  useCreateResource,
  useDeleteDiaryReviewer,
  useDeleteResource,
  useDeleteWeekReport,
  useOpenWeekSubmission,
  usePublishDiary,
  useRegradeReviewer,
  useRemoveSchoolConfirmation,
  useReturnWeek,
  useSubmitWeek,
  useUpdateResource,
  useUpdateReviewerGrade,
  useUpdateWeekComment,
  useUploadWeekReport,
} from './useOrders'

const mocks = vi.hoisted(() => ({
  add: vi.fn(),
  remove: vi.fn(),
  publish: vi.fn(),
  correct: vi.fn(),
  confirmSchool: vi.fn(),
  removeSchool: vi.fn(),
  check: vi.fn(),
  returnWeek: vi.fn(),
  submit: vi.fn(),
  comment: vi.fn(),
  grade: vi.fn(),
  regrade: vi.fn(),
  uploadReport: vi.fn(),
  deleteReport: vi.fn(),
  openSubmission: vi.fn(),
  bulkOpenSubmission: vi.fn(),
  closeSubmission: vi.fn(),
  bulkCreate: vi.fn(),
  create: vi.fn(),
  update: vi.fn(),
  removeResource: vi.fn(),
}))

vi.mock('../api/ordersApi', async () => {
  const original = await vi.importActual<Record<string, unknown>>('../api/ordersApi')

  return {
    ...original,
    addDiaryReviewer: mocks.add,
    deleteDiaryReviewer: mocks.remove,
    publishDiary: mocks.publish,
    correctDiaryPeriod: mocks.correct,
    confirmSchoolWeek: mocks.confirmSchool,
    removeSchoolConfirmation: mocks.removeSchool,
    checkWeek: mocks.check,
    returnWeek: mocks.returnWeek,
    submitWeek: mocks.submit,
    updateWeekComment: mocks.comment,
    updateReviewerGrade: mocks.grade,
    regradeReviewer: mocks.regrade,
    uploadWeekReport: mocks.uploadReport,
    deleteWeekReport: mocks.deleteReport,
    openWeekSubmission: mocks.openSubmission,
    bulkOpenSubmission: mocks.bulkOpenSubmission,
    closeWeekSubmission: mocks.closeSubmission,
    createBulkAssignments: mocks.bulkCreate,
    createResource: mocks.create,
    updateResource: mocks.update,
    deleteResource: mocks.removeResource,
  }
})

function wrapperFor(client: QueryClient) {
  return function Wrapper({ children }: PropsWithChildren) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>
  }
}

function client(): QueryClient {
  return new QueryClient({ defaultOptions: { mutations: { retry: false } } })
}

const dashboardKey = ['dashboard', 1, 'student'] as const
const notificationsKey = ['notifications', 1, 'unread-count'] as const

type RunMutation = (queryClient: QueryClient) => Promise<unknown>

const activityMutationCases: Array<[string, RunMutation]> = [
  [
    'publish',
    async (queryClient) => {
      const { result } = renderHook(() => usePublishDiary(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync(7)
    },
  ],
  [
    'grade',
    async (queryClient) => {
      const { result } = renderHook(() => useUpdateReviewerGrade(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ reviewerId: 21, grade: 90 })
    },
  ],
  [
    'regrade',
    async (queryClient) => {
      const { result } = renderHook(() => useRegradeReviewer(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({
        reviewerId: 21,
        payload: { grade: 91, reason: 'Исправление оценки' },
      })
    },
  ],
  [
    'period correction',
    async (queryClient) => {
      const { result } = renderHook(() => useCorrectDiaryPeriod(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ id: 7, payload: { weeks: [] } })
    },
  ],
  [
    'school confirmation',
    async (queryClient) => {
      const { result } = renderHook(() => useConfirmSchoolWeek(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ weekId: 10, comment: 'Ок' })
    },
  ],
  [
    'school confirmation removal',
    async (queryClient) => {
      const { result } = renderHook(() => useRemoveSchoolConfirmation(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync(10)
    },
  ],
  [
    'week check',
    async (queryClient) => {
      const { result } = renderHook(() => useCheckWeek(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ weekId: 10, comment: 'Ок' })
    },
  ],
  [
    'week return',
    async (queryClient) => {
      const { result } = renderHook(() => useReturnWeek(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({
        weekId: 10,
        payload: { reviewer_comment: 'Исправить', until: '2026-12-20' },
      })
    },
  ],
  [
    'week submit',
    async (queryClient) => {
      const { result } = renderHook(() => useSubmitWeek(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync(10)
    },
  ],
  [
    'week comment',
    async (queryClient) => {
      const { result } = renderHook(() => useUpdateWeekComment(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ weekId: 10, comment: 'Текст' })
    },
  ],
  [
    'reviewer add',
    async (queryClient) => {
      const { result } = renderHook(() => useAddDiaryReviewer(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ diaryId: 7, payload: { user_id: 2 } })
    },
  ],
  [
    'reviewer remove',
    async (queryClient) => {
      const { result } = renderHook(() => useDeleteDiaryReviewer(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ reviewerId: 21 })
    },
  ],
]

const dashboardMutationCases: Array<[string, RunMutation]> = [
  [
    'week report upload',
    async (queryClient) => {
      const { result } = renderHook(() => useUploadWeekReport(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({
        weekId: 10,
        file: new File(['report'], 'report.pdf', { type: 'application/pdf' }),
      })
    },
  ],
  [
    'week report delete',
    async (queryClient) => {
      const { result } = renderHook(() => useDeleteWeekReport(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync(10)
    },
  ],
  [
    'submission open',
    async (queryClient) => {
      const { result } = renderHook(() => useOpenWeekSubmission(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ weekId: 10, until: '2026-12-20' })
    },
  ],
  [
    'submission close',
    async (queryClient) => {
      const { result } = renderHook(() => useCloseWeekSubmission(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync(10)
    },
  ],
  [
    'bulk submission open',
    async (queryClient) => {
      const { result } = renderHook(() => useBulkOpenSubmission(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ diary_ids: [7], until: '2026-12-20' })
    },
  ],
  [
    'bulk assignment create',
    async (queryClient) => {
      const { result } = renderHook(() => useBulkCreate(), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({
        order_id: 1,
        institution_id: 2,
        tutor_id: 3,
        starts_on: '2026-12-01',
        ends_on: '2026-12-14',
        student_ids: [4],
      })
    },
  ],
  [
    'resource create',
    async (queryClient) => {
      const { result } = renderHook(() => useCreateResource('assignments'), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({})
    },
  ],
  [
    'resource update',
    async (queryClient) => {
      const { result } = renderHook(() => useUpdateResource('orders'), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync({ id: 1, payload: {} })
    },
  ],
  [
    'resource delete',
    async (queryClient) => {
      const { result } = renderHook(() => useDeleteResource('assignments'), {
        wrapper: wrapperFor(queryClient),
      })

      return result.current.mutateAsync(1)
    },
  ],
]

describe('diary mutation cache invalidation', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.add.mockResolvedValue({})
    mocks.remove.mockResolvedValue(undefined)
    mocks.publish.mockResolvedValue({})
    mocks.correct.mockResolvedValue({})
    mocks.confirmSchool.mockResolvedValue({})
    mocks.removeSchool.mockResolvedValue({})
    mocks.check.mockResolvedValue({})
    mocks.returnWeek.mockResolvedValue({})
    mocks.submit.mockResolvedValue({})
    mocks.comment.mockResolvedValue({})
    mocks.grade.mockResolvedValue({})
    mocks.regrade.mockResolvedValue({})
    mocks.uploadReport.mockResolvedValue({})
    mocks.deleteReport.mockResolvedValue({})
    mocks.openSubmission.mockResolvedValue({})
    mocks.bulkOpenSubmission.mockResolvedValue({})
    mocks.closeSubmission.mockResolvedValue({})
    mocks.bulkCreate.mockResolvedValue({})
    mocks.create.mockResolvedValue({})
    mocks.update.mockResolvedValue({})
    mocks.removeResource.mockResolvedValue(undefined)
  })

  it.each(activityMutationCases)(
    '%s invalidates the dashboard and notifications',
    async (_name, run) => {
      const queryClient = client()
      queryClient.setQueryData(dashboardKey, { stale: true })
      queryClient.setQueryData(notificationsKey, { count: 1 })
      const invalidate = vi.spyOn(queryClient, 'invalidateQueries')

      await run(queryClient)

      await waitFor(() => {
        expect(invalidate).toHaveBeenCalledWith({ queryKey: ['dashboard'] })
        expect(invalidate).toHaveBeenCalledWith({ queryKey: ['notifications'] })
        expect(queryClient.getQueryState(dashboardKey)?.isInvalidated).toBe(true)
        expect(queryClient.getQueryState(notificationsKey)?.isInvalidated).toBe(true)
      })
    },
  )

  it.each(dashboardMutationCases)(
    '%s invalidates the dashboard without touching notifications',
    async (_name, run) => {
      const queryClient = client()
      queryClient.setQueryData(dashboardKey, { stale: true })
      queryClient.setQueryData(notificationsKey, { count: 1 })
      const invalidate = vi.spyOn(queryClient, 'invalidateQueries')

      await run(queryClient)

      await waitFor(() => {
        expect(invalidate).toHaveBeenCalledWith({ queryKey: ['dashboard'] })
        expect(queryClient.getQueryState(dashboardKey)?.isInvalidated).toBe(true)
      })
      expect(invalidate).not.toHaveBeenCalledWith({ queryKey: ['notifications'] })
      expect(queryClient.getQueryState(notificationsKey)?.isInvalidated).toBe(false)
    },
  )

  it('does not wait for a slow notification refetch before resolving', async () => {
    const queryClient = client()
    const never = new Promise<void>(() => {})
    vi.spyOn(queryClient, 'invalidateQueries').mockImplementation((filters) => {
      const queryKey = (filters as { queryKey?: readonly unknown[] } | undefined)?.queryKey

      if (Array.isArray(queryKey) && queryKey[0] === 'notifications') {
        return never
      }

      return Promise.resolve()
    })
    const { result } = renderHook(() => useUpdateWeekComment(), {
      wrapper: wrapperFor(queryClient),
    })

    const outcome = await Promise.race([
      result.current
        .mutateAsync({ weekId: 10, comment: 'Текст' })
        .then(() => 'resolved'),
      new Promise<string>((resolve) => setTimeout(() => resolve('timeout'), 250)),
    ])

    expect(outcome).toBe('resolved')
  })

  it('invalidates diary reviewer options after adding', async () => {
    const queryClient = client()
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries')
    const { result } = renderHook(() => useAddDiaryReviewer(), {
      wrapper: wrapperFor(queryClient),
    })

    await result.current.mutateAsync({ diaryId: 7, payload: { user_id: 2 } })

    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['remote-select'] })
    })
  })

  it('invalidates diary reviewer options after removing', async () => {
    const queryClient = client()
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries')
    const { result } = renderHook(() => useDeleteDiaryReviewer(), {
      wrapper: wrapperFor(queryClient),
    })

    await result.current.mutateAsync({ reviewerId: 21 })

    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['remote-select'] })
    })
  })
})
