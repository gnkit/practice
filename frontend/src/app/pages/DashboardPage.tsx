import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { isExternalReviewer, roleLabel } from '@/features/auth/model/roles'
import { useUser } from '@/features/auth/model/useUser'

export function DashboardPage() {
  const { user } = useUser()

  if (!user) {
    return null
  }

  const external = isExternalReviewer(user.roles)

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-semibold">Здравствуйте, {user.full_name}</h1>
        <p className="text-sm text-muted-foreground">
          Роли: {user.roles.map((role) => roleLabel(role, user.role_labels)).join(', ') || 'не назначены'}
        </p>
      </div>

      {external ? (
        <Card>
          <CardHeader>
            <CardTitle>Внешний преподаватель</CardTitle>
            <CardDescription>
              Вам доступны только назначенные студенты и выставление оценок. Проверка недель и
              возврат на доработку недоступны.
            </CardDescription>
          </CardHeader>
        </Card>
      ) : (
        <Card>
          <CardHeader>
            <CardTitle>Рабочий стол</CardTitle>
            <CardDescription>
              Разделы появятся по мере готовности: справочники, пользователи, приказы и назначения,
              дневники, проверка, отчёты.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <p className="text-sm text-muted-foreground">
              Сейчас доступен только вход и управление паролем.
            </p>
          </CardContent>
        </Card>
      )}
    </div>
  )
}
