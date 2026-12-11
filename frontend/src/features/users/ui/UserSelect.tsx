import { useCallback } from 'react'
import { RemoteSelect, type RemoteOption } from '@/shared/ui/RemoteSelect'
import { listUsers } from '../api/usersApi'

export type UserSelectRole = 'student' | 'teacher' | 'external_reviewer'

export interface UserSelectProps {
  id: string
  label: string
  value: string
  onChange: (value: string) => void
  placeholder: string
  role?: UserSelectRole | undefined
  disabled?: boolean | undefined
  initialLabel?: string | undefined
}

/**
 * Single-user picker with a server-side search by name/IIN. The selected label
 * is kept by RemoteSelect even when the user is not on the current page.
 */
export function UserSelect({
  id,
  label,
  value,
  onChange,
  placeholder,
  role,
  disabled = false,
  initialLabel,
}: UserSelectProps) {
  const load = useCallback(
    async (search: string): Promise<RemoteOption[]> => {
      const result = await listUsers({
        perPage: 20,
        q: search.trim().length >= 2 ? search.trim() : undefined,
        role,
      })

      return result.data.map((user) => ({
        id: user.id,
        label: user.iin ? `${user.full_name} · ${user.iin}` : user.full_name,
      }))
    },
    [role],
  )

  return (
    <RemoteSelect
      id={id}
      label={label}
      value={value}
      onChange={onChange}
      load={load}
      queryKey={`users-${role ?? 'all'}`}
      placeholder={placeholder}
      disabled={disabled}
      initialLabel={initialLabel}
    />
  )
}
