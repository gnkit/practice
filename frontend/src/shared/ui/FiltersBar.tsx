import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

export interface FiltersBarProps {
  children: ReactNode
  /** When provided, a reset button is rendered while `resetActive` is true. */
  onReset?: (() => void) | undefined
  resetActive?: boolean | undefined
  /** Responsive column classes for the field grid. */
  columnsClassName?: string | undefined
}

/**
 * Uniform filter layout for list pages: a responsive field grid plus a
 * reset button that only appears while filters/search are active.
 */
export function FiltersBar({
  children,
  onReset,
  resetActive = false,
  columnsClassName = 'sm:grid-cols-2 lg:grid-cols-4',
}: FiltersBarProps) {
  const { t } = useTranslation()

  return (
    <div className="space-y-3">
      <div className={cn('grid gap-3', columnsClassName)}>{children}</div>
      {onReset && resetActive ? (
        <Button variant="outline" size="sm" onClick={onReset}>
          {t('common.resetFilters')}
        </Button>
      ) : null}
    </div>
  )
}
