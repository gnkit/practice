import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import { authKeys } from '@/features/auth/model/useUser'
import {
  createRole,
  deleteRole,
  listPermissionGroups,
  listRoles,
  saveMatrix,
  updateRole,
  type PermissionGroup,
  type Role,
} from '../api/rolesApi'

export const roleKeys = {
  all: ['roles'] as const,
  options: ['roles', 'options'] as const,
  catalog: ['permissions', 'catalog'] as const,
}

export function useRoles() {
  const query = useQuery<Role[]>({
    queryKey: roleKeys.all,
    queryFn: listRoles,
    retry: false,
  })

  return {
    roles: query.data ?? [],
    isLoading: query.isPending,
    error: query.error ? toApiError(query.error) : null,
    refetch: query.refetch,
  }
}

export function usePermissionCatalog() {
  const query = useQuery<PermissionGroup[]>({
    queryKey: roleKeys.catalog,
    queryFn: listPermissionGroups,
    retry: false,
    staleTime: 10 * 60 * 1000,
  })

  return {
    groups: query.data ?? [],
    isLoading: query.isPending,
  }
}

function useRoleMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()

  return useMutation<TResult, ApiError, TArgs>({
    mutationFn: async (args) => {
      try {
        return await mutationFn(args)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: roleKeys.all })
      void queryClient.invalidateQueries({ queryKey: roleKeys.options })
      void queryClient.invalidateQueries({ queryKey: authKeys.me })
    },
  })
}

export function useCreateRole() {
  return useRoleMutation<{ name: string }, Role>(createRole)
}

export function useUpdateRole() {
  return useRoleMutation<{ id: number; name: string }, Role>(({ id, name }) =>
    updateRole(id, { name }),
  )
}

export function useDeleteRole() {
  return useRoleMutation<number, void>(deleteRole)
}

export function useSaveMatrix() {
  return useRoleMutation<Record<string, string[]>, void>(saveMatrix)
}
