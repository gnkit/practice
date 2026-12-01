import { useId } from 'react'
import { useTranslation } from 'react-i18next'
import type { RoleChoice } from '@/features/roles/api/rolesApi'

export interface RolePickerProps {
  options: RoleChoice[]
  value: string[]
  onChange: (roles: string[]) => void
  disabled?: boolean
}

const STUDENT = 'student'
const ADMIN = 'admin'

type AccountType = 'student' | 'admin' | 'staff'

/**
 * Admin and student are account types and keep exactly one role. A staff
 * account may have one position (dean, department head, department staff or a
 * custom role) plus the combinable teacher/external-reviewer roles.
 */
export function RolePicker({ options, value, onChange, disabled = false }: RolePickerProps) {
  const { t } = useTranslation()
  const name = useId()

  const accountType: AccountType = value.includes(ADMIN)
    ? 'admin'
    : value.includes(STUDENT)
      ? 'student'
      : 'staff'

  const positions = options.filter((option) => option.family === 'staff' && !option.combinable)
  const combinable = options.filter((option) => option.combinable)

  const selectedPosition = positions.find((option) => value.includes(option.value))
  const selectedCombinable = combinable
    .filter((option) => value.includes(option.value))
    .map((option) => option.value)

  const chooseAccountType = (next: AccountType) => {
    if (next === 'student') {
      onChange([STUDENT])

      return
    }

    if (next === 'admin') {
      onChange([ADMIN])

      return
    }

    onChange(selectedCombinable)
  }

  const choosePosition = (position: string | null) => {
    onChange([
      ...(position === null ? [] : [position]),
      ...selectedCombinable,
    ])
  }

  const toggleCombinable = (role: string) => {
    const next = selectedCombinable.includes(role)
      ? selectedCombinable.filter((item) => item !== role)
      : [...selectedCombinable, role]

    onChange([...(selectedPosition ? [selectedPosition.value] : []), ...next])
  }

  const singleLabel =
    accountType === 'student'
      ? options.find((option) => option.value === STUDENT)?.label
      : accountType === 'admin'
        ? options.find((option) => option.value === ADMIN)?.label
        : null

  return (
    <div className="space-y-4 rounded-md border p-3">
      <div className="flex flex-wrap gap-4">
        {(['student', 'admin', 'staff'] as const).map((type) => (
          <label key={type} className="flex items-center gap-2 text-sm">
            <input
              type="radio"
              name={name}
              className="size-4"
              checked={accountType === type}
              disabled={disabled}
              onChange={() => chooseAccountType(type)}
            />
            <span>{t(`users.role.accountType.${type}`)}</span>
          </label>
        ))}
      </div>

      {accountType === 'staff' ? (
        <div className="space-y-3">
          <div className="space-y-2">
            <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
              {t('users.role.position')}
            </p>
            <div className="grid gap-2 sm:grid-cols-2">
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="radio"
                  name={`${name}-position`}
                  className="size-4"
                  checked={selectedPosition === undefined}
                  disabled={disabled}
                  onChange={() => choosePosition(null)}
                />
                <span>{t('users.role.noPosition')}</span>
              </label>
              {positions.map((option) => (
                <label key={option.value} className="flex items-center gap-2 text-sm">
                  <input
                    type="radio"
                    name={`${name}-position`}
                    className="size-4"
                    checked={selectedPosition?.value === option.value}
                    disabled={disabled}
                    onChange={() => choosePosition(option.value)}
                  />
                  <span>{option.label}</span>
                </label>
              ))}
            </div>
          </div>

          <div className="space-y-2">
            <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
              {t('users.role.additional')}
            </p>
            <div className="grid gap-2 sm:grid-cols-2">
              {combinable.map((option) => (
                <label key={option.value} className="flex items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    className="size-4"
                    checked={selectedCombinable.includes(option.value)}
                    disabled={disabled}
                    onChange={() => toggleCombinable(option.value)}
                  />
                  <span>{option.label}</span>
                </label>
              ))}
            </div>
          </div>
        </div>
      ) : (
        <p className="text-sm font-medium">{singleLabel ?? '—'}</p>
      )}

      <p className="text-xs text-muted-foreground">
        {accountType === 'student'
          ? t('users.role.accountTypeHint.student')
          : accountType === 'admin'
            ? t('users.role.accountTypeHint.admin')
            : t('users.role.accountTypeHint.staff')}
      </p>
    </div>
  )
}
