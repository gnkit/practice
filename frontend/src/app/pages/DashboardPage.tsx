import { useTranslation } from 'react-i18next'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { isExternalReviewer } from '@/features/auth/model/roles'
import { useUser } from '@/features/auth/model/useUser'
import { useRoleLabel } from '@/features/auth/model/useRoleLabel'

export function DashboardPage() {
  const { user } = useUser()
  const roleLabel = useRoleLabel()
  const { t } = useTranslation()

  if (!user) {
    return null
  }

  const external = isExternalReviewer(user.roles)

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold">{t('dashboard.hello', { name: user.full_name })}</h1>
        <p className="text-sm text-muted-foreground">
          {t('dashboard.rolesLabel')}{' '}
          {user.roles.map((role) => roleLabel(role, user.role_labels)).join(', ') ||
            t('dashboard.rolesNone')}
        </p>
      </div>

      {external ? (
        <Card>
          <CardHeader>
            <CardTitle>{t('dashboard.externalTitle')}</CardTitle>
            <CardDescription>{t('dashboard.externalDescription')}</CardDescription>
          </CardHeader>
        </Card>
      ) : (
        <Card>
          <CardHeader>
            <CardTitle>{t('dashboard.title')}</CardTitle>
            <CardDescription>{t('dashboard.description')}</CardDescription>
          </CardHeader>
          <CardContent>
            <p className="text-sm text-muted-foreground">{t('dashboard.onlyAuth')}</p>
          </CardContent>
        </Card>
      )}
    </div>
  )
}
