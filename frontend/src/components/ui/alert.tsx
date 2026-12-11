import type { HTMLAttributes } from 'react'
import { cn } from '@/lib/utils'

type AlertVariant = 'default' | 'destructive' | 'warning'

const variants: Record<AlertVariant, string> = {
  default: 'border-border bg-muted text-foreground',
  destructive: 'border-destructive/40 bg-destructive/10 text-destructive',
  warning: 'border-amber-500/40 bg-amber-500/10 text-amber-900 dark:text-amber-200',
}

export interface AlertProps extends HTMLAttributes<HTMLDivElement> {
  variant?: AlertVariant | undefined
}

export function Alert({ className, variant = 'default', ...props }: AlertProps) {
  return (
    <div
      role="alert"
      className={cn('rounded-lg border px-4 py-3 text-sm', variants[variant], className)}
      {...props}
    />
  )
}
