import { useQueryClient } from '@tanstack/react-query'
import { Menu } from 'lucide-react'
import { Suspense, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Outlet, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { logout } from '@/features/auth/api/authApi'
import { clearAllStoredActiveRoles } from '@/features/auth/model/activeRoleStorage'
import { authKeys, useUser } from '@/features/auth/model/useUser'
import { ActiveRoleSelect } from '@/features/auth/ui/ActiveRoleSelect'
import { NotificationBell } from '@/features/notifications/ui/NotificationBell'
import { AppSidebar } from './AppSidebar'
import { MobileNav } from './MobileNav'
import { navigationFor } from '../navigation'

export function AppLayout() {
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { user } = useUser()
  const { t } = useTranslation()
  const [mobileOpen, setMobileOpen] = useState(false)

  const groups = navigationFor(user?.permissions ?? [], t)

  const handleLogout = async () => {
    try {
      await logout()
      toast.success(t('app.loggedOut'))
    } catch {
      toast.error(t('app.logoutFailed'))
    } finally {
      // A logout can be followed by another account logging in without a full
      // page reload; never leave the previous user's cached queries or
      // remembered active role behind.
      clearAllStoredActiveRoles()
      queryClient.clear()
      queryClient.setQueryData(authKeys.me, null)
      navigate('/login', { replace: true })
    }
  }

  return (
    <div className="min-h-screen bg-muted/30 lg:flex">
      <aside className="hidden w-64 shrink-0 border-r bg-background lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col">
        <AppSidebar groups={groups} user={user} onLogout={() => void handleLogout()} />
      </aside>

      <div className="flex min-h-screen flex-1 flex-col">
        <header className="flex items-center gap-3 border-b bg-background px-4 py-3">
          <Button
            variant="ghost"
            size="icon"
            className="lg:hidden"
            aria-label={t('common.openMenu')}
            onClick={() => setMobileOpen(true)}
          >
            <Menu className="size-5" />
          </Button>
          <div className="lg:hidden">
            <p className="text-sm font-semibold">{t('app.name')}</p>
            <p className="text-xs text-muted-foreground">{t('app.tagline')}</p>
          </div>
          <div className="ml-auto flex items-center gap-2">
            <NotificationBell />
            <ActiveRoleSelect />
          </div>
        </header>

        <main className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 lg:px-8 lg:py-8">
          <Suspense
            fallback={
              <div
                className="flex min-h-48 items-center justify-center gap-2 text-muted-foreground"
                role="status"
              >
                <Spinner className="size-5" />
                <span className="sr-only">{t('common.loading')}</span>
              </div>
            }
          >
            <Outlet />
          </Suspense>
        </main>

        <footer className="border-t bg-background">
          <div className="mx-auto w-full max-w-7xl px-4 py-3 text-xs text-muted-foreground lg:px-8">
            {t('app.footer')}
          </div>
        </footer>
      </div>

      <MobileNav open={mobileOpen} onOpenChange={setMobileOpen}>
        <AppSidebar
          groups={groups}
          user={user}
          onLogout={() => void handleLogout()}
          onNavigate={() => setMobileOpen(false)}
        />
      </MobileNav>
    </div>
  )
}
