import { Link } from 'react-router-dom'
import { buttonVariants } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { cn } from '@/lib/utils'

export function NotFoundPage() {
  return (
    <main className="flex min-h-screen items-center justify-center p-6">
      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle>Страница не найдена</CardTitle>
          <CardDescription>Проверьте адрес или вернитесь на рабочий стол.</CardDescription>
        </CardHeader>
        <CardContent>
          <Link to="/" className={cn(buttonVariants())}>
            На главную
          </Link>
        </CardContent>
      </Card>
    </main>
  )
}

export function ForbiddenPage() {
  return (
    <main className="flex min-h-screen items-center justify-center p-6">
      <Card className="w-full max-w-md">
        <CardHeader>
          <CardTitle>Доступ запрещён</CardTitle>
          <CardDescription>У вашей роли нет прав на этот раздел.</CardDescription>
        </CardHeader>
        <CardContent>
          <Link to="/" className={cn(buttonVariants({ variant: 'outline' }))}>
            На главную
          </Link>
        </CardContent>
      </Card>
    </main>
  )
}
