import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { DateField } from '@/components/ui/date-field'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/dialog'
import { FieldError } from '@/components/ui/field-error'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { localIsoDate } from '@/lib/dates'
import { applyFieldErrors } from '@/lib/form-errors'
import type { DiaryItem } from '../api/ordersApi'
import { bulkSubmissionSchema, type BulkSubmissionValues } from '../model/schemas'
import { useBulkOpenSubmission } from '../model/useOrders'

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
  const [error, setError] = useState<string | null>(null)
  const form = useForm<BulkSubmissionValues>({
    resolver: zodResolver(bulkSubmissionSchema),
    defaultValues: { until: localIsoDate(7), confirmed: false },
  })
  const until = useWatch({ control: form.control, name: 'until' })

  const onSubmit = form.handleSubmit(async (values) => {
    setError(null)

    try {
      const result = await mutation.mutateAsync({
        diary_ids: diaries.map((diary) => diary.id),
        until: values.until,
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
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, form.setError, ['until'] as const)
      setError(apiError.message)
    }
  })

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
          form.reset({ until: localIsoDate(7), confirmed: false })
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

        <form className="space-y-4" noValidate onSubmit={onSubmit}>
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
            <DateField
              id="bulk-open-until"
              aria-label={t('orders.diary.openSubmissionUntil')}
              value={until}
              min={localIsoDate(0)}
              max={localIsoDate(7)}
              aria-required
              aria-describedby="bulk-open-until-hint"
              onChange={(value) => {
                form.setValue('until', value, {
                  shouldDirty: true,
                  shouldValidate: true,
                })
              }}
            />
            <p id="bulk-open-until-hint" className="text-xs text-muted-foreground">
              {t('orders.diary.maxDays')}
            </p>
            <FieldError message={form.formState.errors.until?.message} />
          </div>

          <div className="space-y-1">
            <label className="flex items-start gap-2 text-sm">
              <input
                type="checkbox"
                className="mt-1"
                {...form.register('confirmed')}
              />
              <span>{t('orders.diaryList.extendConfirm')}</span>
            </label>
            <FieldError message={form.formState.errors.confirmed?.message} />
          </div>

          <DialogFooter>
            <Button
              type="button"
              variant="outline"
              disabled={mutation.isPending}
              onClick={() => setOpen(false)}
            >
              {t('common.cancel')}
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              {mutation.isPending ? <Spinner /> : null}
              {t('orders.diaryList.extendSubmit')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
