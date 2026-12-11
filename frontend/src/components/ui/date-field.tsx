import { CalendarDays, X } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { Matcher } from 'react-day-picker'
import { Calendar } from '@/components/ui/calendar'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { formatIsoDate, isoToLocalDate, localDateToIso } from '@/lib/dates'
import { cn } from '@/lib/utils'

export interface DateFieldProps {
  id?: string | undefined
  name?: string | undefined
  value: string
  onChange: (value: string) => void
  onBlur?: (() => void) | undefined
  'aria-label'?: string
  'aria-describedby'?: string
  'aria-required'?: boolean
  placeholder?: string | undefined
  disabled?: boolean | undefined
  min?: string | undefined
  max?: string | undefined
  clearable?: boolean | undefined
  invalid?: boolean | undefined
  className?: string | undefined
}

/**
 * Date-only field: the value stays ISO `YYYY-MM-DD`, the display is always
 * `dd.mm.yyyy`, and the calendar works with local noon dates so no timezone
 * can shift the selected day.
 */
export function DateField({
  id,
  name,
  value,
  onChange,
  onBlur,
  'aria-label': ariaLabel,
  'aria-describedby': ariaDescribedBy,
  'aria-required': ariaRequired,
  placeholder,
  disabled = false,
  min,
  max,
  clearable = false,
  invalid = false,
  className,
}: DateFieldProps) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const selected = isoToLocalDate(value)
  const minDate = min ? isoToLocalDate(min) : null
  const maxDate = max ? isoToLocalDate(max) : null
  const [month, setMonth] = useState<Date>(() => selected ?? minDate ?? new Date())
  const disabledDays: Matcher[] = []

  if (minDate !== null) {
    disabledDays.push({ before: minDate })
  }

  if (maxDate !== null) {
    disabledDays.push({ after: maxDate })
  }

  const handleOpenChange = (next: boolean) => {
    if (next) {
      setMonth(selected ?? minDate ?? new Date())
    }

    setOpen(next)
  }

  return (
    <div className={cn('flex items-center gap-1', className)}>
      {name ? <input type="hidden" name={name} value={value} /> : null}

      <Popover open={open} onOpenChange={handleOpenChange}>
        <PopoverTrigger asChild>
          <button
            id={id}
            type="button"
            disabled={disabled}
            aria-label={ariaLabel ?? t('common.pickDate')}
            aria-describedby={ariaDescribedBy}
            aria-required={ariaRequired}
            aria-haspopup="dialog"
            aria-invalid={invalid || undefined}
            onBlur={onBlur}
            className={cn(
              'flex h-9 w-full items-center gap-2 rounded-md border border-input bg-transparent px-3 py-1 text-left text-sm shadow-sm transition-colors',
              'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
              'disabled:cursor-not-allowed disabled:opacity-50',
              invalid && 'border-destructive',
            )}
          >
            <CalendarDays className="size-4 shrink-0 text-muted-foreground" />
            <span className={cn('truncate', value === '' && 'text-muted-foreground')}>
              {value === '' ? (placeholder ?? t('common.datePlaceholder')) : formatIsoDate(value)}
            </span>
          </button>
        </PopoverTrigger>

        <PopoverContent>
          <Calendar
            selected={selected ?? undefined}
            month={month}
            onMonthChange={setMonth}
            defaultMonth={month}
            disabled={disabledDays.length > 0 ? disabledDays : undefined}
            onSelect={(date) => {
              if (date === undefined) {
                return
              }

              onChange(localDateToIso(date))
              setOpen(false)
            }}
          />
        </PopoverContent>
      </Popover>

      {clearable && value !== '' && !disabled ? (
        <button
          type="button"
          aria-label={t('common.clearDate')}
          className="rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          onClick={() => {
            onChange('')
            setOpen(false)
          }}
        >
          <X className="size-4" />
        </button>
      ) : null}
    </div>
  )
}
