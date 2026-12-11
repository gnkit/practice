import i18n from '@/i18n'
import { PERMISSIONS } from '@/lib/permissions'
import { axiosApi } from '@/shared/api/axiosApi'

export type ImportType = 'students' | 'teachers'
export type ImportRowAction = 'create' | 'update' | 'error'

export interface ImportRow {
  line: number
  iin: string
  full_name: string
  action: ImportRowAction
  reason?: string | null | undefined
  errors: string[]
}

export interface ImportCounts {
  created: number
  updated: number
  skipped: number
  errors: number
}

export type ImportStatus = 'queued' | 'processing' | 'previewed' | 'committed' | 'failed'

export interface ImportBatch {
  id: number
  type: ImportType
  file_name: string
  status: ImportStatus
  counts: ImportCounts | null
  rows: ImportRow[] | null
  rows_total: number
  rows_truncated: boolean
  error: string | null
  created_at: string | null
  created_by: string | null
}

export async function previewImport(type: ImportType, file: File): Promise<ImportBatch> {
  const form = new FormData()
  form.append('file', file)

  const { data } = await axiosApi.post<{ data: ImportBatch }>(`/api/v1/imports/${type}`, form)

  return data.data
}

export async function commitImport(id: number): Promise<ImportBatch> {
  const { data } = await axiosApi.post<{ data: ImportBatch }>(`/api/v1/imports/${id}/commit`)

  return data.data
}

export async function fetchImport(id: number): Promise<ImportBatch> {
  const { data } = await axiosApi.get<{ data: ImportBatch }>(`/api/v1/imports/${id}`, {
    skipAuthRedirect: true,
  })

  return data.data
}

export function importTypeLabels(): Record<ImportType, string> {
  return {
    students: i18n.t('imports.types.students'),
    teachers: i18n.t('imports.types.teachers'),
  }
}

export function actionLabels(): Record<ImportRowAction, string> {
  return {
    create: i18n.t('imports.actions.create'),
    update: i18n.t('imports.actions.update'),
    error: i18n.t('imports.actions.error'),
  }
}

export function canImport(permissions: string[]): boolean {
  return permissions.includes(PERMISSIONS.usersImport)
}
