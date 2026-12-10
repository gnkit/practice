import { axiosApi } from '@/shared/api/axiosApi'
import type { AuthUser } from '@/features/auth/api/authApi'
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
  last_login_at?: string | null
  password_changed_at?: string | null
  course: number | null
  created_at: string | null
  roles: string[]
  role_labels?: Record<string, string>
  group?: { id: number; name: string; code: string } | null
  program?: { id: number; code: string; name: string } | null
  program_group?: { id: number; code: string; name: string } | null
  institution?: { id: number; name: string } | null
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
    program_id?: number | string
    program_group_id?: number | string
    course?: number | string
  }
}

export interface IssuedInvitation {
  id: number
  delivery: 'email'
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

export async function changeUserRoles(
  id: number,
  payload: { roles: string[]; reason: string; confirm?: boolean },
): Promise<AdminUser> {
  const { data } = await axiosApi.put<{ data: AdminUser }>(`/api/v1/users/${id}/roles`, payload)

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

export async function resetUserPassword(id: number): Promise<void> {
  await axiosApi.post(`/api/v1/users/${id}/password-reset`)
}

export async function issueInvitation(id: number): Promise<IssuedInvitation> {
  const { data } = await axiosApi.post<{ data: IssuedInvitation }>(
    `/api/v1/users/${id}/invitations`,
  )

  return data.data
}

export async function resendInvitation(id: number): Promise<IssuedInvitation> {
  const { data } = await axiosApi.post<{ data: IssuedInvitation }>(
    `/api/v1/users/${id}/invitations/resend`,
  )

  return data.data
}

export type { Paginated, PaginationMeta }

export interface UserProfilePayload {
  last_name?: string | null
  first_name?: string | null
  middle_name?: string | null
  email?: string | null
  faculty_id?: number | null
  department_id?: number | null
  program_id?: number | null
  program_group_id?: number | null
  group_id?: number | null
  institution_id?: number | null
  course?: number | null
}

export async function updateUser(id: number, payload: UserProfilePayload): Promise<AdminUser> {
  const { data } = await axiosApi.patch<{ data: AdminUser }>(`/api/v1/users/${id}`, payload)

  return data.data
}

export async function updateOwnProfile(payload: { email?: string | null }): Promise<AuthUser> {
  const { data } = await axiosApi.patch<{ data: AuthUser }>('/api/v1/auth/me', payload)

  return data.data
}

export interface CreateUserPayload extends UserProfilePayload {
  iin: string
  roles: string[]
}

export async function createUser(payload: CreateUserPayload): Promise<AdminUser> {
  const { data } = await axiosApi.post<{ data: AdminUser }>('/api/v1/users', payload)

  return data.data
}
