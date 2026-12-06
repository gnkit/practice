import { useQuery } from '@tanstack/react-query'
import { toApiError } from '@/lib/api-error'
import { getDashboard, type DashboardData } from '../api/dashboardApi'

export const dashboardKeys = {
  all: ['dashboard'] as const,
  /**
   * The card is user-specific: the key includes the user id as well as the
   * active role, so a cached card cannot be served to another account that
   * happens to have the same role.
   */
  card: (userId: number | null, role: string | null) =>
    [...dashboardKeys.all, userId ?? 'none', role ?? 'none'] as const,
}

/**
 * The active role is part of the query key: switching roles must fetch a new
 * card instead of reusing the previous role's scoped data. The user id is in
 * the key too because logout/login can happen without a full page reload.
 */
export function useDashboard(
  userId: number | null | undefined,
  role: string | null | undefined,
) {
  const query = useQuery<DashboardData>({
    queryKey: dashboardKeys.card(userId ?? null, role ?? null),
    queryFn: getDashboard,
    enabled: userId != null && Boolean(role),
    staleTime: 60_000,
    retry: false,
  })

  return {
    data: query.data,
    isLoading: query.isLoading,
    isFetching: query.isFetching,
    updatedAt: query.dataUpdatedAt,
    error: query.error ? toApiError(query.error) : null,
    refetch: query.refetch,
  }
}
