import { axiosApi } from '@/shared/api/axiosApi'

export type SettingType = 'int' | 'bool' | 'string' | 'json'

export interface SettingField {
  key: string
  label: string
  hint: string | null
  type: SettingType
  value: unknown
}

export interface SettingGroup {
  key: string
  label: string
  settings: SettingField[]
}

export async function listSettings(): Promise<SettingGroup[]> {
  const { data } = await axiosApi.get<{ data: SettingGroup[] }>('/api/v1/settings')

  return data.data
}

export async function updateSettings(
  values: Record<string, unknown>,
): Promise<SettingGroup[]> {
  const { data } = await axiosApi.put<{ data: SettingGroup[] }>('/api/v1/settings', {
    settings: values,
  })

  return data.data
}

/**
 * Only changed settings are sent, so a concurrent admin edit of another
 * field is not silently overwritten.
 */
export function changedSettings(
  groups: SettingGroup[],
  changes: Record<string, unknown>,
): Record<string, unknown> {
  const payload: Record<string, unknown> = {}

  for (const group of groups) {
    for (const field of group.settings) {
      if (field.key in changes) {
        payload[field.key] = changes[field.key]
      }
    }
  }

  return payload
}

export function valueOf(field: SettingField, changes: Record<string, unknown>): unknown {
  return field.key in changes ? changes[field.key] : field.value
}
