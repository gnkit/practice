import { axiosApi } from '@/shared/api/axiosApi'
import type { Paginated } from '@/features/reference-data/api/referenceApi'

export type OrdersResource = 'practice-types' | 'institutions' | 'orders' | 'assignments'

export interface PracticeTypeItem {
  id: number
  code: string
  name: string
  name_ru: string
  name_kz: string | null
  name_en: string | null
  is_active: boolean
  created_at: string | null
}

export interface InstitutionItem {
  id: number
  name: string
  name_ru: string
  name_kz: null
  name_en: null
  bin: string | null
  region: string | null
  address: string | null
  created_at: string | null
}

export interface OrderItem {
  id: number
  number: string
  order_date: string
  faculty_id: number | null
  faculty?: { id: number; name: string } | null
  default_starts_on: string | null
  default_ends_on: string | null
  has_document: boolean
  assignments_count: number
  created_at: string | null
}

export interface ReviewerItem {
  id: number
  user_id: number
  user?: { id: number; full_name: string; iin: string | null } | null
  label: string
  reviewer_name: string
  reviewer_position: string | null
  reviewer_degree: string | null
  reviewer_organization: string | null
  status: string
  grade: number | null
  comment: string | null
  graded_at: string | null
}

export interface AssignmentItem {
  id: number
  section_label: string | null
  order?: { id: number; number: string; order_date: string } | null
  student?: { id: number; full_name: string; iin: string | null } | null
  practice_type?: { id: number; code: string; name: string } | null
  program_id: number | null
  program_code: string | null
  program_name: string | null
  group?: { id: number; code: string } | null
  group_name: string | null
  course: number
  language: string
  starts_on: string
  ends_on: string
  submission_deadline: string | null
  place_name: string
  institution?: { id: number; name: string } | null
  note: string | null
  status: string
  reviewers: ReviewerItem[]
  created_at: string | null
}

export interface OrdersQuery {
  page?: number
  perPage?: number
  q?: string
  filter?: Record<string, number | string | undefined>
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
  resource: OrdersResource,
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

export async function uploadOrderDocument(orderId: number, file: File): Promise<OrderItem> {
  const form = new FormData()
  form.append('file', file)

  const { data } = await axiosApi.post<{ data: OrderItem }>(
    `/api/v1/orders/${orderId}/document`,
    form,
  )

  return data.data
}

export function orderDocumentUrl(orderId: number): string {
  return `/api/v1/orders/${orderId}/document`
}

export const assignmentStatusLabels: Record<string, string> = {
  active: 'Активно',
  completed: 'Завершено',
  cancelled: 'Отменено',
}

export const reviewerLabelLabels: Record<string, string> = {
  supervisor: 'Руководитель',
  subject_teacher: 'Предметник',
  class_teacher: 'Классный руководитель',
  other: 'Другое',
}

export const languageLabels: Record<string, string> = {
  kz: 'Казахский',
  ru: 'Русский',
  en: 'Английский',
}
