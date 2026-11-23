import { NavLink } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { roleLabel } from '@/features/auth/model/roles'
import type { AuthUser } from '@/features/auth/api/authApi'
import { cn } from '@/lib/utils'
import type { NavGroup } from '../navigation'

export interface AppSidebarProps {
  groups: NavGroup[]
  user: AuthUser | null
  onLogout: () => void
  onNavigate?: () => void
}

export function AppSidebar({ groups, user, onLogout, onNavigate }: AppSidebarProps) {
  return (
    <div className="flex h-full flex-col">
      <div className="border-b px-5 py-4">
        <p className="text-sm font-semibold">Практика</p>
        <p className="text-xs text-muted-foreground">Система сопровождения</p>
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
                      end={item.end}
                      onClick={onNavigate}
                      className={({ isActive }) =>
                        cn(
                          'flex items-center gap-2 rounded-md px-2 py-2 text-sm transition-colors',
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
        <NavLink to="/profile" onClick={onNavigate} className="block truncate text-sm font-medium hover:underline">
          {user?.full_name ?? 'Гость'}
        </NavLink>
        <p className="truncate text-xs text-muted-foreground">
          {user?.roles.map((role) => roleLabel(role, user.role_labels)).join(', ') || 'Роль не назначена'}
        </p>

        <div className="mt-3 flex items-center justify-between gap-2">
          <span className="rounded-md border px-2 py-1 text-xs text-muted-foreground">RU</span>
          <Button variant="outline" size="sm" onClick={onLogout}>
            Выйти
          </Button>
        </div>
      </div>
    </div>
  )
}
