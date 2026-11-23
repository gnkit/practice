import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import { listSettings, updateSettings, type SettingGroup } from '../api/settingsApi'

export const settingsKeys = {
  all: ['settings'] as const,
}

export function useSettings() {
  const query = useQuery<SettingGroup[]>({
    queryKey: settingsKeys.all,
    queryFn: listSettings,
    retry: false,
  })

  return {
    groups: query.data ?? [],
    isLoading: query.isPending,
    error: query.error ? toApiError(query.error) : null,
    refetch: query.refetch,
  }
}

export function useUpdateSettings() {
  const queryClient = useQueryClient()

  return useMutation<SettingGroup[], ApiError, Record<string, unknown>>({
    mutationFn: async (values) => {
      try {
        return await updateSettings(values)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: (groups) => {
      queryClient.setQueryData(settingsKeys.all, groups)
      void queryClient.invalidateQueries({ queryKey: ['auth', 'me'] })
    },
  })
}
