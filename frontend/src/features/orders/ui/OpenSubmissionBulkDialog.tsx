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
  DialogTrigger,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import type { DiaryItem } from '../api/ordersApi'
import { useBulkOpenSubmission } from '../model/useOrders'

function localIsoDate(offsetDays: number): string {
  const date = new Date()
  date.setDate(date.getDate() + offsetDays)

  const pad = (value: number) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

/**
 * 093 — group submission-window extension. The dialog opens every closed
 * draft week of the selected diaries until one common deadline; the server
 * recomputes eligibility and stays authoritative.
 */
export function OpenSubmissionBulkDialog({
  diaries,
  onDone,
}: {
  diaries: DiaryItem[]
  onDone?: () => void
}) {
  const { t } = useTranslation()
  const mutation = useBulkOpenSubmission()
  const [open, setOpen] = useState(false)
  const [until, setUntil] = useState(localIsoDate(7))
  const [reason, setReason] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const submit = async () => {
    setError(null)

    if (!until) {
      setError(t('orders.validation.submissionUntilRequired'))
      return
    }

    if (until < localIsoDate(0)) {
      setError(t('orders.validation.submissionUntilPast'))
      return
    }

    if (reason.trim().length < 5) {
      setError(t('orders.validation.submissionReasonMin'))
      return
    }

    if (!confirmed) {
      setError(t('orders.diaryList.extendConfirmRequired'))
      return
    }

    try {
      const result = await mutation.mutateAsync({
        diary_ids: diaries.map((diary) => diary.id),
        until,
        reason: reason.trim(),
      })

      setOpen(false)

      toast.success(
        t('orders.diaryList.bulkOpenedToast', {
          opened: result.opened,
          skipped: result.skipped.length,
        }),
      )

      if (result.skipped.length > 0) {
        const names = result.skipped
          .map((entry) => diaries.find((diary) => diary.id === entry.diary_id))
          .map(
            (diary) =>
              diary?.assignment?.student.full_name ?? t('orders.diary.fallbackTitle'),
          )
          .join(', ')

        toast.warning(t('orders.diaryList.bulkSkippedToast', { students: names }))
      }

      onDone?.()
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const triggerLabel =
    diaries.length > 0
      ? t('orders.diaryList.extendOverdueCount', { count: diaries.length })
      : t('orders.diaryList.extendOverdue')

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (mutation.isPending) {
          return
        }

        if (next) {
          setUntil(localIsoDate(7))
          setReason('')
          setConfirmed(false)
          setError(null)
        }

        setOpen(next)
      }}
    >
      <DialogTrigger asChild>
        <Button
          variant="outline"
          size="sm"
          disabled={diaries.length === 0}
        >
          {triggerLabel}
        </Button>
      </DialogTrigger>

      <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('orders.diaryList.extendOverdueTitle')}</DialogTitle>
          <DialogDescription>
            {t('orders.diaryList.extendOverdueDescription')}
          </DialogDescription>
        </DialogHeader>

        {error ? <Alert variant="destructive">{error}</Alert> : null}

        <div className="space-y-2">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.diaryList.selectedStudents')} ({diaries.length})
          </p>
          <ul className="max-h-40 overflow-y-auto rounded-md border p-3 text-sm">
            {diaries.map((diary) => (
              <li key={diary.id}>
                {diary.assignment?.student.full_name ??
                  t('orders.diary.fallbackTitle')}
              </li>
            ))}
          </ul>
        </div>

        <div className="space-y-2">
          <Label htmlFor="bulk-open-until">{t('orders.diary.openSubmissionUntil')}</Label>
          <Input
            id="bulk-open-until"
            type="date"
            value={until}
            min={localIsoDate(0)}
            max={localIsoDate(30)}
            aria-required="true"
            aria-describedby="bulk-open-until-hint"
            onChange={(event) => setUntil(event.target.value)}
          />
          <p id="bulk-open-until-hint" className="text-xs text-muted-foreground">
            {t('orders.diary.maxDays')}
          </p>
        </div>

        <div className="space-y-2">
          <Label htmlFor="bulk-open-reason">{t('orders.diary.submissionReason')}</Label>
          <textarea
            id="bulk-open-reason"
            rows={3}
            maxLength={500}
            aria-required="true"
            aria-describedby="bulk-open-reason-hint"
            className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            value={reason}
            onChange={(event) => setReason(event.target.value)}
          />
          <p id="bulk-open-reason-hint" className="text-xs text-muted-foreground">
            {t('orders.diary.submissionReasonHint')}
          </p>
        </div>

        <label className="flex items-start gap-2 text-sm">
          <input
            type="checkbox"
            className="mt-1"
            checked={confirmed}
            onChange={(event) => setConfirmed(event.target.checked)}
          />
          <span>{t('orders.diaryList.extendConfirm')}</span>
        </label>

        <DialogFooter>
          <Button
            variant="outline"
            disabled={mutation.isPending}
            onClick={() => setOpen(false)}
          >
            {t('common.cancel')}
          </Button>
          <Button disabled={mutation.isPending} onClick={() => void submit()}>
            {mutation.isPending ? <Spinner /> : null}
            {t('orders.diaryList.extendSubmit')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
