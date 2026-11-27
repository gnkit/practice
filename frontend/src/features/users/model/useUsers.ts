import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toApiError, type ApiError } from '@/lib/api-error'
import { useRoles } from '@/features/roles/model/useRoles'
import {
  blockUser,
  changeUserRole,
  createUser,
  issueInvitation,
  listUsers,
  unblockUser,
  updateOwnProfile,
  updateUser,
  updateUserScopes,
  type AdminUser,
  type CreateUserPayload,
  type IssuedInvitation,
  type UserProfilePayload,
  type UserScopeInput,
  type UsersQuery,
} from '../api/usersApi'
import { authKeys } from '@/features/auth/model/useUser'

export const userKeys = {
  all: ['users'] as const,
}

export function useUsers(query: UsersQuery, options: { enabled?: boolean } = {}) {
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

export function useChangeUserRole() {
  return useUserMutation<
    { id: number; role: string; reason: string; confirm?: boolean },
    AdminUser
  >(({ id, role, reason, confirm }) => changeUserRole(id, { role, reason, confirm }))
}

export function useBlockUser() {
  return useUserMutation<number, AdminUser>(blockUser)
}

export function useUnblockUser() {
  return useUserMutation<number, AdminUser>(unblockUser)
}

export function useIssueInvitation() {
  return useUserMutation<{ id: number; delivery?: 'email' | 'code' }, IssuedInvitation>(
    ({ id, delivery }) => issueInvitation(id, delivery),
  )
}

export function useRoleOptions() {
  const { roles } = useRoles()

  return roles.map((role) => ({ value: role.name, label: role.label }))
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
  return useUserMutation<{ id: number; payload: UserProfilePayload }, AdminUser>(({ id, payload }) =>
    updateUser(id, payload),
  )
}

export function useUpdateUserScopes() {
  return useUserMutation<{ id: number; scopes: UserScopeInput[] }, AdminUser>(({ id, scopes }) =>
    updateUserScopes(id, scopes),
  )
}

export function useUpdateOwnProfile() {
  const queryClient = useQueryClient()

  return useMutation<AdminUser, ApiError, { email?: string | null }>({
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
