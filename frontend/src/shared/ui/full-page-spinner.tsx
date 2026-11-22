import { Spinner } from '@/components/ui/spinner'

export function FullPageSpinner({ label = 'Загрузка…' }: { label?: string }) {
  return (
    <div className="flex min-h-screen flex-col items-center justify-center gap-3 text-muted-foreground">
      <Spinner className="size-6" />
      <p className="text-sm">{label}</p>
    </div>
  )
}
