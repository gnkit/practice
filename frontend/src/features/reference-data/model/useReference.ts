import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import {
  createReference,
  deleteReference,
  listReference,
  updateReference,
  type Paginated,
  type ReferenceListQuery,
  type ReferenceResource,
} from '../api/referenceApi'

export function referenceKeys(resource: ReferenceResource) {
  return ['reference', resource] as const
}

export function useReferenceList<T>(
  resource: ReferenceResource,
  query: ReferenceListQuery,
  options: { enabled?: boolean; keepPreviousData?: boolean } = {},
) {
  const result = useQuery<Paginated<T>>({
    queryKey: [...referenceKeys(resource), query],
    queryFn: () => listReference<T>(resource, query),
    placeholderData:
      options.keepPreviousData === false ? undefined : (previous) => previous,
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

export function useCreateReference<T>(resource: ReferenceResource) {
  const queryClient = useQueryClient()

  return useMutation<T, ApiError, Record<string, unknown>>({
    mutationFn: async (payload) => {
      try {
        return await createReference<T>(resource, payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: referenceKeys(resource) }),
  })
}

export function useUpdateReference<T>(resource: ReferenceResource) {
  const queryClient = useQueryClient()

  return useMutation<T, ApiError, { id: number; payload: Record<string, unknown> }>({
    mutationFn: async ({ id, payload }) => {
      try {
        return await updateReference<T>(resource, id, payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: referenceKeys(resource) }),
  })
}

export function useDeleteReference(resource: ReferenceResource) {
  const queryClient = useQueryClient()

  return useMutation<void, ApiError, number>({
    mutationFn: async (id) => {
      try {
        await deleteReference(resource, id)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: referenceKeys(resource) }),
  })
}
