import { useQuery } from '@tanstack/react-query'
import { toApiError } from '@/lib/api-error'
import { fetchAuditLogs, type AuditLogsQuery } from '../api/auditApi'

export const auditKeys = {
  all: ['audit-logs'] as const,
}

export function useAuditLogs(
  query: AuditLogsQuery,
  options: { enabled?: boolean | undefined } = {},
) {
  const result = useQuery({
    queryKey: [...auditKeys.all, query],
    queryFn: () => fetchAuditLogs(query),
    placeholderData: (previous) => previous,
    retry: false,
    enabled: options.enabled ?? true,
  })

  return {
    rows: result.data?.data ?? [],
    meta: result.data?.meta,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
    refetch: result.refetch,
  }
}
