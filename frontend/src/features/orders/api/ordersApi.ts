import { axiosApi } from '@/shared/api/axiosApi'
import type { Paginated } from '@/features/reference-data/api/referenceApi'

export type OrdersResource = 'practice-types' | 'institutions' | 'orders' | 'assignments'

export interface PracticeTypeItem {
  id: number
  name: string
  name_ru: string
  name_kz: string | null
  name_en: string | null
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
  has_document: boolean
  assignments_count: number
  created_at: string | null
}

export interface ReviewerItem {
  id: number
  user_id: number
  user?: { id: number; full_name: string; iin: string | null } | null
}

export interface AssignmentItem {
  id: number
  order?: { id: number; number: string } | null
  student?: { id: number; full_name: string; iin: string | null } | null
  institution?: { id: number; name: string } | null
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

export async function cancelAssignment(id: number, reason: string): Promise<void> {
  await axiosApi.post(`/api/v1/assignments/${id}/cancel`, { reason })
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
