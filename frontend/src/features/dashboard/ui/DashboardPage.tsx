import type { TFunction } from 'i18next'
import { RefreshCw } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { useRoleLabel } from '@/features/auth/model/useRoleLabel'
import { useUser } from '@/features/auth/model/useUser'
import { useVisibilityRefetch } from '@/shared/hooks/useVisibilityRefetch'
import { useDashboard } from '../model/useDashboard'
import { DashboardCards } from './DashboardCards'

function DashboardSkeleton() {
  const { t } = useTranslation()

  return (
    <div className="space-y-4" role="status">
      <span className="sr-only">{t('dashboard.loading')}</span>
      <div className="space-y-2">
        <div className="h-5 w-48 animate-pulse rounded bg-muted" />
        <div className="h-4 w-72 max-w-full animate-pulse rounded bg-muted" />
      </div>
      <div className="h-28 animate-pulse rounded-xl bg-muted" />
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {Array.from({ length: 4 }).map((_, index) => (
          <div key={index} className="h-28 animate-pulse rounded-xl bg-muted" />
        ))}
      </div>
    </div>
  )
}

function freshnessLabel(updatedAt: number, t: TFunction): string {
  if (updatedAt === 0) {
    return t('dashboard.updated.never')
  }

  const minutes = Math.floor((Date.now() - updatedAt) / 60_000)

  if (minutes < 1) {
    return t('dashboard.updated.justNow')
  }

  if (minutes < 60) {
    return t('dashboard.updated.minutesAgo', { minutes })
  }

  return t('dashboard.updated.hoursAgo', { hours: Math.floor(minutes / 60) })
}

function DashboardFreshness({
  updatedAt,
  isFetching,
  onRefresh,
}: {
  updatedAt: number
  isFetching: boolean
  onRefresh: () => void
}) {
  const { t } = useTranslation()

  return (
    <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
      <span>
        {freshnessLabel(updatedAt, t)} · {t('dashboard.cacheHint')}
      </span>
      <Button variant="ghost" size="sm" onClick={onRefresh} disabled={isFetching}>
        <RefreshCw className={isFetching ? 'size-4 animate-spin' : 'size-4'} />
        {t('dashboard.refresh')}
      </Button>
    </div>
  )
}

export function DashboardPage() {
  const { user } = useUser()
  const roleLabel = useRoleLabel()
  const { t } = useTranslation()
  const { data, isLoading, isFetching, updatedAt, error, refetch } = useDashboard(
    user?.id,
    user?.active_role,
  )

  // The card is cached for 60 seconds and polling is intentionally absent;
  // returning to the tab should show current data.
  useVisibilityRefetch(refetch)

  if (!user) {
    return null
  }

  const activeRole = user.active_role
    ? roleLabel(user.active_role, user.role_labels)
    : null

  const errorAlert = error ? (
    <Alert variant="destructive" className="space-y-3">
      <div>
        <p className="font-medium">{t('dashboard.loadFailed')}</p>
        <p>{error.message}</p>
      </div>
      <Button variant="outline" size="sm" onClick={() => void refetch()}>
        {t('common.retry')}
      </Button>
    </Alert>
  ) : null

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-2">
        <h1 className="text-2xl font-semibold">{t('dashboard.hello', { name: user.full_name })}</h1>
        {activeRole ? (
          <span className="rounded-full border bg-card px-3 py-1 text-xs font-medium">
            {t('dashboard.activeRole')}: {activeRole}
          </span>
        ) : null}
      </div>

      {!user.active_role ? (
        <Card>
          <CardHeader>
            <CardTitle>{t('dashboard.noActiveRoleTitle')}</CardTitle>
            <CardDescription>{t('dashboard.noActiveRoleDescription')}</CardDescription>
          </CardHeader>
        </Card>
      ) : isLoading ? (
        <DashboardSkeleton />
      ) : data ? (
        <div className="space-y-4">
          {errorAlert}
          <DashboardCards data={data} permissions={user.permissions} />
          <DashboardFreshness
            updatedAt={updatedAt}
            isFetching={isFetching}
            onRefresh={() => void refetch()}
          />
        </div>
      ) : (
        errorAlert
      )}
    </div>
  )
}
