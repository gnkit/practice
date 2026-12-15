import type { Paginated } from '@/features/reference-data/api/referenceApi'
import { currentLocale } from '@/i18n'
import { axiosApi } from '@/shared/api/axiosApi'

export type ReportPath = 'performance' | 'grade-sheet' | 'faculty-progress'

export type ReportFilterKey =
  | 'order_id'
  | 'faculty_id'
  | 'department_id'
  | 'program_id'
  | 'group_id'
  | 'institution_id'
  | 'tutor_id'
  | 'status'
  | 'min_overdue'

export type ReportFilters = Partial<Record<ReportFilterKey, string | undefined>>

export interface ReportReviewer {
  id: number
  user_id: number
  full_name: string
  role: string
  role_label: string
  grade: number | null
}

export interface ReportPerson {
  id: number
  full_name: string
  iin: string | null
}

export interface ReportGroup {
  id: number
  code: string
  name: string
  course: number
}

export interface ReportNamed {
  id: number
  name: string
}

export interface ReportProgram {
  id: number
  code: string
  name: string
}

export interface ReportPeriod {
  starts_on: string
  ends_on: string
}

export interface ReportContext {
  student: ReportPerson
  group: ReportGroup | null
  program: ReportProgram | null
  department: ReportNamed | null
  faculty: ReportNamed | null
  course: number | null
  order: { id: number; number: string }
  institution: ReportNamed
  period: ReportPeriod
}

export interface PerformanceRow extends ReportContext {
  id: number
  total_weeks: number
  past_weeks: number
  overdue_weeks: number
  without_report: number
  submitted_weeks: number
  checked_weeks: number
  draft_weeks: number
  reviewers: ReportReviewer[]
  average: number | null
  final_grade: number | null
  status: string
}

export interface GradeSheetRow extends ReportContext {
  id: number
  reviewers: ReportReviewer[]
  average: number | null
  final_grade: number | null
  status: string
  published: boolean
}

export interface FacultyProgressRow {
  faculty: ReportNamed | null
  students: number
  diaries: number
  weeks: number
  past_weeks: number
  submitted: number
  checked: number
  overdue: number
  without_report: number
  progress: number
  published: number
  average: number | null
  success: number
}

export interface ReportFilterOptions {
  faculties: ReportNamed[]
  departments: { id: number; faculty_id: number; name: string }[]
  programs: { id: number; department_id: number; code: string; name: string }[]
  groups: { id: number; program_id: number; code: string; name: string; course: number }[]
  orders: { id: number; number: string }[]
  institutions: ReportNamed[]
  tutors: { id: number; full_name: string }[]
  statuses: { value: string; label: string }[]
}

export function buildReportParams(
  filters: ReportFilters,
  page?: number | undefined,
  perPage?: number | undefined,
): Record<string, string | number> {
  const params: Record<string, string | number> = {}

  if (page !== undefined) {
    params.page = page
  }

  if (perPage !== undefined) {
    params.per_page = perPage
  }

  for (const [key, value] of Object.entries(filters)) {
    if (value !== undefined && value !== '') {
      params[key] = value
    }
  }

  return params
}

export async function listReport<T>(
  path: ReportPath,
  filters: ReportFilters,
  page: number,
  perPage?: number | undefined,
): Promise<Paginated<T>> {
  const { data } = await axiosApi.get<Paginated<T>>(`/api/v1/reports/${path}`, {
    params: buildReportParams(filters, page, perPage),
  })

  return data
}

export async function fetchReportFilters(): Promise<ReportFilterOptions> {
  const { data } = await axiosApi.get<{ data: ReportFilterOptions }>('/api/v1/reports/filters')

  return data.data
}

export interface ReportExportStatus {
  id: number
  report: ReportPath
  status: 'pending' | 'processing' | 'completed' | 'failed'
  rows: number
  error: string | null
  download_url: string | null
  created_at: string | null
}

export async function createReportExport(
  path: ReportPath,
  filters: ReportFilters,
): Promise<ReportExportStatus> {
  const { data } = await axiosApi.post<{ data: ReportExportStatus }>(
    `/api/v1/reports/${path}/exports`,
    buildReportParams(filters),
  )

  return data.data
}

export async function fetchReportExport(id: number): Promise<ReportExportStatus> {
  const { data } = await axiosApi.get<{ data: ReportExportStatus }>(
    `/api/v1/reports/exports/${id}`,
    { skipAuthRedirect: true },
  )

  return data.data
}

export function reportExportUrl(path: ReportPath, filters: ReportFilters): string {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries(buildReportParams(filters))) {
    params.set(key, String(value))
  }

  // The sync xlsx is a plain browser navigation, so the axios Accept-Language
  // interceptor never runs. Send the SPA locale explicitly; the backend gives
  // ?locale= priority over Accept-Language.
  params.set('locale', currentLocale())

  const query = params.toString()
  const base = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '')

  return `${base}/api/v1/reports/${path}/export${query ? `?${query}` : ''}`
}
