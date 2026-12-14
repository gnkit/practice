import { axiosApi } from '@/shared/api/axiosApi'

export type ReferenceResource =
  | 'faculties'
  | 'departments'
  | 'programs'
  | 'program-groups'
  | 'groups'
  | 'institutions'
  | 'academic-years'
  | 'practice-types'

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface Paginated<T> {
  data: T[]
  meta: PaginationMeta
}

/** Minimum shape the generic reference form needs (the dialog title). */
export interface ReferenceEntity {
  id: number
  name: string
}

export interface NamedEntity extends ReferenceEntity {
  name_ru: string
  name_kk: string | null
  name_en: string | null
  created_at: string | null
  updated_at?: string | null | undefined
}

export interface AcademicYear extends ReferenceEntity {
  year: string
  starts_on: string
  ends_on: string
  created_at: string | null
  updated_at?: string | null | undefined
}

export interface PracticeType extends NamedEntity {
  code: string
}

export type Faculty = NamedEntity

export type Department = NamedEntity & {
  faculty_id: number
  faculty?: { id: number; name: string } | undefined
}

export type ProgramGroup = NamedEntity & {
  code: string
  department_id: number | null
  department?: { id: number; name: string } | null | undefined
}

export type Program = NamedEntity & {
  code: string
  level: 'bachelor' | 'master' | 'phd' | null
  department_id: number
  department?: { id: number; name: string } | undefined
  program_group_id: number | null
  program_group?: { id: number; code: string; name: string } | null | undefined
}

export type Group = NamedEntity & {
  code: string
  course: number
  language: string
  program_id: number
  program?: { id: number; code: string; name: string } | undefined
}

export type Institution = {
  id: number
  name: string
}

export interface ReferenceListQuery {
  page?: number | undefined
  perPage?: number | undefined
  q?: string | undefined
  sort?: string | undefined
  filter?: Record<string, number | string | null | undefined> | undefined
}

export function buildReferenceParams(query: ReferenceListQuery): Record<string, string | number> {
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
    if (value !== undefined && value !== null && value !== '') {
      params[`filter[${key}]`] = value
    }
  }

  return params
}

export async function listReference<T>(
  resource: ReferenceResource,
  query: ReferenceListQuery,
): Promise<Paginated<T>> {
  const { data } = await axiosApi.get<Paginated<T>>(`/api/v1/${resource}`, {
    params: buildReferenceParams(query),
  })

  return data
}

export async function createReference<T>(
  resource: ReferenceResource,
  payload: Record<string, unknown>,
): Promise<T> {
  const { data } = await axiosApi.post<{ data: T }>(`/api/v1/${resource}`, payload)

  return data.data
}

export async function updateReference<T>(
  resource: ReferenceResource,
  id: number,
  payload: Record<string, unknown>,
): Promise<T> {
  const { data } = await axiosApi.patch<{ data: T }>(`/api/v1/${resource}/${id}`, payload)

  return data.data
}

export async function deleteReference(resource: ReferenceResource, id: number): Promise<void> {
  await axiosApi.delete(`/api/v1/${resource}/${id}`)
}
