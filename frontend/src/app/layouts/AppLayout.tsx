import { useQueryClient } from '@tanstack/react-query'
import { Menu } from 'lucide-react'
import { Suspense, useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Outlet, useLocation, useNavigate, useNavigationType } from 'react-router-dom'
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
  const location = useLocation()

  const groups = navigationFor(user?.permissions ?? [], t)

  // The longest nav prefix wins, so /diaries/12 keeps the «Дневники» title.
  const titleLabel = groups
    .flatMap((group) => group.items)
    .filter((item) =>
      item.end === true ? location.pathname === item.to : location.pathname.startsWith(item.to),
    )
    .sort((a, b) => b.to.length - a.to.length)[0]?.label

  useEffect(() => {
    document.title = titleLabel ? `${titleLabel} · ${t('app.name')}` : t('app.name')
  }, [titleLabel, t])

  const navigationType = useNavigationType()
  const previousPathname = useRef(location.pathname)
  const locationKey = location.pathname + location.search

  // Back/Forward restores the scroll position saved for that exact URL;
  // navigating to a new pathname starts at the top. Filter/pagination URL
  // updates on the same pathname keep the current scroll position.
  useEffect(() => {
    if (navigationType === 'POP') {
      let saved = 0

      try {
        saved = Number(sessionStorage.getItem(`scroll:${locationKey}`) ?? 0) || 0
      } catch {
        saved = 0
      }

      window.scrollTo(0, saved)
      // Lazy route chunks may grow the page after the first paint; retry once.
      const timer = window.setTimeout(() => window.scrollTo(0, saved), 350)

      return () => window.clearTimeout(timer)
    }

    if (previousPathname.current !== location.pathname) {
      window.scrollTo(0, 0)
    }

    previousPathname.current = location.pathname
  }, [locationKey, location.pathname, navigationType])

  useEffect(() => {
    let timer: number | undefined

    const onScroll = () => {
      window.clearTimeout(timer)
      timer = window.setTimeout(() => {
        try {
          sessionStorage.setItem(`scroll:${locationKey}`, String(window.scrollY))
        } catch {
          // Storage can be unavailable (private mode); scrolling still works.
        }
      }, 150)
    }

    window.addEventListener('scroll', onScroll, { passive: true })

    return () => {
      window.removeEventListener('scroll', onScroll)
      window.clearTimeout(timer)
    }
  }, [locationKey])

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

      <div className="flex min-h-screen min-w-0 flex-1 flex-col">
        <a
          href="#main-content"
          className="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-[60] focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:text-primary-foreground"
        >
          {t('common.skipToContent')}
        </a>
        <header className="sticky top-0 z-40 flex items-center gap-3 border-b bg-background px-4 py-3">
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

        <main
          id="main-content"
          tabIndex={-1}
          className="mx-auto w-full max-w-7xl flex-1 px-4 py-6 focus:outline-none lg:px-8 lg:py-8"
        >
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
