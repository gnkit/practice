import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { roleLabel } from '@/features/auth/model/roles'
import { useUser } from '@/features/auth/model/useUser'
import { PageHeader } from '@/shared/ui/PageHeader'
import { ownProfileSchema, type OwnProfileValues } from '../model/schemas'
import { useUpdateOwnProfile } from '../model/useUsers'

export function ProfilePage() {
  const { user } = useUser()
  const mutation = useUpdateOwnProfile()
  const [error, setError] = useState<string | null>(null)

  const form = useForm<OwnProfileValues>({
    resolver: zodResolver(ownProfileSchema),
    defaultValues: { email: user?.email ?? '', phone: user?.phone ?? '' },
  })

  const onSubmit = form.handleSubmit(async (values) => {
    setError(null)

    try {
      await mutation.mutateAsync({
        email: values.email ? values.email : null,
        phone: values.phone ? values.phone : null,
      })
      toast.success('Контактные данные обновлены.')
    } catch (submitError) {
      const apiError = toApiError(submitError)
      const emailError = apiError.errors?.email?.[0]

      if (emailError) {
        form.setError('email', { type: 'server', message: emailError })
      }

      setError(apiError.message)
    }
  })

  return (
    <div className="space-y-6">
      <PageHeader
        title="Профиль"
        description="Контактные данные. ФИО, ИИН и роль меняет администратор."
      />

      <Card>
        <CardHeader>
          <CardTitle>Учётные данные</CardTitle>
          <CardDescription>Только для чтения</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 sm:grid-cols-2">
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">ФИО</p>
            <p className="text-sm font-medium">{user?.full_name || '—'}</p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">ИИН</p>
            <p className="font-mono text-sm">{user?.iin ?? '—'}</p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">Роль</p>
            <p className="text-sm">{user?.roles.map((role) => roleLabel(role, user.role_labels)).join(', ') || '—'}</p>
          </div>
          <div>
            <p className="text-xs uppercase tracking-wide text-muted-foreground">Статус</p>
            <p className="text-sm">{user?.status ?? '—'}</p>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Контакты</CardTitle>
          <CardDescription>Email и телефон для связи и уведомлений.</CardDescription>
        </CardHeader>
        <CardContent>
          <form className="max-w-md space-y-4" noValidate onSubmit={onSubmit}>
            {error ? <Alert variant="destructive">{error}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="profile-email">Email</Label>
              <Input id="profile-email" type="email" {...form.register('email')} />
              <FieldError message={form.formState.errors.email?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor="profile-phone">Телефон</Label>
              <Input id="profile-phone" placeholder="+77011234567" {...form.register('phone')} />
              <FieldError message={form.formState.errors.phone?.message} />
            </div>

            <Button type="submit" disabled={form.formState.isSubmitting}>
              {form.formState.isSubmitting ? <Spinner /> : null}
              Сохранить
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
