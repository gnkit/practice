import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { addDaysIso } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import type { DiaryItem } from '../api/ordersApi'
import { WEEK_STATUS_TONES, weekStatusLabels } from '../model/labels'
import { useCorrectDiaryPeriod } from '../model/useOrders'

interface EditableWeek {
  id: number
  number: number
  starts_on: string
  ends_on: string
}

function initialWeeks(diary: DiaryItem): EditableWeek[] {
  return diary.weeks.map((week) => ({
    id: week.id,
    number: week.number,
    starts_on: week.starts_on,
    ends_on: week.ends_on,
  }))
}

function affectedWeekNumbers(diary: DiaryItem): number[] {
  return diary.weeks
    .filter(
      (week) =>
        week.status !== 'draft' ||
        week.report !== null ||
        week.explanation !== null ||
        week.school_confirmations.length > 0,
    )
    .map((week) => week.number)
}

export function DiaryPeriodCorrectionDialog({ diary }: { diary: DiaryItem }) {
  const { t } = useTranslation()
  const mutation = useCorrectDiaryPeriod()
  const [open, setOpen] = useState(false)
  const [weeks, setWeeks] = useState<EditableWeek[]>(() => initialWeeks(diary))
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const affected = affectedWeekNumbers(diary)

  const openDialog = () => {
    setWeeks(initialWeeks(diary))
    setReason('')
    setConfirmed(false)
    setError(null)
    setOpen(true)
  }

  const updateWeek = (index: number, field: 'starts_on' | 'ends_on', value: string) => {
    setWeeks((current) =>
      current.map((week, weekIndex) =>
        weekIndex === index ? { ...week, [field]: value } : week,
      ),
    )
  }

  const submit = async () => {
    setError(null)

    if (reason.trim().length < 5) {
      setError(t('orders.diary.correctPeriodReasonMin'))
      return
    }

    if (!confirmed) {
      setError(t('orders.diary.correctPeriodConfirmRequired'))
      return
    }

    for (const [index, week] of weeks.entries()) {
      if (!week.starts_on || !week.ends_on || week.ends_on < week.starts_on) {
        setError(t('orders.diary.correctPeriodDateOrder', { number: week.number }))
        return
      }

      const previous = weeks[index - 1]

      if (previous && week.starts_on !== addDaysIso(previous.ends_on, 1)) {
        setError(t('orders.diary.correctPeriodGap'))
        return
      }
    }

    try {
      await mutation.mutateAsync({
        id: diary.id,
        payload: {
          weeks: weeks.map((week) => ({
            id: week.id,
            starts_on: week.starts_on,
            ends_on: week.ends_on,
          })),
          reason: reason.trim(),
          confirm: confirmed,
        },
      })
      toast.success(t('orders.diary.correctPeriodSuccess'))
      setOpen(false)
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <>
      <Button variant="outline" size="sm" onClick={openDialog}>
        {t('orders.diary.correctPeriod')}
      </Button>

      <Dialog
        open={open}
        onOpenChange={(next) => {
          if (!mutation.isPending) {
            setOpen(next)
          }
        }}
      >
        <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{t('orders.diary.correctPeriodTitle')}</DialogTitle>
            <DialogDescription>{t('orders.diary.correctPeriodDescription')}</DialogDescription>
          </DialogHeader>

          {error ? <Alert variant="destructive">{error}</Alert> : null}

          {affected.length > 0 ? (
            <Alert>{t('orders.diary.correctPeriodWarning', { weeks: affected.join(', ') })}</Alert>
          ) : null}

          <div className="max-h-80 overflow-y-auto rounded-md border">
            <table className="w-full text-sm">
              <thead className="bg-muted/40 text-left">
                <tr>
                  <th className="px-3 py-2">{t('orders.label.no')}</th>
                  <th className="px-3 py-2">{t('orders.label.status')}</th>
                  <th className="px-3 py-2">{t('orders.label.from')}</th>
                  <th className="px-3 py-2">{t('orders.label.to')}</th>
                </tr>
              </thead>
              <tbody>
                {weeks.map((week, index) => {
                  const source = diary.weeks.find((item) => item.id === week.id)

                  return (
                    <tr key={week.id} className="border-t">
                      <td className="px-3 py-2">{week.number}</td>
                      <td className="px-3 py-2">
                        {source ? (
                          <StatusBadge
                            label={weekStatusLabels()[source.status] ?? source.status}
                            tone={WEEK_STATUS_TONES[source.status] ?? 'neutral'}
                          />
                        ) : (
                          '—'
                        )}
                      </td>
                      <td className="px-3 py-2">
                        <Input
                          type="date"
                          aria-label={t('orders.diary.correctPeriodStart', {
                            number: week.number,
                          })}
                          value={week.starts_on}
                          onChange={(event) =>
                            updateWeek(index, 'starts_on', event.target.value)
                          }
                        />
                      </td>
                      <td className="px-3 py-2">
                        <Input
                          type="date"
                          aria-label={t('orders.diary.correctPeriodEnd', {
                            number: week.number,
                          })}
                          value={week.ends_on}
                          onChange={(event) => updateWeek(index, 'ends_on', event.target.value)}
                        />
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>

          <div className="space-y-2">
            <Label htmlFor={`period-reason-${diary.id}`}>{t('orders.diary.correctPeriodReason')}</Label>
            <textarea
              id={`period-reason-${diary.id}`}
              rows={3}
              maxLength={500}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
            <p className="text-xs text-muted-foreground">{t('orders.diary.correctPeriodReasonHint')}</p>
          </div>

          <label className="flex items-start gap-2 text-sm">
            <input
              type="checkbox"
              className="mt-1"
              checked={confirmed}
              onChange={(event) => setConfirmed(event.target.checked)}
            />
            <span>{t('orders.diary.correctPeriodConfirm')}</span>
          </label>

          <DialogFooter>
            <Button variant="outline" onClick={() => setOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button disabled={mutation.isPending} onClick={() => void submit()}>
              {mutation.isPending ? <Spinner /> : null}
              {t('orders.diary.correctPeriodSubmit')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )
}
