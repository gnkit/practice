import { useQueryClient } from '@tanstack/react-query'
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { logout } from '@/features/auth/api/authApi'
import { roleLabel } from '@/features/auth/model/roles'
import { authKeys, useUser } from '@/features/auth/model/useUser'
import { canReadReference } from '@/features/reference-data/model/roles'
import { cn } from '@/lib/utils'

interface NavItem {
  to: string
  label: string
  end?: boolean
}

export function AppLayout() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { user } = useUser()

  const handleLogout = async () => {
    try {
      await logout()
      toast.success('Вы вышли из системы.')
    } catch {
      toast.error('Не удалось завершить сеанс.')
    } finally {
      queryClient.setQueryData(authKeys.me, null)
      navigate('/login', { replace: true })
    }
  }

  const navItems: NavItem[] = [{ to: '/', label: 'Рабочий стол', end: true }]

  if (user && canReadReference(user.roles)) {
    navItems.push(
      { to: '/reference/faculties', label: 'Факультеты' },
      { to: '/reference/departments', label: 'Кафедры' },
      { to: '/reference/programs', label: 'Программы' },
      { to: '/reference/groups', label: 'Группы' },
    )
  }

  return (
    <div className="flex min-h-screen flex-col bg-muted/30">
      <header className="border-b bg-background">
        <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center gap-4 px-6 py-3">
          <div className="mr-auto">
            <p className="text-sm font-semibold">Система сопровождения практик</p>
            <p className="text-xs text-muted-foreground">
              {user ? [user.full_name, ...user.roles.map(roleLabel)].join(' · ') : 'Гость'}
            </p>
          </div>

          <span className="rounded-md border px-2 py-1 text-xs text-muted-foreground">RU</span>

          <Button variant="outline" size="sm" onClick={() => void handleLogout()}>
            Выйти
          </Button>
        </div>

        {navItems.length > 1 ? (
          <nav className="mx-auto w-full max-w-6xl px-6">
            <ul className="flex flex-wrap gap-1 pb-2">
              {navItems.map((item) => (
                <li key={item.to}>
                  <NavLink
                    to={item.to}
                    end={item.end}
                    className={({ isActive }) =>
                      cn(
                        'inline-flex rounded-md px-3 py-1.5 text-sm transition-colors',
                        isActive
                          ? 'bg-muted font-medium text-foreground'
                          : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                      )
                    }
                  >
                    {item.label}
                  </NavLink>
                </li>
              ))}
            </ul>
          </nav>
        ) : null}
      </header>

      <main className="mx-auto w-full max-w-6xl flex-1 px-6 py-8">
        <Outlet />
      </main>

      <footer className="border-t bg-background">
        <div className="mx-auto w-full max-w-6xl px-6 py-3 text-xs text-muted-foreground">
          Практика · MVP
        </div>
      </footer>
    </div>
  )
}
