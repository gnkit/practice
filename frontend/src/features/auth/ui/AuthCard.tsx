import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { LanguageSwitcher } from '@/app/layouts/LanguageSwitcher'
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'

export interface AuthCardProps {
  title: string
  description?: ReactNode | undefined
  children: ReactNode
  footer?: ReactNode | undefined
}

export function AuthCard({ title, description, children, footer }: AuthCardProps) {
  const { t } = useTranslation()

  return (
    <main className="flex min-h-screen items-center justify-center bg-muted/40 p-6">
      <Card className="w-full max-w-md">
        <div className="flex justify-center px-6 pt-6">
          <img src="/logo-du.png" alt={t('app.name')} className="h-16 w-auto object-contain" />
        </div>
        <CardHeader className="flex-row items-start justify-between gap-4">
          <div className="space-y-1.5">
            <CardTitle>{title}</CardTitle>
            {description ? <CardDescription>{description}</CardDescription> : null}
          </div>
          <LanguageSwitcher />
        </CardHeader>
        <CardContent>{children}</CardContent>
        {footer ? (
          <CardFooter className="text-sm text-muted-foreground">{footer}</CardFooter>
        ) : null}
      </Card>
    </main>
  )
}
