import { useId } from 'react'
import { useTranslation } from 'react-i18next'

export interface RoleOption {
  value: string
  label: string
}

export interface RolePickerProps {
  options: RoleOption[]
  value: string[]
  onChange: (roles: string[]) => void
  disabled?: boolean
}

const STUDENT = 'student'
const EXTERNAL = 'external_reviewer'
const ADMIN = 'admin'

type Family = 'student' | 'external' | 'staff' | 'admin'

/**
 * Staff roles combine, while student, external and admin accounts keep exactly
 * one role. Single-role families render the role as a static line instead of a
 * disabled checkbox: this keeps labels unambiguous and matches the server-side
 * family guard.
 */
export function RolePicker({ options, value, onChange, disabled = false }: RolePickerProps) {
  const { t } = useTranslation()
  const familyName = useId()

  const family: Family = value.includes(ADMIN)
    ? 'admin'
    : value.includes(STUDENT)
      ? 'student'
      : value.includes(EXTERNAL)
        ? 'external'
        : 'staff'

  const chooseFamily = (next: Family) => {
    if (next === 'student') {
      onChange([STUDENT])

      return
    }

    if (next === 'external') {
      onChange([EXTERNAL])

      return
    }

    if (next === 'admin') {
      onChange([ADMIN])

      return
    }

    onChange(value.filter((role) => role !== STUDENT && role !== EXTERNAL && role !== ADMIN))
  }

  const toggle = (role: string) => {
    if (role === STUDENT || role === EXTERNAL || role === ADMIN) {
      return
    }

    onChange(
      value.includes(role)
        ? value.filter((item) => item !== role)
        : [...value, role],
    )
  }

  const familyOptions: { value: Family; label: string }[] = [
    { value: 'student', label: t('users.role.family.student') },
    { value: 'external', label: t('users.role.family.external') },
    { value: 'staff', label: t('users.role.family.staff') },
    { value: 'admin', label: t('users.role.family.admin') },
  ]

  const singleRole =
    family === 'student'
      ? STUDENT
      : family === 'external'
        ? EXTERNAL
        : family === 'admin'
          ? ADMIN
          : null

  const singleLabel = options.find((option) => option.value === singleRole)?.label ?? singleRole

  return (
    <div className="space-y-3 rounded-md border p-3">
      <div className="flex flex-wrap gap-4">
        {familyOptions.map((option) => (
          <label key={option.value} className="flex items-center gap-2 text-sm">
            <input
              type="radio"
              name={familyName}
              className="size-4"
              checked={family === option.value}
              disabled={disabled}
              onChange={() => chooseFamily(option.value)}
            />
            <span>{option.label}</span>
          </label>
        ))}
      </div>

      {family === 'staff' ? (
        <div className="grid gap-2 sm:grid-cols-2">
          {options
            .filter((option) => ![STUDENT, EXTERNAL, ADMIN].includes(option.value))
            .map((option) => (
              <label key={option.value} className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  className="size-4"
                  checked={value.includes(option.value)}
                  disabled={disabled}
                  onChange={() => toggle(option.value)}
                />
                <span>{option.label}</span>
              </label>
            ))}
        </div>
      ) : (
        <p className="text-sm font-medium">{singleLabel ?? '—'}</p>
      )}

      <p className="text-xs text-muted-foreground">
        {family === 'student'
          ? t('users.role.familyStudent')
          : family === 'external'
            ? t('users.role.familyExternal')
            : family === 'admin'
              ? t('users.role.familyAdmin')
              : t('users.role.familyStaff')}
      </p>
    </div>
  )
}
