import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'

export interface ErrorStateProps {
  title?: string
  message?: string
  onRetry?: () => void
}

export function ErrorState({
  title = 'Не удалось загрузить данные',
  message,
  onRetry,
}: ErrorStateProps) {
  return (
    <main className="mx-auto flex min-h-screen max-w-lg items-center p-6">
      <Card className="w-full">
        <CardHeader>
          <CardTitle>{title}</CardTitle>
          {message ? <CardDescription>{message}</CardDescription> : null}
        </CardHeader>
        {onRetry ? (
          <CardContent>
            <Button variant="outline" onClick={onRetry}>
              Повторить
            </Button>
          </CardContent>
        ) : null}
      </Card>
    </main>
  )
}
