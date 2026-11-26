import { axiosApi } from '@/shared/api/axiosApi'
import type { PaginationMeta, Paginated } from '@/features/reference-data/api/referenceApi'

export type UserStatus = 'pending' | 'active' | 'blocked'

export interface AdminUser {
  id: number
  iin: string | null
  last_name: string | null
  first_name: string | null
  middle_name: string | null
  full_name: string
  email: string | null
  status: UserStatus
  must_change_password: boolean
  created_at: string | null
  roles: string[]
  role_labels?: Record<string, string>
  group?: { id: number; name: string; code: string } | null
  scopes?: { id: number; scope_type: 'faculty' | 'department'; scope_id: number }[]
  department?: { id: number; name: string } | null
  faculty?: { id: number; name: string } | null
}

export interface UsersQuery {
  page?: number
  perPage?: number
  q?: string
  sort?: string
  role?: string
  status?: string
  filter?: {
    group_id?: number | string
    faculty_id?: number | string
    department_id?: number | string
  }
}

export interface IssuedInvitation {
  id: number
  code: string | null
  delivery: 'email' | 'staff_code'
  expires_at: string | null
}

export function buildUserParams(query: UsersQuery): Record<string, string | number> {
  const params: Record<string, string | number> = {
    page: query.page ?? 1,
    per_page: query.perPage ?? 20,
  }

  if (query.q) params.q = query.q
  if (query.sort) params.sort = query.sort
  if (query.role) params['filter[role]'] = query.role
  if (query.status) params['filter[status]'] = query.status

  for (const [key, value] of Object.entries(query.filter ?? {})) {
    if (value !== undefined && value !== '') {
      params[`filter[${key}]`] = value
    }
  }

  return params
}

export async function listUsers(query: UsersQuery): Promise<Paginated<AdminUser>> {
  const { data } = await axiosApi.get<Paginated<AdminUser>>('/api/v1/users', {
    params: buildUserParams(query),
  })

  return data
}

export async function changeUserRole(
  id: number,
  payload: { role: string; reason: string; confirm?: boolean },
): Promise<AdminUser> {
  const { data } = await axiosApi.post<{ data: AdminUser }>(`/api/v1/users/${id}/role`, payload)

  return data.data
}

export async function blockUser(id: number): Promise<AdminUser> {
  const { data } = await axiosApi.post<{ data: AdminUser }>(`/api/v1/users/${id}/block`)

  return data.data
}

export async function unblockUser(id: number): Promise<AdminUser> {
  const { data } = await axiosApi.post<{ data: AdminUser }>(`/api/v1/users/${id}/unblock`)

  return data.data
}

export async function issueInvitation(
  id: number,
  delivery?: 'email' | 'code',
): Promise<IssuedInvitation> {
  const { data } = await axiosApi.post<{ data: IssuedInvitation }>(
    `/api/v1/users/${id}/invitations`,
    delivery ? { delivery } : {},
  )

  return data.data
}

export async function resendInvitation(
  id: number,
  delivery?: 'email' | 'code',
): Promise<IssuedInvitation> {
  const { data } = await axiosApi.post<{ data: IssuedInvitation }>(
    `/api/v1/users/${id}/invitations/resend`,
    delivery ? { delivery } : {},
  )

  return data.data
}

export type { Paginated, PaginationMeta }

export interface UserScopeInput {
  scope_type: 'faculty' | 'department'
  scope_id: number
}

export interface UserProfilePayload {
  last_name?: string | null
  first_name?: string | null
  middle_name?: string | null
  email?: string | null
  faculty_id?: number | null
  department_id?: number | null
  group_id?: number | null
}

export async function updateUser(id: number, payload: UserProfilePayload): Promise<AdminUser> {
  const { data } = await axiosApi.patch<{ data: AdminUser }>(`/api/v1/users/${id}`, payload)

  return data.data
}

export async function updateUserScopes(
  id: number,
  scopes: UserScopeInput[],
): Promise<AdminUser> {
  const { data } = await axiosApi.put<{ data: AdminUser }>(`/api/v1/users/${id}/scopes`, {
    scopes,
  })

  return data.data
}

export async function updateOwnProfile(payload: {
  email?: string | null
}): Promise<AdminUser> {
  const { data } = await axiosApi.patch<{ data: AdminUser }>('/api/v1/auth/me', payload)

  return data.data
}

export interface CreateUserPayload extends UserProfilePayload {
  iin: string
  role: string
}

export async function createUser(payload: CreateUserPayload): Promise<AdminUser> {
  const { data } = await axiosApi.post<{ data: AdminUser }>('/api/v1/users', payload)

  return data.data
}
