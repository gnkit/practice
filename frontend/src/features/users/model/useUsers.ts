import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import { roleKeys } from '@/features/roles/model/useRoles'
import { listRoleOptions, type RoleChoice } from '@/features/roles/api/rolesApi'
import {
  blockUser,
  changeUserRoles,
  createUser,
  issueInvitation,
  listUsers,
  resetUserPassword,
  unblockUser,
  updateOwnProfile,
  updateUser,
  type AdminUser,
  type CreateUserPayload,
  type IssuedInvitation,
  type UserProfilePayload,
  type UsersQuery,
} from '../api/usersApi'
import type { AuthUser } from '@/features/auth/api/authApi'
import { authKeys } from '@/features/auth/model/useUser'

export const userKeys = {
  all: ['users'] as const,
}

export function useUsers(query: UsersQuery, options: { enabled?: boolean | undefined } = {}) {
  const result = useQuery({
    queryKey: [...userKeys.all, query],
    queryFn: () => listUsers(query),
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

function useUserMutation<TArgs, TResult>(mutationFn: (args: TArgs) => Promise<TResult>) {
  const queryClient = useQueryClient()

  return useMutation<TResult, ApiError, TArgs>({
    mutationFn: async (args) => {
      try {
        return await mutationFn(args)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: userKeys.all }),
  })
}

export function useChangeUserRoles() {
  return useUserMutation<
    { id: number; roles: string[]; reason: string; confirm?: boolean | undefined },
    AdminUser
  >(({ id, roles, reason, confirm }) => changeUserRoles(id, { roles, reason, confirm }))
}

export function useBlockUser() {
  return useUserMutation<number, AdminUser>(blockUser)
}

export function useUnblockUser() {
  return useUserMutation<number, AdminUser>(unblockUser)
}

export function useResetUserPassword() {
  return useUserMutation<number, void>(resetUserPassword)
}

export function useIssueInvitation() {
  return useUserMutation<{ id: number }, IssuedInvitation>(({ id }) => issueInvitation(id))
}

export function useRoleOptions() {
  const query = useQuery({
    queryKey: roleKeys.options,
    queryFn: listRoleOptions,
    retry: false,
    staleTime: 10 * 60 * 1000,
  })

  return (query.data ?? []).map<RoleChoice>((role) => ({
    value: role.name,
    label: role.label,
    family: role.family,
    combinable: role.combinable,
  }))
}

type Translate = (key: string) => string

export function statusLabels(t: Translate): Record<string, string> {
  return {
    pending: t('users.status.pending'),
    active: t('users.status.active'),
    blocked: t('users.status.blocked'),
  }
}

export function useUpdateUser() {
  return useUserMutation<{ id: number; payload: UserProfilePayload }, AdminUser>(
    ({ id, payload }) => updateUser(id, payload),
  )
}

export function useUpdateOwnProfile() {
  const queryClient = useQueryClient()

  return useMutation<AuthUser, ApiError, { email?: string | null }>({
    mutationFn: async (payload) => {
      try {
        return await updateOwnProfile(payload)
      } catch (error) {
        throw toApiError(error)
      }
    },
    onSuccess: (user) => {
      queryClient.setQueryData(authKeys.me, user)
    },
  })
}

export function useCreateUser() {
  return useUserMutation<CreateUserPayload, AdminUser>(createUser)
}
