import { UserRound } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { NavLink } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { useRoleLabel } from '@/features/auth/model/useRoleLabel'
import type { AuthUser } from '@/features/auth/api/authApi'
import { cn } from '@/lib/utils'
import type { NavGroup } from '../navigation'
import { LanguageSwitcher } from './LanguageSwitcher'

export interface AppSidebarProps {
  groups: NavGroup[]
  user: AuthUser | null
  onLogout: () => void
  onNavigate?: (() => void) | undefined
}

export function AppSidebar({ groups, user, onLogout, onNavigate }: AppSidebarProps) {
  const roleLabel = useRoleLabel()
  const { t } = useTranslation()

  return (
    <div className="flex h-full flex-col">
      <div className="border-b px-5 py-4">
        <p className="text-sm font-semibold">{t('app.name')}</p>
        <p className="text-xs text-muted-foreground">{t('app.tagline')}</p>
      </div>

      <nav className="flex-1 space-y-6 overflow-y-auto px-3 py-4">
        {groups.map((group) => (
          <div key={group.label ?? 'root'}>
            {group.label ? (
              <p className="px-2 pb-2 text-xs font-medium uppercase tracking-wide text-muted-foreground">
                {group.label}
              </p>
            ) : null}

            <ul className="space-y-1">
              {group.items.map((item) => {
                const Icon = item.icon

                return (
                  <li key={item.to}>
                    <NavLink
                      to={item.to}
                      {...(item.end !== undefined ? { end: item.end } : {})}
                      {...(onNavigate !== undefined ? { onClick: onNavigate } : {})}
                      className={({ isActive }) =>
                        cn(
                          'flex min-h-10 items-center gap-2 rounded-md px-3 py-2.5 text-sm transition-colors focus-visible:bg-muted sm:min-h-0 sm:py-2',
                          isActive
                            ? 'bg-muted font-medium text-foreground'
                            : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                        )
                      }
                    >
                      <Icon className="size-4 shrink-0" />
                      <span className="truncate">{item.label}</span>
                    </NavLink>
                  </li>
                )
              })}
            </ul>
          </div>
        ))}
      </nav>

      <div className="border-t px-4 py-3">
        <NavLink
          to="/profile"
          onClick={onNavigate}
          className="-ml-2 flex min-h-10 items-center gap-2 rounded-md px-2 py-1.5 text-sm font-medium hover:bg-muted sm:min-h-0"
        >
          <UserRound className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
          <span className="truncate">{user?.full_name ?? t('app.guest')}</span>
        </NavLink>
        <p className="truncate text-xs text-muted-foreground">
          {user?.roles.map((role) => roleLabel(role, user.role_labels)).join(', ') ||
            t('app.noRole')}
        </p>

        <div className="mt-3 flex items-center justify-between gap-2">
          <LanguageSwitcher />
          <Button variant="outline" size="sm" onClick={onLogout}>
            {t('app.logout')}
          </Button>
        </div>
      </div>
    </div>
  )
}
