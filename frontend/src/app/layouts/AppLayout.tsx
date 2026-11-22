import { Outlet, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { logout } from '@/features/auth/api/authApi'
import { roleLabel } from '@/features/auth/model/roles'
import { authKeys, useUser } from '@/features/auth/model/useUser'
import { useQueryClient } from '@tanstack/react-query'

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
