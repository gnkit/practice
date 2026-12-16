import { axiosApi } from '@/shared/api/axiosApi'
import type { Paginated } from '@/features/reference-data/api/referenceApi'

export interface AuditLogUser {
  id: number
  full_name: string
  email: string | null
}

export interface AuditLogEntry {
  id: number
  created_at: string | null
  action: string
  entity_type: string
  entity_id: number | null
  user: AuditLogUser | null
  before: Record<string, unknown> | null
  after: Record<string, unknown> | null
  ip: string | null
  user_agent: string | null
  request_id: string | null
}

export interface AuditLogsFilters {
  action?: string | undefined
  entity_type?: string | undefined
  entity_id?: string | number | undefined
  user_id?: string | number | undefined
  request_id?: string | undefined
  date_from?: string | undefined
  date_to?: string | undefined
}

export interface AuditLogsQuery {
  page?: number | undefined
  perPage?: number | undefined
  filter?: AuditLogsFilters | undefined
}

export function buildAuditParams(query: AuditLogsQuery): Record<string, string | number> {
  const params: Record<string, string | number> = {
    page: query.page ?? 1,
    per_page: query.perPage ?? 20,
  }

  for (const [key, value] of Object.entries(query.filter ?? {})) {
    if (value !== undefined && value !== null && value !== '') {
      params[`filter[${key}]`] = value
    }
  }

  return params
}

export async function fetchAuditLogs(query: AuditLogsQuery): Promise<Paginated<AuditLogEntry>> {
  const { data } = await axiosApi.get<Paginated<AuditLogEntry>>('/api/v1/audit-logs', {
    params: buildAuditParams(query),
  })

  return data
}
