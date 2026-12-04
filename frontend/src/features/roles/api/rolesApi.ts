import { axiosApi } from '@/shared/api/axiosApi'

export interface Role {
  id: number
  name: string
  label: string
  is_system: boolean
  users_count: number
  permissions: string[]
  /**
   * Server-driven guardrails (092): the permissions this role is allowed to
   * receive. The SPA must not decide this on its own.
   */
  grantable_permissions: string[]
}

export type RoleFamily = 'admin' | 'student' | 'external' | 'staff'

export interface RoleOption {
  name: string
  label: string
  family: RoleFamily
  combinable: boolean
}

/** A role option shaped for pickers: name and label become value and label. */
export interface RoleChoice {
  value: string
  label: string
  family: RoleFamily
  combinable: boolean
}

export interface PermissionItem {
  name: string
  label: string
}

export interface PermissionGroup {
  key: string
  label: string
  permissions: PermissionItem[]
}

export async function listRoles(): Promise<Role[]> {
  const { data } = await axiosApi.get<{ data: Role[] }>('/api/v1/roles')

  return data.data
}

export async function listRoleOptions(): Promise<RoleOption[]> {
  const { data } = await axiosApi.get<{ data: RoleOption[] }>('/api/v1/roles/options')

  return data.data
}

export async function listPermissionGroups(): Promise<PermissionGroup[]> {
  const { data } = await axiosApi.get<{ data: PermissionGroup[] }>('/api/v1/permissions')

  return data.data
}

export async function createRole(payload: { name: string }): Promise<Role> {
  const { data } = await axiosApi.post<{ data: Role }>('/api/v1/roles', payload)

  return data.data
}

export async function updateRole(id: number, payload: { name: string }): Promise<Role> {
  const { data } = await axiosApi.patch<{ data: Role }>(`/api/v1/roles/${id}`, payload)

  return data.data
}

export async function deleteRole(id: number): Promise<void> {
  await axiosApi.delete(`/api/v1/roles/${id}`)
}

export async function saveMatrix(matrix: Record<string, string[]>): Promise<void> {
  await axiosApi.put('/api/v1/roles/matrix', { matrix })
}

export function samePermissions(left: string[], right: string[]): boolean {
  if (left.length !== right.length) {
    return false
  }

  const sortedLeft = [...left].sort()
  const sortedRight = [...right].sort()

  return sortedLeft.every((value, index) => value === sortedRight[index])
}

export function togglePermission(list: string[], permission: string): string[] {
  return list.includes(permission)
    ? list.filter((item) => item !== permission)
    : [...list, permission]
}
