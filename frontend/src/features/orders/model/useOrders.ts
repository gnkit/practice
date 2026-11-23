import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import {
  cancelAssignment,
  createResource,
  deleteResource,
  listResource,
  updateResource,
  type OrdersQuery,
  type OrdersResource,
} from '../api/ordersApi'

export const ordersKeys = {
  all: ['orders-data'] as const,
}

export function useResourceList<T>(resource: OrdersResource, query: OrdersQuery = {}) {
  const result = useQuery({
    queryKey: [...ordersKeys.all, resource, query],
    queryFn: () => listResource<T>(resource, query),
    placeholderData: (previous) => previous,
    retry: false,
  })

  return {
    rows: result.data?.data ?? [],
    meta: result.data?.meta,
    isLoading: result.isPending,
    error: result.error ? toApiError(result.error) : null,
    refetch: result.refetch,
  }
}

function useResourceMutation<TArgs, TResult>(
  mutationFn: (args: TArgs) => Promise<TResult>,
) {
  const queryClient = useQueryClient()

  return useMutation<TResult, ApiError, TArgs>({
    mutationFn: async (args) => {
      try {
        return await mutationFn(args)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ordersKeys.all }),
  })
}

export function useCreateResource<T>(resource: OrdersResource) {
  return useResourceMutation<Record<string, unknown>, T>((payload) =>
    createResource<T>(resource, payload),
  )
}

export function useUpdateResource<T>(resource: OrdersResource) {
  return useResourceMutation<{ id: number; payload: Record<string, unknown> }, T>(
    ({ id, payload }) => updateResource<T>(resource, id, payload),
  )
}

export function useDeleteResource(resource: OrdersResource) {
  return useResourceMutation<number, void>((id) => deleteResource(resource, id))
}

export function useCancelAssignment() {
  return useResourceMutation<{ id: number; reason: string }, void>(({ id, reason }) =>
    cancelAssignment(id, reason),
  )
}
