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
  getOrderDetail,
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

/**
 * Diary writes change the active-role dashboard counters and can create
 * in-app notifications. Invalidate those prefixes together with the
 * orders/diary data so the bell and the dashboard catch up immediately
 * instead of waiting for the next poll or refetch.
 *
 * The extras are intentionally not awaited by `useResourceMutation`: the
 * unread-count query is always active in the layout, and a diary action must
 * not stay pending because an unrelated notification request is slow. The
 * orders invalidation is still awaited because the diary page clears its
 * local drafts only after that refetch resolves.
 */
const dashboardInvalidations: string[][] = [['dashboard']]
const activityInvalidations: string[][] = [['dashboard'], ['notifications']]

export function useResourceList<T>(
  resource: ListResource,
  query: OrdersQuery = {},
  options: { enabled?: boolean | undefined } = {},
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
    queryFn: () => getOrderDetail(id),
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

      for (const queryKey of extraInvalidations) {
        void queryClient.invalidateQueries({ queryKey })
      }
    },
  })
}

export function useCreateResource<T>(resource: OrdersResource) {
  return useResourceMutation<Record<string, unknown>, T>(
    (payload) => createResource<T>(resource, payload),
    dashboardInvalidations,
  )
}

export function useUpdateResource<T>(resource: OrdersResource) {
  return useResourceMutation<{ id: number; payload: Record<string, unknown> }, T>(
    ({ id, payload }) => updateResource<T>(resource, id, payload),
    dashboardInvalidations,
  )
}

export function useDeleteResource(resource: OrdersResource) {
  return useResourceMutation<number, void>(
    (id) => deleteResource(resource, id),
    dashboardInvalidations,
  )
}

export function useCorrectDiaryPeriod() {
  return useResourceMutation<{ id: number; payload: DiaryPeriodCorrectionPayload }, DiaryItem>(
    ({ id, payload }) => correctDiaryPeriod(id, payload),
    activityInvalidations,
  )
}

export function useConfirmSchoolWeek() {
  return useResourceMutation<{ weekId: number; comment?: string | undefined }, DiaryWeekItem>(
    ({ weekId, comment }) => confirmSchoolWeek(weekId, comment),
    activityInvalidations,
  )
}

export function useRemoveSchoolConfirmation() {
  return useResourceMutation<number, DiaryWeekItem>(
    (weekId) => removeSchoolConfirmation(weekId),
    activityInvalidations,
  )
}

export function useUploadSchoolCharacteristicFile() {
  return useResourceMutation<
    { diaryId: number; file: File; onProgress?: ((percent: number) => void) | undefined },
    DiaryItem
  >(({ diaryId, file, onProgress }) => uploadSchoolCharacteristicFile(diaryId, file, onProgress))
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
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ordersKeys.all })

      for (const queryKey of dashboardInvalidations) {
        void queryClient.invalidateQueries({ queryKey })
      }
    },
  })
}

export function useUploadWeekReport() {
  return useResourceMutation<
    { weekId: number; file: File; onProgress?: ((percent: number) => void) | undefined },
    DiaryWeekItem
  >(
    ({ weekId, file, onProgress }) => uploadWeekReport(weekId, file, onProgress),
    dashboardInvalidations,
  )
}

export function useDeleteWeekReport() {
  return useResourceMutation<number, DiaryWeekItem>(
    (weekId) => deleteWeekReport(weekId),
    dashboardInvalidations,
  )
}

export function useSubmitWeek() {
  return useResourceMutation<number, DiaryWeekItem>(
    (weekId) => submitWeek(weekId),
    activityInvalidations,
  )
}

export function useUpdateWeekComment() {
  return useResourceMutation<{ weekId: number; comment: string }, DiaryWeekItem>(
    ({ weekId, comment }) => updateWeekComment(weekId, comment),
    activityInvalidations,
  )
}

export function useOpenWeekSubmission() {
  return useResourceMutation<{ weekId: number; until: string }, DiaryWeekItem>(
    ({ weekId, until }) => openWeekSubmission(weekId, until),
    dashboardInvalidations,
  )
}

export function useBulkOpenSubmission() {
  return useResourceMutation<BulkOpenSubmissionPayload, BulkOpenSubmissionResult>(
    (payload) => bulkOpenSubmission(payload),
    dashboardInvalidations,
  )
}

export function useCloseWeekSubmission() {
  return useResourceMutation<number, DiaryWeekItem>(
    (weekId) => closeWeekSubmission(weekId),
    dashboardInvalidations,
  )
}

export function useCheckWeek() {
  return useResourceMutation<{ weekId: number; comment?: string | undefined }, DiaryWeekItem>(
    ({ weekId, comment }) => checkWeek(weekId, comment),
    activityInvalidations,
  )
}

export function useReturnWeek() {
  return useResourceMutation<
    { weekId: number; payload: { reviewer_comment: string; until: string } },
    DiaryWeekItem
  >(({ weekId, payload }) => returnWeek(weekId, payload), activityInvalidations)
}

export function useAddDiaryReviewer() {
  return useResourceMutation<
    {
      diaryId: number
      payload: { user_id: number; reason?: string | undefined; confirm?: boolean | undefined }
    },
    DiaryReviewerItem
  >(
    ({ diaryId, payload }) => addDiaryReviewer(diaryId, payload),
    [['remote-select'], ...activityInvalidations],
  )
}

export function useDeleteDiaryReviewer() {
  return useResourceMutation<
    {
      reviewerId: number
      payload?: { reason?: string | undefined; confirm?: boolean | undefined }
    },
    void
  >(
    ({ reviewerId, payload }) => deleteDiaryReviewer(reviewerId, payload),
    [['remote-select'], ...activityInvalidations],
  )
}

export function useUpdateReviewerGrade() {
  return useResourceMutation<{ reviewerId: number; grade: number | null }, DiaryReviewerItem>(
    ({ reviewerId, grade }) => updateReviewerGrade(reviewerId, grade),
    activityInvalidations,
  )
}

export function useRegradeReviewer() {
  return useResourceMutation<
    { reviewerId: number; payload: { grade: number; reason: string } },
    DiaryReviewerItem
  >(({ reviewerId, payload }) => regradeReviewer(reviewerId, payload), activityInvalidations)
}

export function usePublishDiary() {
  return useResourceMutation<number, DiaryItem>(
    (diaryId) => publishDiary(diaryId),
    activityInvalidations,
  )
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
        role?: 'external_reviewer' | undefined
        email?: string | undefined
        last_name?: string | undefined
        first_name?: string | undefined
        middle_name?: string | undefined
      }
    },
    { reviewer: DiaryReviewerItem; delivery: string | null }
  >(({ diaryId, payload }) => inviteReviewerByIin(diaryId, payload))
}
