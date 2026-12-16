import i18n from '@/i18n'
import { axiosApi, initCsrf } from '@/shared/api/axiosApi'

export type UserStatus = 'pending' | 'active' | 'blocked'

/** Active-role scope returned by `GET /auth/me` and auth responses. */
export type ActiveRoleScope = 'global' | 'faculty' | 'department' | 'placement'

export interface AuthUser {
  id: number
  iin: string | null
  last_name: string | null
  first_name: string | null
  middle_name: string | null
  full_name: string
  email: string | null
  status: UserStatus
  auth_provider: string
  must_change_password: boolean
  last_login_at?: string | null | undefined
  password_changed_at?: string | null | undefined
  course: number | null
  roles: string[]
  role_labels: Record<string, string>
  active_role: string | null
  active_role_label: string | null
  active_role_scope: ActiveRoleScope | null
  permissions: string[]
}

interface UserEnvelope {
  data: { user: AuthUser }
}

export interface LoginPayload {
  iin: string
  password: string
}

export interface ChangePasswordPayload {
  current_password: string
  password: string
  password_confirmation: string
}

function readUser(payload: unknown): AuthUser {
  const envelope = payload as { data?: { user?: AuthUser } } | null
  const user = envelope?.data?.user

  if (!user) {
    throw new Error(i18n.t('auth.errors.unexpectedResponse'))
  }

  return user
}

export async function login(payload: LoginPayload): Promise<AuthUser> {
  await initCsrf()
  const { data } = await axiosApi.post<UserEnvelope>('/api/v1/auth/login', payload)

  return readUser(data)
}

export async function fetchMe(): Promise<AuthUser> {
  const { data } = await axiosApi.get<UserEnvelope>('/api/v1/auth/me')

  return readUser(data)
}

export async function setPasswordByToken(payload: {
  token: string
  password: string
  password_confirmation: string
}): Promise<AuthUser | null> {
  await initCsrf()
  const { data } = await axiosApi.post<{ data?: { user?: AuthUser } }>(
    '/api/v1/auth/set-password',
    payload,
  )

  // Activation logs the user in and returns the user; a reset link only
  // changes the password and sends the user back to /login.
  return data.data?.user ?? null
}

export async function switchActiveRole(role: string): Promise<AuthUser> {
  await initCsrf()
  const { data } = await axiosApi.put<UserEnvelope>('/api/v1/auth/active-role', { role })

  return readUser(data)
}

export async function changePassword(payload: ChangePasswordPayload): Promise<void> {
  await initCsrf()
  await axiosApi.post('/api/v1/auth/password', payload)
}

export async function logout(): Promise<void> {
  await initCsrf()
  await axiosApi.post('/api/v1/auth/logout')
}
