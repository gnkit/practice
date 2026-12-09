import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Select } from '@/components/ui/select'
import type { ApiError } from '@/lib/api-error'
import { switchActiveRole, type AuthUser } from '../api/authApi'
import {
  clearStoredActiveRole,
  readStoredActiveRole,
  storeActiveRole,
} from '../model/activeRoleStorage'
import { authKeys, useUser } from '../model/useUser'

export function ActiveRoleSelect() {
  const { user } = useUser()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const restoredFor = useRef<number | null>(null)

  const mutation = useMutation<AuthUser, ApiError, string>({
    mutationFn: switchActiveRole,
    onSuccess: (updated) => {
      // Keep the preference for this account only; another user logging in on
      // the same browser must not inherit it.
      storeActiveRole(updated.id, updated.active_role)

      queryClient.clear()
      queryClient.setQueryData(authKeys.me, updated)
      toast.success(t('roles.switched'))
      navigate('/')
    },
    onError: (error) => {
      toast.error(error.message)
    },
  })

  useEffect(() => {
    if (!user || restoredFor.current === user.id) {
      return
    }

    restoredFor.current = user.id

    const remembered = readStoredActiveRole(user.id)

    if (!remembered) {
      return
    }

    // A role removed by an admin must not linger in storage: a single-role
    // user never sees the switcher, so this is the only place that can drop a
    // stale preference before the role is granted again.
    if (user.roles.length < 2 || !user.roles.includes(remembered)) {
      clearStoredActiveRole(user.id)

      return
    }

    if (remembered !== user.active_role) {
      mutation.mutate(remembered)
    }
  }, [user, mutation])

  if (!user || user.roles.length < 2) {
    return null
  }

  return (
    <label className="flex items-center gap-2 text-sm">
      <span className="hidden text-muted-foreground sm:inline">{t('roles.active')}</span>
      <Select
        value={user.active_role ?? user.roles[0]}
        disabled={mutation.isPending}
        aria-label={t('roles.active')}
        onChange={(event) => mutation.mutate(event.target.value)}
      >
        {user.roles.map((role) => (
          <option key={role} value={role}>
            {user.role_labels[role] ?? role}
          </option>
        ))}
      </Select>
    </label>
  )
}
