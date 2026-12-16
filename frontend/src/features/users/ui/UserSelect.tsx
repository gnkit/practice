import { useQuery } from '@tanstack/react-query'
import { useCallback } from 'react'
import { RemoteSelect, type RemoteOption } from '@/shared/ui/RemoteSelect'
import { getUser, listUsers, type AdminUser, type UsersQuery } from '../api/usersApi'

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
  /** Resolve the current `value` label from the API when it is not in the first list page. */
  resolveSelectedLabel?: boolean | undefined
  filter?: UsersQuery['filter'] | undefined
}

function userLabel(user: AdminUser): string {
  return user.iin ? `${user.full_name} · ${user.iin}` : user.full_name
}

/**
 * Single-user picker with a server-side search by name/IIN. The selected label
 * is kept by RemoteSelect even when the user is not on the current page.
 */
export function UserSelect(props: UserSelectProps) {
  const selectedUserId = /^[1-9]\d*$/.test(props.value) ? Number(props.value) : null

  if (props.resolveSelectedLabel && props.initialLabel === undefined && selectedUserId !== null) {
    return <UserSelectWithResolvedLabel {...props} selectedUserId={selectedUserId} />
  }

  return <UserSelectBase {...props} />
}

function UserSelectWithResolvedLabel({
  selectedUserId,
  ...props
}: UserSelectProps & { selectedUserId: number }) {
  const labelQuery = useQuery({
    queryKey: ['user-select-label', selectedUserId],
    queryFn: () => getUser(selectedUserId),
    retry: false,
    staleTime: 5 * 60 * 1000,
  })

  return (
    <UserSelectBase
      {...props}
      initialLabel={labelQuery.data ? userLabel(labelQuery.data) : undefined}
    />
  )
}

function UserSelectBase({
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
        label: userLabel(user),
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
