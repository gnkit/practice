import { cn } from '@/lib/utils'

export function FieldError({
  message,
  className,
}: {
  message?: string | undefined
  className?: string
}) {
  if (!message) {
    return null
  }

  return (
    <p role="alert" className={cn('text-sm text-destructive', className)}>
      {message}
    </p>
  )
}
