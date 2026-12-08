import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import {
  addDiaryReviewer,
  checkWeek,
  confirmSchoolWeek,
  correctDiaryPeriod,
  inviteReviewerByIin,
  deleteDiaryReviewer,
  deleteSchoolCharacteristicFile,
  closeWeekSubmission,
  createBulkAssignments,
  deleteWeekReport,
  lookupReviewer,
  bulkOpenSubmission,
  openWeekSubmission,
  previewDiaryPeriod,
  publishDiary,
  regradeReviewer,
  removeSchoolConfirmation,
  returnWeek,
  submitWeek,
  updateWeekComment,
  updateReviewerGrade,
  uploadSchoolCharacteristicFile,
  uploadWeekReport,
  createResource,
  deleteResource,
  getDiary,
  getOrder,
  listResource,
  previewBulkAssignments,
  updateResource,
  type BulkCreateResult,
  type BulkOpenSubmissionPayload,
  type BulkOpenSubmissionResult,
  type BulkPayload,
  type BulkPreviewResult,
  type DiaryItem,
  type DiaryPeriodCorrectionPayload,
  type DiaryPeriodPreviewPayload,
  type DiaryPeriodPreviewWeek,
  type DiaryReviewerItem,
  type DiaryWeekItem,
  type ReviewerLookup,
  type ListResource,
  type OrdersQuery,
  type OrdersResource,
} from '../api/ordersApi'

export const ordersKeys = {
  all: ['orders-data'] as const,
}

export function useResourceList<T>(
  resource: ListResource,
  query: OrdersQuery = {},
  options: { enabled?: boolean } = {},
) {
  const result = useQuery({
    queryKey: [...ordersKeys.all, resource, query],
    queryFn: () => listResource<T>(resource, query),
    placeholderData: (previous) => previous,
    retry: false,
    enabled: options.enabled ?? true,
  })

  return {
    rows: result.data?.data ?? [],
    meta: result.data?.meta,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
    refetch: result.refetch,
  }
}

export function useOrderDetails(id: number) {
  const result = useQuery({
    queryKey: [...ordersKeys.all, 'order', id],
    queryFn: () => getOrder(id),
    enabled: id > 0,
    retry: false,
  })

  return {
    order: result.data,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
  }
}

export function useDiary(id: number) {
  const result = useQuery({
    queryKey: [...ordersKeys.all, 'diary', id],
    queryFn: () => getDiary(id),
    enabled: id > 0,
    retry: false,
  })

  return {
    diary: result.data,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
    refetch: result.refetch,
  }
}

function useResourceMutation<TArgs, TResult>(
  mutationFn: (args: TArgs) => Promise<TResult>,
  extraInvalidations: string[][] = [],
) {
  const queryClient = useQueryClient()

  return useMutation<TResult, ApiError, TArgs>({
    mutationFn: async (args) => {
      try {
        return await mutationFn(args)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ordersKeys.all })

      await Promise.all(
        extraInvalidations.map((queryKey) =>
          queryClient.invalidateQueries({ queryKey }),
        ),
      )
    },
  })
}

export function useCreateResource<T>(resource: OrdersResource) {
  return useResourceMutation<Record<string, unknown>, T>((payload) =>
    createResource<T>(resource, payload),
  )
}

export function useUpdateResource<T>(resource: OrdersResource) {
  return useResourceMutation<{ id: number; payload: Record<string, unknown> }, T>(
    ({ id, payload }) => updateResource<T>(resource, id, payload),
  )
}

export function useDeleteResource(resource: OrdersResource) {
  return useResourceMutation<number, void>((id) => deleteResource(resource, id))
}

export function useCorrectDiaryPeriod() {
  return useResourceMutation<
    { id: number; payload: DiaryPeriodCorrectionPayload },
    DiaryItem
  >(({ id, payload }) => correctDiaryPeriod(id, payload))
}

export function usePreviewDiaryPeriod() {
  return useMutation<
    DiaryPeriodPreviewWeek[],
    ApiError,
    { id: number; payload: DiaryPeriodPreviewPayload }
  >({
    mutationFn: async ({ id, payload }) => {
      try {
        return await previewDiaryPeriod(id, payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
  })
}

export function useConfirmSchoolWeek() {
  return useResourceMutation<{ weekId: number; comment?: string }, DiaryWeekItem>(
    ({ weekId, comment }) => confirmSchoolWeek(weekId, comment),
  )
}

export function useRemoveSchoolConfirmation() {
  return useResourceMutation<number, DiaryWeekItem>((weekId) =>
    removeSchoolConfirmation(weekId),
  )
}

export function useUploadSchoolCharacteristicFile() {
  return useResourceMutation<{ diaryId: number; file: File }, DiaryItem>(
    ({ diaryId, file }) => uploadSchoolCharacteristicFile(diaryId, file),
  )
}

export function useDeleteSchoolCharacteristicFile() {
  return useResourceMutation<number, DiaryItem>((diaryId) =>
    deleteSchoolCharacteristicFile(diaryId),
  )
}

export function useBulkPreview() {
  return useMutation<BulkPreviewResult, ApiError, BulkPayload>({
    mutationFn: async (payload) => {
      try {
        return await previewBulkAssignments(payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
  })
}

export function useBulkCreate() {
  const queryClient = useQueryClient()

  return useMutation<BulkCreateResult, ApiError, BulkPayload>({
    mutationFn: async (payload) => {
      try {
        return await createBulkAssignments(payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ordersKeys.all }),
  })
}

export function useUploadWeekReport() {
  return useResourceMutation<{ weekId: number; file: File }, DiaryWeekItem>(
    ({ weekId, file }) => uploadWeekReport(weekId, file),
  )
}

export function useDeleteWeekReport() {
  return useResourceMutation<number, DiaryWeekItem>((weekId) => deleteWeekReport(weekId))
}

export function useSubmitWeek() {
  return useResourceMutation<number, DiaryWeekItem>((weekId) => submitWeek(weekId))
}

export function useUpdateWeekComment() {
  return useResourceMutation<{ weekId: number; comment: string }, DiaryWeekItem>(
    ({ weekId, comment }) => updateWeekComment(weekId, comment),
  )
}

export function useOpenWeekSubmission() {
  return useResourceMutation<{ weekId: number; until: string }, DiaryWeekItem>(
    ({ weekId, until }) => openWeekSubmission(weekId, until),
  )
}

export function useBulkOpenSubmission() {
  return useResourceMutation<BulkOpenSubmissionPayload, BulkOpenSubmissionResult>(
    (payload) => bulkOpenSubmission(payload),
  )
}

export function useCloseWeekSubmission() {
  return useResourceMutation<number, DiaryWeekItem>((weekId) => closeWeekSubmission(weekId))
}

export function useCheckWeek() {
  return useResourceMutation<{ weekId: number; comment?: string }, DiaryWeekItem>(
    ({ weekId, comment }) => checkWeek(weekId, comment),
  )
}

export function useReturnWeek() {
  return useResourceMutation<
    { weekId: number; payload: { reviewer_comment: string; until: string } },
    DiaryWeekItem
  >(({ weekId, payload }) => returnWeek(weekId, payload))
}

export function useAddDiaryReviewer() {
  return useResourceMutation<
    {
      diaryId: number
      payload: { user_id: number; reason?: string; confirm?: boolean }
    },
    DiaryReviewerItem
  >(({ diaryId, payload }) => addDiaryReviewer(diaryId, payload), [['remote-select']])
}

export function useDeleteDiaryReviewer() {
  return useResourceMutation<
    { reviewerId: number; payload?: { reason?: string; confirm?: boolean } },
    void
  >(({ reviewerId, payload }) => deleteDiaryReviewer(reviewerId, payload), [
    ['remote-select'],
  ])
}

export function useUpdateReviewerGrade() {
  return useResourceMutation<{ reviewerId: number; grade: number | null }, DiaryReviewerItem>(
    ({ reviewerId, grade }) => updateReviewerGrade(reviewerId, grade),
  )
}

export function useRegradeReviewer() {
  return useResourceMutation<
    { reviewerId: number; payload: { grade: number; reason: string } },
    DiaryReviewerItem
  >(({ reviewerId, payload }) => regradeReviewer(reviewerId, payload))
}

export function usePublishDiary() {
  return useResourceMutation<number, DiaryItem>((diaryId) => publishDiary(diaryId))
}

export function useLookupReviewer() {
  return useMutation<ReviewerLookup, ApiError, { diaryId: number; iin: string }>({
    mutationFn: async ({ diaryId, iin }) => {
      try {
        return await lookupReviewer(diaryId, iin)
      } catch (error) {
        throw toApiError(error)
      }
    },
  })
}

export function useInviteReviewerByIin() {
  return useResourceMutation<
    {
      diaryId: number
      payload: {
        iin: string
        role?: 'external_reviewer'
        email?: string
        last_name?: string
        first_name?: string
        middle_name?: string
      }
    },
    { reviewer: DiaryReviewerItem; delivery: string | null }
  >(({ diaryId, payload }) => inviteReviewerByIin(diaryId, payload))
}
