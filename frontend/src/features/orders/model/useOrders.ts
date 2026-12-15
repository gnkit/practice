import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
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
  applyBulkAssignmentUpdate,
  createOrderAssignments,
  getDiary,
  getOrderDetail,
  listResource,
  previewBulkAssignments,
  previewBulkAssignmentUpdate,
  previewOrderAssignments,
  updateResource,
  type BulkAssignmentUpdatePayload,
  type BulkAssignmentUpdatePreview,
  type BulkAssignmentUpdateResult,
  type BulkCreateResult,
  type BulkOpenSubmissionPayload,
  type BulkOpenSubmissionResult,
  type BulkPayload,
  type BulkPreviewResult,
  type DiaryItem,
  type DiaryPeriodCorrectionPayload,
  type DiaryReviewerItem,
  type DiaryWeekItem,
  type OrderAssignmentPayload,
  type OrderAssignmentPreview,
  type OrderAssignmentResult,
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

export function useOrderAssignmentPreview() {
  return useMutation<
    OrderAssignmentPreview,
    ApiError,
    { orderId: number; payload: OrderAssignmentPayload }
  >({
    mutationFn: async ({ orderId, payload }) => {
      try {
        return await previewOrderAssignments(orderId, payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
  })
}

export interface RunOrderAssignmentsArgs {
  orderId: number
  payload: OrderAssignmentPayload
  onProgress?: ((progress: { created: number; remaining: number }) => void) | undefined
  /**
   * Result of a failed previous run. Retrying seeds the counters and skips
   * already-created students, so the final counts cover the whole operation.
   */
  previous?: OrderAssignmentResult | undefined
}

/** Partial work preserved when a batch in the middle of the loop fails. */
export interface OrderAssignmentsPartial extends ApiError {
  partialResult?: OrderAssignmentResult | undefined
}

export function partialOrderAssignments(error: unknown): OrderAssignmentResult | null {
  const apiError = toApiError(error) as OrderAssignmentsPartial

  return apiError.partialResult ?? null
}

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

/**
 * One click runs the server batches (100 ready rows each) until `remaining`
 * is zero. A 429 waits for `Retry-After` and repeats the same batch; the
 * next batch is idempotent because created rows are `already_assigned`.
 */
export function useCreateOrderAssignments() {
  const queryClient = useQueryClient()

  return useMutation<OrderAssignmentResult, ApiError, RunOrderAssignmentsArgs>({
    mutationFn: async ({ orderId, payload, onProgress, previous }) => {
      const merged: OrderAssignmentResult =
        previous === undefined
          ? {
              created: [],
              skipped: [],
              warnings: [],
              remaining: 0,
              summary: { create: 0, skip: 0, warning: 0, weeks: 0, remaining: 0 },
            }
          : {
              created: [...previous.created],
              skipped: [],
              warnings: [...previous.warnings],
              remaining: previous.remaining,
              summary: { ...previous.summary, remaining: previous.remaining },
            }

      // Each batch re-evaluates the whole order, so rows created by an earlier
      // batch come back as already_assigned skips. Track what was created and
      // keep the latest batch's skip groups (keyed by student+reason) so the
      // final counts describe the operation rather than the round-trips, while
      // genuine duplicate rows stay duplicated.
      const createdStudents = new Set<number>(merged.created.map((row) => row.student.id))
      const skippedGroups = new Map<string, OrderAssignmentResult['skipped']>()

      const groupKey = (row: OrderAssignmentResult['skipped'][number]) =>
        `${row.student_id}:${row.reason ?? ''}`

      for (const row of previous?.skipped ?? []) {
        const key = groupKey(row)
        skippedGroups.set(key, [...(skippedGroups.get(key) ?? []), row])
      }

      // Already-assigned rows reappear on every server batch; drop that noise
      // for students created by an earlier batch. A different reason (e.g. a
      // broken duplicate row) stays visible even when the student was created
      // by a later complete row.
      const pendingSkips = () =>
        [...skippedGroups.values()]
          .flat()
          .filter(
            (row) =>
              row.reason !== 'already_assigned' ||
              row.student_id === null ||
              !createdStudents.has(row.student_id),
          )

      const merge = (result: OrderAssignmentResult) => {
        merged.created.push(...result.created)

        for (const row of result.created) {
          createdStudents.add(row.student.id)
        }

        const groups = new Map<string, OrderAssignmentResult['skipped']>()

        for (const row of result.skipped) {
          if (
            row.reason === 'already_assigned' &&
            row.student_id !== null &&
            createdStudents.has(row.student_id)
          ) {
            continue
          }

          const key = groupKey(row)
          groups.set(key, [...(groups.get(key) ?? []), row])
        }

        for (const [key, rows] of groups) {
          skippedGroups.set(key, rows)
        }

        merged.warnings.push(...result.warnings)
        merged.summary.create += result.summary.create
        merged.summary.warning += result.summary.warning
        merged.summary.weeks = Math.max(merged.summary.weeks, result.summary.weeks)
        merged.remaining = result.remaining
      }

      const snapshot = (): OrderAssignmentResult => {
        const skipped = pendingSkips()

        return {
          ...merged,
          created: [...merged.created],
          warnings: [...merged.warnings],
          skipped,
          summary: { ...merged.summary, skip: skipped.length, remaining: merged.remaining },
        }
      }

      let remaining =
        previous === undefined ? Number.POSITIVE_INFINITY : Math.max(previous.remaining, 0)
      let guard = 0

      while (remaining > 0 && guard < 1000) {
        guard += 1

        let result: OrderAssignmentResult | null = null
        let retries = 0

        while (result === null) {
          try {
            result = await createOrderAssignments(orderId, payload)
          } catch (error) {
            const apiError = toApiError(error)

            if (apiError.status === 429 && retries < 5) {
              retries += 1
              await sleep(Math.min(Math.max(apiError.retryAfter ?? 5, 1), 300) * 1000)
              continue
            }

            // Keep the work of the batches that already succeeded so the
            // dialog can show it and the caller can retry.
            if (merged.created.length > 0) {
              const failure = apiError as OrderAssignmentsPartial
              failure.partialResult = snapshot()
            }

            throw apiError
          }
        }

        merge(result)
        remaining = result.remaining

        onProgress?.({ created: merged.created.length, remaining })

        // Defensive: never spin forever if the server reports remaining
        // without producing a row (it would mean a planner bug).
        if (result.created.length === 0 && result.remaining > 0) {
          break
        }
      }

      const final = snapshot()
      final.summary.remaining = final.remaining

      return final
    },
    onSuccess: async (_result, variables) => {
      await invalidateOrderAssignments(queryClient, variables.orderId)
    },
    onError: async (error, variables) => {
      // A failed batch may follow successful ones; refresh lists anyway.
      if (partialOrderAssignments(error) !== null) {
        await invalidateOrderAssignments(queryClient, variables.orderId)
      }
    },
  })
}

async function invalidateOrderAssignments(
  queryClient: QueryClient,
  orderId: number,
): Promise<void> {
  await queryClient.invalidateQueries({ queryKey: ordersKeys.all })
  void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
  void queryClient.invalidateQueries({ queryKey: ['notifications'] })
  void queryClient.invalidateQueries({ queryKey: ['order-editor', orderId] })
  void queryClient.invalidateQueries({ queryKey: ['order-warnings', orderId] })
}

export function useBulkAssignmentUpdatePreview() {
  return useMutation<BulkAssignmentUpdatePreview, ApiError, BulkAssignmentUpdatePayload>({
    mutationFn: async (payload) => {
      try {
        return await previewBulkAssignmentUpdate(payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
  })
}

export function useBulkAssignmentUpdate() {
  const queryClient = useQueryClient()

  return useMutation<BulkAssignmentUpdateResult, ApiError, BulkAssignmentUpdatePayload>({
    mutationFn: async (payload) => {
      try {
        return await applyBulkAssignmentUpdate(payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ordersKeys.all })
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      void queryClient.invalidateQueries({ queryKey: ['notifications'] })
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
