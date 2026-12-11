import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'

export interface ErrorStateProps {
  title?: string | undefined
  message?: string | undefined
  onRetry?: (() => void) | undefined
}

export function ErrorState({ title, message, onRetry }: ErrorStateProps) {
  const { t } = useTranslation()

  return (
    <div className="mx-auto flex min-h-[60vh] max-w-lg items-center p-6">
      <Card className="w-full">
        <CardHeader>
          <CardTitle>{title ?? t('common.loadFailed')}</CardTitle>
          {message ? <CardDescription>{message}</CardDescription> : null}
        </CardHeader>
        {onRetry ? (
          <CardContent>
            <Button variant="outline" onClick={onRetry}>
              {t('common.retry')}
            </Button>
          </CardContent>
        ) : null}
      </Card>
    </div>
  )
}
