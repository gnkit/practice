import { useCallback } from 'react'
import { RemoteSelect, type RemoteOption } from '@/shared/ui/RemoteSelect'
import { listUsers, type UsersQuery } from '../api/usersApi'

export type UserSelectRole = string

export interface UserSelectProps {
  id: string
  label: string
  value: string
  onChange: (value: string, label?: string | null) => void
  placeholder: string
  role?: UserSelectRole | undefined
  disabled?: boolean | undefined
  initialLabel?: string | undefined
  filter?: UsersQuery['filter'] | undefined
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
  filter,
}: UserSelectProps) {
  const load = useCallback(
    async (search: string): Promise<RemoteOption[]> => {
      const result = await listUsers({
        perPage: 20,
        q: search.trim().length >= 2 ? search.trim() : undefined,
        role,
        ...(filter !== undefined ? { filter } : {}),
      })

      return result.data.map((user) => ({
        id: user.id,
        label: user.iin ? `${user.full_name} · ${user.iin}` : user.full_name,
      }))
    },
    [role, filter],
  )

  return (
    <RemoteSelect
      id={id}
      label={label}
      value={value}
      onChange={onChange}
      load={load}
      queryKey={`users-${role ?? 'all'}-${filter ? JSON.stringify(filter) : ''}`}
      placeholder={placeholder}
      disabled={disabled}
      initialLabel={initialLabel}
    />
  )
}
