import { axiosApi } from '@/shared/api/axiosApi'
import type { Paginated } from '@/features/reference-data/api/referenceApi'

export type OrdersResource = 'institutions' | 'orders' | 'assignments'
export type ListResource = OrdersResource | 'diaries'

export interface InstitutionItem {
  id: number
  name: string
  name_ru: string
  name_kk: null
  name_en: null
  bin: string | null
  region: string | null
  address: string | null
  can_delete: boolean
  created_at: string | null
}

export interface OrderPeriodItem {
  id: number
  starts_on: string
  ends_on: string
}

export interface OrderItem {
  id: number
  number: string
  has_document: boolean
  assignments_count: number
  can_delete: boolean
  periods: OrderPeriodItem[]
  created_at: string | null
}

export interface AssignmentPerson {
  id: number
  full_name: string
  iin: string | null
}

export interface AssignmentItem {
  id: number
  order?: { id: number; number: string } | null | undefined
  student?: AssignmentPerson | null | undefined
  institution?: { id: number; name: string } | null | undefined
  tutor?: AssignmentPerson | null | undefined
  starts_on: string | null
  ends_on: string | null
  is_locked: boolean
  can_update: boolean
  can_delete: boolean
  can_change_tutor: boolean
  created_at: string | null
}

export interface WeekFileItem {
  download_url: string
  file_name: string
}

export interface SchoolConfirmationItem {
  id: number
  comment: string | null
  user: {
    id: number
    full_name: string
  }
  created_at: string | null
}

export interface DiaryWeekItem {
  id: number
  number: number
  starts_on: string
  ends_on: string
  status: 'draft' | 'submitted' | 'checked'
  student_comment: string | null
  reviewer_comment: string | null
  is_overdue: boolean
  is_open_for_submission: boolean
  submission_state: 'not_started' | 'open' | 'closed'
  submission_open_until: string | null
  submission_until_max?: string | null | undefined
  can_review: boolean
  can_return: boolean
  return_until_max?: string | null | undefined
  can_open_submission: boolean
  can_close_submission: boolean
  school_confirmations: SchoolConfirmationItem[]
  school_confirmed: boolean
  can_confirm_school: boolean
  can_remove_school_confirmation: boolean
  report: WeekFileItem | null
}

export interface DiaryReviewerItem {
  id: number
  role: 'tutor' | 'external' | 'other'
  role_label: string
  grade: number | null
  can_grade: boolean
  can_regrade: boolean
  user?: AssignmentPerson | null | undefined
}

export interface PendingReviewerItem {
  id: number
  user: {
    id: number
    full_name: string
  }
}

export type AssignmentOverlapWarning = Omit<BulkPreviewRow, 'status'> & {
  status: 'warning'
}

export interface ReviewerOptionItem {
  id: number
  full_name: string
  iin: string | null
}

export interface DiaryItem {
  id: number
  starts_on: string
  ends_on: string
  final_grade: number | null
  final_grade_pending: boolean
  pending_reviewers: PendingReviewerItem[]
  pending_reviewers_count: number
  status: 'draft' | 'in_progress' | 'submitted' | 'checked' | 'graded'
  assignment?: {
    id: number
    order: { id: number; number: string }
    student: AssignmentPerson
    institution: { id: number; name: string }
    tutor: AssignmentPerson | null
  } | null
  weeks: DiaryWeekItem[]
  reviewers: DiaryReviewerItem[]
  school_characteristic_file: WeekFileItem | null
  can_manage_school_characteristic: boolean
  all_weeks_checked: boolean
  is_period_locked: boolean
  can_manage: boolean
  can_update_dates: boolean
  can_extend_submission: boolean
  can_correct_period: boolean
  can_manage_reviewers: boolean
  can_correct_reviewers: boolean
  can_change_tutor: boolean
  can_invite_reviewer: boolean
  can_publish: boolean
  publish_blockers: string[]
  created_at: string | null
}

export interface ReviewerLookup {
  found: boolean
  can_add?: boolean | undefined
  already_reviewer?: boolean | undefined
  user?: {
    id: number
    full_name: string
    role: 'tutor' | 'external' | 'other'
    role_label: string
  }
}

export interface BulkPayload {
  order_id: number
  institution_id: number
  tutor_id: number
  starts_on: string
  ends_on: string
  student_ids: number[]
}

export interface BulkPreviewRow {
  student_id: number
  student: AssignmentPerson | null
  status: 'create' | 'skip' | 'warning'
  weeks: number
  reason: string | null
}

export interface BulkPreviewResult {
  students: BulkPreviewRow[]
  summary: { create: number; skip: number; warning: number; weeks: number }
}

export interface BulkCreateResult {
  created: { assignment_id: number; diary_id: number; student: AssignmentPerson }[]
  skipped: BulkPreviewRow[]
  summary: { create: number; skip: number; warning: number; weeks: number }
}

export interface OrdersQuery {
  page?: number | undefined
  perPage?: number | undefined
  q?: string | undefined
  filter?: Record<string, number | string | undefined> | undefined
}

export function buildOrdersParams(query: OrdersQuery): Record<string, string | number> {
  const params: Record<string, string | number> = {
    page: query.page ?? 1,
    per_page: query.perPage ?? 20,
  }

  if (query.q) {
    params.q = query.q
  }

  for (const [key, value] of Object.entries(query.filter ?? {})) {
    if (value !== undefined && value !== '') {
      params[`filter[${key}]`] = value
    }
  }

  return params
}

export async function listResource<T>(
  resource: ListResource,
  query: OrdersQuery = {},
): Promise<Paginated<T>> {
  const { data } = await axiosApi.get<Paginated<T>>(`/api/v1/${resource}`, {
    params: buildOrdersParams(query),
  })

  return data
}

export async function createResource<T>(
  resource: OrdersResource,
  payload: Record<string, unknown>,
): Promise<T> {
  const { data } = await axiosApi.post<{ data: T }>(`/api/v1/${resource}`, payload)

  return data.data
}

export async function getOrder(id: number): Promise<OrderItem> {
  const { data } = await axiosApi.get<{ data: OrderItem }>(`/api/v1/orders/${id}`)

  return data.data
}

export async function updateResource<T>(
  resource: OrdersResource,
  id: number,
  payload: Record<string, unknown>,
): Promise<T> {
  const { data } = await axiosApi.patch<{ data: T }>(`/api/v1/${resource}/${id}`, payload)

  return data.data
}

export async function deleteResource(resource: OrdersResource, id: number): Promise<void> {
  await axiosApi.delete(`/api/v1/${resource}/${id}`)
}

export async function previewBulkAssignments(payload: BulkPayload): Promise<BulkPreviewResult> {
  const { data } = await axiosApi.post<{ data: BulkPreviewResult }>(
    '/api/v1/assignments/bulk/preview',
    payload,
  )

  return data.data
}

export async function createBulkAssignments(payload: BulkPayload): Promise<BulkCreateResult> {
  const { data } = await axiosApi.post<{ data: BulkCreateResult }>(
    '/api/v1/assignments/bulk',
    payload,
  )

  return data.data
}

export async function getDiary(id: number): Promise<DiaryItem> {
  const { data } = await axiosApi.get<{ data: DiaryItem }>(`/api/v1/diaries/${id}`)

  return data.data
}

export interface DiaryPeriodCorrectionWeek {
  id: number
  starts_on: string
  ends_on: string
}

export interface DiaryPeriodCorrectionPayload {
  weeks: DiaryPeriodCorrectionWeek[]
  add_weeks?: Array<{ starts_on: string; ends_on: string }> | undefined
  delete_week_ids?: number[] | undefined
}

export async function correctDiaryPeriod(
  id: number,
  payload: DiaryPeriodCorrectionPayload,
): Promise<DiaryItem> {
  const { data } = await axiosApi.post<{ data: DiaryItem }>(
    `/api/v1/diaries/${id}/period-correction`,
    payload,
  )

  return data.data
}

export async function confirmSchoolWeek(
  weekId: number,
  comment?: string | undefined | undefined,
): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.put<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/school-confirmation`,
    { comment: comment && comment !== '' ? comment : null },
  )

  return data.data
}

export async function removeSchoolConfirmation(weekId: number): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.delete<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/school-confirmation`,
  )

  return data.data
}

export async function uploadSchoolCharacteristicFile(
  diaryId: number,
  file: File,
  onProgress?: ((percent: number) => void) | undefined,
): Promise<DiaryItem> {
  const form = new FormData()
  form.append('file', file)

  const { data } = await axiosApi.post<{ data: DiaryItem }>(
    `/api/v1/diaries/${diaryId}/school-characteristic/file`,
    form,
    {
      onUploadProgress: (event) => {
        if (onProgress && event.total) {
          onProgress(Math.round((event.loaded / event.total) * 100))
        }
      },
    },
  )

  return data.data
}

export async function deleteSchoolCharacteristicFile(diaryId: number): Promise<DiaryItem> {
  const { data } = await axiosApi.delete<{ data: DiaryItem }>(
    `/api/v1/diaries/${diaryId}/school-characteristic/file`,
  )

  return data.data
}

export async function uploadWeekReport(
  weekId: number,
  file: File,
  onProgress?: ((percent: number) => void) | undefined,
): Promise<DiaryWeekItem> {
  const form = new FormData()
  form.append('file', file)

  const { data } = await axiosApi.post<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/report`,
    form,
    {
      onUploadProgress: (event) => {
        if (onProgress && event.total) {
          onProgress(Math.round((event.loaded / event.total) * 100))
        }
      },
    },
  )

  return data.data
}

export interface ReviewerCompositionPayload {
  reason?: string | undefined
  confirm?: boolean | undefined | undefined
}

export async function addDiaryReviewer(
  diaryId: number,
  payload: { user_id: number } & ReviewerCompositionPayload,
): Promise<DiaryReviewerItem> {
  const { data } = await axiosApi.post<{ data: DiaryReviewerItem }>(
    `/api/v1/diaries/${diaryId}/reviewers`,
    payload,
  )

  return data.data
}

export async function listReviewerOptions(
  diaryId: number,
  q?: string | undefined,
): Promise<ReviewerOptionItem[]> {
  const { data } = await axiosApi.get<{ data: ReviewerOptionItem[] }>(
    `/api/v1/diaries/${diaryId}/reviewer-options`,
    { params: q ? { q } : undefined },
  )

  return data.data
}

export async function lookupReviewer(diaryId: number, iin: string): Promise<ReviewerLookup> {
  const { data } = await axiosApi.get<{ data: ReviewerLookup }>(
    `/api/v1/diaries/${diaryId}/reviewer-lookup`,
    { params: { iin } },
  )

  return data.data
}

export async function inviteReviewerByIin(
  diaryId: number,
  payload: {
    iin: string
    role?: 'external_reviewer' | undefined
    email?: string | undefined
    last_name?: string | undefined
    first_name?: string | undefined
    middle_name?: string | undefined
  },
): Promise<{ reviewer: DiaryReviewerItem; delivery: string | null }> {
  const { data } = await axiosApi.post<{
    data: DiaryReviewerItem
    meta?: { delivery?: string | null } | undefined
  }>(`/api/v1/diaries/${diaryId}/reviewers/by-iin`, payload)

  return { reviewer: data.data, delivery: data.meta?.delivery ?? null }
}

export async function deleteDiaryReviewer(
  reviewerId: number,
  payload?: ReviewerCompositionPayload | undefined,
): Promise<void> {
  await axiosApi.delete(`/api/v1/diary-reviewers/${reviewerId}`, {
    data: payload,
  })
}

export async function updateReviewerGrade(
  reviewerId: number,
  grade: number | null,
): Promise<DiaryReviewerItem> {
  const { data } = await axiosApi.patch<{ data: DiaryReviewerItem }>(
    `/api/v1/diary-reviewers/${reviewerId}`,
    { grade },
  )

  return data.data
}

export async function regradeReviewer(
  reviewerId: number,
  payload: { grade: number; reason: string },
): Promise<DiaryReviewerItem> {
  const { data } = await axiosApi.post<{ data: DiaryReviewerItem }>(
    `/api/v1/diary-reviewers/${reviewerId}/regrade`,
    payload,
  )

  return data.data
}

export async function publishDiary(diaryId: number): Promise<DiaryItem> {
  const { data } = await axiosApi.post<{ data: DiaryItem }>(`/api/v1/diaries/${diaryId}/publish`)

  return data.data
}

export async function checkWeek(
  weekId: number,
  comment?: string | undefined | undefined,
): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.post<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/check`,
    { reviewer_comment: comment && comment !== '' ? comment : null },
  )

  return data.data
}

export async function returnWeek(
  weekId: number,
  payload: { reviewer_comment: string; until: string },
): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.post<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/return`,
    payload,
  )

  return data.data
}

export async function openWeekSubmission(weekId: number, until: string): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.post<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/open-submission`,
    { until },
  )

  return data.data
}

export interface BulkOpenSubmissionPayload {
  diary_ids: number[]
  until: string
}

export interface BulkOpenSubmissionSkipped {
  diary_id: number
  reason: 'no_closed_draft_weeks'
}

export interface BulkOpenSubmissionResult {
  opened: number
  weeks: DiaryWeekItem[]
  skipped: BulkOpenSubmissionSkipped[]
}

export async function bulkOpenSubmission(
  payload: BulkOpenSubmissionPayload,
): Promise<BulkOpenSubmissionResult> {
  const { data } = await axiosApi.post<{ data: BulkOpenSubmissionResult }>(
    '/api/v1/diaries/open-submission/bulk',
    payload,
    // A single out-of-scope diary is a normal 403 for this mutation; show it
    // in the dialog instead of leaving the page for /forbidden.
    { skipAuthRedirect: true },
  )

  return data.data
}

export async function closeWeekSubmission(weekId: number): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.delete<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/open-submission`,
  )

  return data.data
}

export async function deleteWeekReport(weekId: number): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.delete<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/report`,
  )

  return data.data
}

export async function submitWeek(weekId: number): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.post<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/submit`,
  )

  return data.data
}

export async function updateWeekComment(weekId: number, comment: string): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.patch<{ data: DiaryWeekItem }>(`/api/v1/diary-weeks/${weekId}`, {
    student_comment: comment === '' ? null : comment,
  })

  return data.data
}

export async function uploadOrderDocument(
  orderId: number,
  file: File,
  onProgress?: ((percent: number) => void) | undefined,
): Promise<OrderItem> {
  const form = new FormData()
  form.append('file', file)

  const { data } = await axiosApi.post<{ data: OrderItem }>(
    `/api/v1/orders/${orderId}/document`,
    form,
    {
      onUploadProgress: (event) => {
        if (onProgress && event.total) {
          onProgress(Math.round((event.loaded / event.total) * 100))
        }
      },
    },
  )

  return data.data
}

export function orderDocumentUrl(orderId: number): string {
  return `/api/v1/orders/${orderId}/document`
}
