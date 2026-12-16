import { axiosApi } from '@/shared/api/axiosApi'
import type { Paginated } from '@/features/reference-data/api/referenceApi'
import { listUsers } from '@/features/users/api/usersApi'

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
  contract_number: string | null
  contract_starts_on: string | null
  contract_ends_on: string | null
  quota: number | null
  can_delete: boolean
  created_at: string | null
}

export interface ApprovalRouteStep {
  role: string
  user_id: number | null
  user_name?: string | null | undefined
}

export interface OrderApprovalItem {
  id: number
  round: number
  step: number
  role: string
  decision: 'pending' | 'approved' | 'returned' | 'withdrawn'
  user_id: number | null
  user_name: string | null
  acted_by_id: number | null
  acted_by_name: string | null
  comment: string | null
  decided_at: string | null
}

export interface OrderPeriodItem {
  id: number
  starts_on: string
  ends_on: string
}

export interface OrderItem {
  id: number
  number: string | null
  type: 'direction' | 'base_change' | 'extension' | 'dismissal'
  status: 'draft' | 'on_approval' | 'approved' | 'signed'
  faculty_id: number | null
  department_id: number | null
  academic_year: string | null
  semester: number | null
  practice_type_id: number | null
  practice_type?: { id: number; code: string; name: string } | null | undefined
  faculty?: { id: number; name: string } | null | undefined
  department?: { id: number; name: string } | null | undefined
  period_starts_on?: string | null | undefined
  period_ends_on?: string | null | undefined
  locale: 'kk' | 'ru'
  title: string | null
  registered_at: string | null
  document_status: 'none' | 'queued' | 'processing' | 'ready' | 'failed'
  document_error: string | null
  has_document: boolean
  has_docx: boolean
  has_pdf: boolean
  document_generated_at?: string | null | undefined
  document_stale?: boolean | undefined
  assignments_count: number
  students_count: number
  sections_count: number
  can_edit: boolean
  can_delete: boolean
  approval_route?: ApprovalRouteStep[] | null | undefined
  approval_round?: number | undefined
  current_approver_role?: string | null | undefined
  current_approver_name?: string | null | undefined
  can_submit?: boolean | undefined
  can_approve?: boolean | undefined
  can_return?: boolean | undefined
  can_sign?: boolean | undefined
  can_withdraw?: boolean | undefined
  can_reopen?: boolean | undefined
  can_revert_sign?: boolean | undefined
  author?: { id: number; full_name: string } | null | undefined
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

export interface WeekConfirmationItem {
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
  confirmations: WeekConfirmationItem[]
  confirmed: boolean
  can_confirm: boolean
  can_remove_confirmation: boolean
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

export interface OrderAssignmentPayload {
  section_id?: number | undefined
  group_id?: number | undefined
}

export interface OrderGroupBlockPayload {
  student_ids: number[]
  institution_id: number
  extra_institution_ids?: number[] | undefined
  place_label: string
  tutor_id: number
  supervisor_label: string
}

export interface OrderAssignmentRow extends BulkPreviewRow {
  institution_id: number | null
  tutor_id: number | null
  starts_on: string | null
  ends_on: string | null
  place_label?: string | null | undefined
  supervisor_label?: string | null | undefined
}

export interface OrderAssignmentPreview {
  students: OrderAssignmentRow[]
  summary: { create: number; skip: number; warning: number; weeks: number }
}

export interface OrderAssignmentCreated {
  assignment_id: number
  diary_id: number
  student: AssignmentPerson
  institution_id: number
  tutor_id: number
  starts_on: string
  ends_on: string
}

export interface OrderAssignmentResult {
  created: OrderAssignmentCreated[]
  skipped: OrderAssignmentRow[]
  warnings: OrderAssignmentRow[]
  remaining: number
  summary: { create: number; skip: number; warning: number; weeks: number; remaining: number }
}

export interface BulkAssignmentUpdatePayload {
  ids: number[]
  institution_id?: number | undefined
  tutor_id?: number | undefined
  reason?: string | undefined
  confirm?: boolean | undefined
}

export interface BulkAssignmentUpdateRow {
  id: number
  student_id: number | null
  student_name: string | null
  order_id: number | null
  order_number: string | null
  institution_id: number | null
  tutor_id: number | null
  starts_on: string | null
  ends_on: string | null
  published: boolean
  status: 'ready' | 'skipped' | 'updated'
  code: string | null
  message: string | null
}

export interface BulkAssignmentUpdatePreview {
  assignments: BulkAssignmentUpdateRow[]
  summary: { ready: number; skipped: number }
}

export interface BulkAssignmentUpdateResult {
  updated: BulkAssignmentUpdateRow[]
  skipped: BulkAssignmentUpdateRow[]
  summary: { updated: number; skipped: number }
}

export interface OrdersQuery {
  page?: number | undefined
  perPage?: number | undefined
  q?: string | undefined
  sort?: string | undefined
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

  if (query.sort) {
    params.sort = query.sort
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

export async function previewOrderAssignments(
  orderId: number,
  payload: OrderAssignmentPayload,
): Promise<OrderAssignmentPreview> {
  const { data } = await axiosApi.post<{ data: OrderAssignmentPreview }>(
    `/api/v1/orders/${orderId}/assignments/preview`,
    payload,
  )

  return data.data
}

export async function createOrderAssignments(
  orderId: number,
  payload: OrderAssignmentPayload,
): Promise<OrderAssignmentResult> {
  const { data } = await axiosApi.post<{ data: OrderAssignmentResult }>(
    `/api/v1/orders/${orderId}/assignments`,
    payload,
  )

  return data.data
}

export async function previewBulkAssignmentUpdate(
  payload: BulkAssignmentUpdatePayload,
): Promise<BulkAssignmentUpdatePreview> {
  const { data } = await axiosApi.post<{ data: BulkAssignmentUpdatePreview }>(
    '/api/v1/assignments/bulk-update/preview',
    payload,
  )

  return data.data
}

export async function applyBulkAssignmentUpdate(
  payload: BulkAssignmentUpdatePayload,
): Promise<BulkAssignmentUpdateResult> {
  const { data } = await axiosApi.post<{ data: BulkAssignmentUpdateResult }>(
    '/api/v1/assignments/bulk-update',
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

export async function confirmWeek(
  weekId: number,
  comment?: string | undefined | undefined,
): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.put<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/confirmation`,
    { comment: comment && comment !== '' ? comment : null },
  )

  return data.data
}

export async function removeWeekConfirmation(weekId: number): Promise<DiaryWeekItem> {
  const { data } = await axiosApi.delete<{ data: DiaryWeekItem }>(
    `/api/v1/diary-weeks/${weekId}/confirmation`,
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

export interface OrderSectionItem {
  id: number
  sort_order: number
  number_label: string | null
  body: string | null
  starts_on: string | null
  ends_on: string | null
  groups: OrderGroupItem[]
}

export interface OrderGroupItem {
  id: number
  sort_order: number
  group_id: number
  group_label: string
  students: OrderGroupStudentItem[]
  program?: { id: number; code: string; name: string } | null
}

export interface OrderGroupStudentItem {
  id: number
  row_no: number
  student_id: number
  student_name?: string
  institution_id: number | null
  place_label: string
  tutor_id: number | null
  tutor_name?: string | null
  supervisor_label: string
}

export interface OrderDetailItem extends OrderItem {
  preamble: string | null
  basis: string | null
  signatory_label: string | null
  sections: OrderSectionItem[]
  approvals?: OrderApprovalItem[] | undefined
}

export interface OrderHeaderPayload {
  type: OrderItem['type']
  number?: string | null | undefined
  registered_at?: string | null | undefined
  faculty_id?: number | null | undefined
  department_id?: number | null | undefined
  academic_year?: string | null | undefined
  semester?: number | null | undefined
  practice_type_id?: number | null | undefined
  locale: 'kk' | 'ru'
  title: string
  preamble: string
  basis?: string | null | undefined
  signatory_label: string
  approval_route?: ApprovalRouteStep[] | null | undefined
}

export interface OrderWarning {
  code: string
  message: string
  student_id?: number
  student_name?: string | null
  section_id?: number
  institution_id?: number
  institution_name?: string | null
}

export async function getOrderDetail(id: number): Promise<OrderDetailItem> {
  const { data } = await axiosApi.get<{ data: OrderDetailItem }>(`/api/v1/orders/${id}`)

  return data.data
}

export async function createOrder(payload: OrderHeaderPayload): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>('/api/v1/orders', payload)

  return data.data
}

export async function updateOrder(
  id: number,
  payload: Partial<OrderHeaderPayload>,
): Promise<OrderDetailItem> {
  const { data } = await axiosApi.patch<{ data: OrderDetailItem }>(`/api/v1/orders/${id}`, payload)

  return data.data
}

export interface OrderSectionUpdatePayload {
  number_label?: string | null
  body?: string | null
  starts_on?: string | null
  ends_on?: string | null
}

export async function updateOrderSection(
  orderId: number,
  sectionId: number,
  payload: OrderSectionUpdatePayload,
): Promise<OrderSectionItem> {
  const { data } = await axiosApi.patch<{ data: OrderSectionItem }>(
    `/api/v1/orders/${orderId}/sections/${sectionId}`,
    payload,
  )

  return data.data
}

export async function updateOrderGroup(
  orderId: number,
  sectionId: number,
  groupId: number,
  payload: { group_label: string },
): Promise<OrderGroupItem> {
  const { data } = await axiosApi.patch<{ data: OrderGroupItem }>(
    `/api/v1/orders/${orderId}/sections/${sectionId}/groups/${groupId}`,
    payload,
  )

  return data.data
}

export async function deleteOrderSection(orderId: number, sectionId: number): Promise<void> {
  await axiosApi.delete(`/api/v1/orders/${orderId}/sections/${sectionId}`)
}

export async function deleteOrderGroup(
  orderId: number,
  sectionId: number,
  groupId: number,
): Promise<void> {
  await axiosApi.delete(`/api/v1/orders/${orderId}/sections/${sectionId}/groups/${groupId}`)
}

export async function deleteOrderStudent(
  orderId: number,
  groupId: number,
  rowId: number,
): Promise<void> {
  await axiosApi.delete(`/api/v1/orders/${orderId}/groups/${groupId}/students/${rowId}`)
}

export async function createOrderSection(
  orderId: number,
  payload: Record<string, unknown>,
): Promise<OrderSectionItem> {
  const { data } = await axiosApi.post<{ data: OrderSectionItem }>(
    `/api/v1/orders/${orderId}/sections`,
    payload,
  )

  return data.data
}

export async function createOrderGroup(
  orderId: number,
  sectionId: number,
  payload: Record<string, unknown>,
): Promise<OrderGroupItem> {
  const { data } = await axiosApi.post<{ data: OrderGroupItem }>(
    `/api/v1/orders/${orderId}/sections/${sectionId}/groups`,
    payload,
  )

  return data.data
}

export interface OrderGroupStudentsBlockPayload {
  student_ids: number[]
  institution_id: number
  extra_institution_ids?: number[] | undefined
  place_label: string
  tutor_id: number
  supervisor_label: string
}

export interface OrderGroupStudentsPayload {
  blocks: OrderGroupStudentsBlockPayload[]
}

/** Appends blocks (place/tutor + students) to an existing group atomically. */
export async function bulkAddOrderStudents(
  orderId: number,
  groupId: number,
  payload: OrderGroupStudentsPayload,
): Promise<OrderGroupStudentItem[]> {
  const { data } = await axiosApi.post<{ data: OrderGroupStudentItem[] }>(
    `/api/v1/orders/${orderId}/groups/${groupId}/students/bulk`,
    payload,
  )

  return data.data
}

export async function getInstitution(id: number): Promise<InstitutionItem> {
  const { data } = await axiosApi.get<{ data: InstitutionItem }>(`/api/v1/institutions/${id}`)

  return data.data
}

export interface OrderStudentUpdatePayload {
  place_label?: string
  supervisor_label?: string
  institution_id?: number
  tutor_id?: number
}

export async function updateOrderStudent(
  orderId: number,
  groupId: number,
  studentRowId: number,
  payload: OrderStudentUpdatePayload,
): Promise<OrderGroupStudentItem> {
  const { data } = await axiosApi.patch<{ data: OrderGroupStudentItem }>(
    `/api/v1/orders/${orderId}/groups/${groupId}/students/${studentRowId}`,
    payload,
  )

  return data.data
}

export interface GroupRosterStudent {
  id: number
  full_name: string
  iin: string | null
}

/** Loads the whole active-student roster of a group, 100 per request. */
export async function listGroupStudents(groupId: number): Promise<GroupRosterStudent[]> {
  const students: GroupRosterStudent[] = []
  let page = 1

  for (;;) {
    const result = await listUsers({
      page,
      perPage: 100,
      role: 'student',
      status: 'active',
      filter: { group_id: groupId },
    })

    students.push(
      ...result.data.map((user) => ({
        id: user.id,
        full_name: user.full_name,
        iin: user.iin,
      })),
    )

    const lastPage = result.meta?.last_page ?? page

    if (page >= lastPage) {
      break
    }

    page++
  }

  return students
}

export async function generateOrderDocument(orderId: number): Promise<void> {
  await axiosApi.post(`/api/v1/orders/${orderId}/document/generate`)
}

export async function signOrder(
  orderId: number,
  payload: { number: string; registered_at: string },
): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/sign`,
    payload,
  )

  return data.data
}

export async function submitOrder(orderId: number): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/submit`,
  )

  return data.data
}

export async function approveOrder(orderId: number, comment?: string): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/approve`,
    { comment: comment && comment !== '' ? comment : null },
  )

  return data.data
}

export async function returnOrder(orderId: number, comment: string): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/return`,
    { comment },
  )

  return data.data
}

export async function withdrawOrder(orderId: number): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/withdraw`,
  )

  return data.data
}

export async function reopenOrder(orderId: number, reason: string): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/reopen`,
    { reason },
  )

  return data.data
}

export async function revertSignOrder(orderId: number): Promise<OrderDetailItem> {
  const { data } = await axiosApi.post<{ data: OrderDetailItem }>(
    `/api/v1/orders/${orderId}/revert-sign`,
  )

  return data.data
}

export async function getOrderWarnings(orderId: number): Promise<OrderWarning[]> {
  const { data } = await axiosApi.get<{ data: { warnings: OrderWarning[] } }>(
    `/api/v1/orders/${orderId}/warnings`,
  )

  return data.data.warnings
}

export function orderGeneratedDocumentUrl(
  orderId: number,
  format: 'docx' | 'pdf' | 'scan',
): string {
  return `/api/v1/orders/${orderId}/document/${format}`
}

export function orderDocumentPreviewUrl(orderId: number): string {
  return `/api/v1/orders/${orderId}/document/pdf/preview`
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
