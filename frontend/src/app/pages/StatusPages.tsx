import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { buttonVariants } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { cn } from '@/lib/utils'

export function NotFoundPage() {
  const { t } = useTranslation()

  return (
    <main className="flex min-h-screen items-center justify-center p-6">
      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle>{t('errors.notFoundTitle')}</CardTitle>
          <CardDescription>{t('errors.notFoundDescription')}</CardDescription>
        </CardHeader>
        <CardContent>
          <Link to="/" className={cn(buttonVariants())}>
            {t('errors.home')}
          </Link>
        </CardContent>
      </Card>
    </main>
  )
}

export function ForbiddenPage() {
  const { t } = useTranslation()

  return (
    <main className="flex min-h-screen items-center justify-center p-6">
      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle>{t('errors.forbiddenTitle')}</CardTitle>
          <CardDescription>{t('errors.forbiddenDescription')}</CardDescription>
        </CardHeader>
        <CardContent>
          <Link to="/" className={cn(buttonVariants({ variant: 'outline' }))}>
            {t('errors.home')}
          </Link>
        </CardContent>
      </Card>
    </main>
  )
}
