import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Select } from '@/components/ui/select'
import type { ApiError } from '@/lib/api-error'
import { switchActiveRole, type AuthUser } from '../api/authApi'
import { authKeys, useUser } from '../model/useUser'

const STORAGE_KEY = 'practice.active_role'

export function ActiveRoleSelect() {
  const { user } = useUser()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const restoredFor = useRef<number | null>(null)

  const mutation = useMutation<AuthUser, ApiError, string>({
    mutationFn: switchActiveRole,
    onSuccess: (updated) => {
      if (updated.active_role) {
        localStorage.setItem(STORAGE_KEY, updated.active_role)
      } else {
        localStorage.removeItem(STORAGE_KEY)
      }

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
    if (!user || user.roles.length < 2 || restoredFor.current === user.id) {
      return
    }

    restoredFor.current = user.id

    const remembered = localStorage.getItem(STORAGE_KEY)

    if (!remembered) {
      return
    }

    if (!user.roles.includes(remembered)) {
      localStorage.removeItem(STORAGE_KEY)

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
