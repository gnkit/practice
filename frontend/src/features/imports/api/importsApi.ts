import { PERMISSIONS } from '@/lib/permissions'
import { axiosApi } from '@/shared/api/axiosApi'

export type ImportType = 'students' | 'teachers'
export type ImportRowAction = 'create' | 'update' | 'error'

export interface ImportRow {
  line: number
  iin: string
  full_name: string
  action: ImportRowAction
  errors: string[]
}

export interface ImportCounts {
  created: number
  updated: number
  skipped: number
  errors: number
}

export interface ImportBatch {
  id: number
  type: ImportType
  file_name: string
  status: 'previewed' | 'committed' | 'failed'
  counts: ImportCounts | null
  rows: ImportRow[] | null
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

export const importTypeLabels: Record<ImportType, string> = {
  students: 'Студенты',
  teachers: 'Преподаватели',
}

export const actionLabels: Record<ImportRowAction, string> = {
  create: 'Создать',
  update: 'Обновить',
  error: 'Ошибка',
}

export function canImport(permissions: string[]): boolean {
  return permissions.includes(PERMISSIONS.usersImport)
}
