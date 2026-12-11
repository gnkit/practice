import type { ComponentProps } from 'react'
import { enUS, kk, ru } from 'date-fns/locale'
import { format } from 'date-fns'
import { useEffect, useRef, type CSSProperties } from 'react'
import { useTranslation } from 'react-i18next'
import { DayPicker, type DayButtonProps, type PropsBase, type PropsSingle } from 'react-day-picker'
import 'react-day-picker/style.css'
import { localDateToIso } from '@/lib/dates'
import { cn } from '@/lib/utils'

export type CalendarProps = Pick<
  PropsBase,
  'disabled' | 'defaultMonth' | 'month' | 'onMonthChange' | 'className'
> &
  Pick<PropsSingle, 'selected' | 'onSelect'>

function CalendarDayButton({ day, modifiers, ...props }: DayButtonProps) {
  const ref = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (modifiers.focused) {
      ref.current?.focus()
    }
  }, [modifiers.focused])

  return <button {...props} ref={ref} type="button" data-date={localDateToIso(day.date)} />
}

export function Calendar({
  className,
  selected,
  onSelect,
  disabled,
  month,
  onMonthChange,
  defaultMonth,
}: CalendarProps) {
  const { t, i18n } = useTranslation()
  const language = i18n.resolvedLanguage ?? i18n.language
  const locale = language.startsWith('kk') ? kk : language.startsWith('en') ? enUS : ru
  const visibleMonth = month ?? selected ?? defaultMonth ?? new Date()
  const style = {
    '--rdp-accent-color': 'var(--primary)',
    '--rdp-accent-background-color': 'var(--accent)',
    '--rdp-day-height': '2.25rem',
    '--rdp-day-width': '2.25rem',
    '--rdp-day_button-height': '2rem',
    '--rdp-day_button-width': '2rem',
  } as CSSProperties

  return (
    <div data-calendar-month={localDateToIso(visibleMonth).slice(0, 7)}>
      <DayPicker
        {...({
          mode: 'single',
          locale,
          selected,
          onSelect,
          disabled,
          month,
          onMonthChange,
          defaultMonth,
          className: cn('rdp-root p-2 text-sm', className),
          style,
          components: { DayButton: CalendarDayButton },
          labels: {
            labelPrevious: () => t('common.previousMonth'),
            labelNext: () => t('common.nextMonth'),
            labelDayButton: (date: Date) => format(date, 'PPPP', { locale }),
          },
        } as ComponentProps<typeof DayPicker>)}
      />
    </div>
  )
}
