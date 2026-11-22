import { useQuery } from '@tanstack/react-query'
import { toApiError } from '@/lib/api-error'
import { fetchMe, type AuthUser } from '../api/authApi'

export const authKeys = {
  me: ['auth', 'me'] as const,
}

/**
 * Single source of truth for the current user. A 401 means "guest", not a
 * failure, so the router can decide where to send the visitor.
 */
export function useUser() {
  const query = useQuery<AuthUser | null>({
    queryKey: authKeys.me,
    queryFn: async () => {
      try {
        return await fetchMe()
      } catch (error) {
        if (toApiError(error).status === 401) {
          return null
        }

        throw error
      }
    },
    retry: false,
    staleTime: 5 * 60 * 1000,
    refetchOnWindowFocus: false,
  })

  return {
    user: query.data ?? null,
    isLoading: query.isPending,
    isError: query.isError,
    error: query.error ? toApiError(query.error) : null,
    refetch: query.refetch,
  }
}
