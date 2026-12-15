import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import type { TFunction } from 'i18next'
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
import { Spinner } from '@/components/ui/spinner'
import { formatIsoDate } from '@/lib/dates'
import { toApiError } from '@/lib/api-error'
import type { OrderAssignmentPreview, OrderAssignmentResult } from '../api/ordersApi'
import {
  partialOrderAssignments,
  useCreateOrderAssignments,
  useOrderAssignmentPreview,
  useOrderDetails,
} from '../model/useOrders'

interface OrderAssignmentsDialogProps {
  open: boolean
  orderId: number
  sectionId?: number | undefined
  groupId?: number | undefined
  onOpenChange: (open: boolean) => void
  onDone?: (() => void) | undefined
}

function statusLabel(t: TFunction, status: string): string {
  if (status === 'create') {
    return t('orders.assignment.fromOrder.statusCreate')
  }

  if (status === 'warning') {
    return t('orders.assignment.fromOrder.statusWarning')
  }

  return t('orders.assignment.fromOrder.statusSkip')
}

export function OrderAssignmentsDialog({
  open,
  orderId,
  sectionId,
  groupId,
  onOpenChange,
  onDone,
}: OrderAssignmentsDialogProps) {
  const { t } = useTranslation()
  const { order } = useOrderDetails(open ? orderId : 0)
  const previewMutation = useOrderAssignmentPreview()
  const createMutation = useCreateOrderAssignments()

  const [preview, setPreview] = useState<OrderAssignmentPreview | null>(null)
  const [result, setResult] = useState<OrderAssignmentResult | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [progress, setProgress] = useState<{ created: number; remaining: number } | null>(null)

  // Spec 123: place and tutor always come from the order rows.
  const payload = () => ({
    section_id: sectionId,
    group_id: groupId,
  })

  const runPreview = async () => {
    setError(null)

    try {
      const planned = await previewMutation.mutateAsync({ orderId, payload: payload() })
      setPreview(planned)
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const runApply = async () => {
    // A retry continues the same operation: seed the loop with what the
    // failed attempt already created so the final counts stay cumulative.
    const previous = result ?? undefined

    setError(null)
    setResult(null)
    setProgress(null)

    try {
      const created = await createMutation.mutateAsync({
        orderId,
        payload: payload(),
        onProgress: setProgress,
        previous,
      })
      setResult(created)
      setProgress({ created: created.created.length, remaining: created.remaining })

      if (created.created.length > 0) {
        onDone?.()
      }

      if (created.remaining > 0) {
        toast.warning(
          t('orders.assignment.fromOrder.partialToast', {
            created: created.created.length,
            remaining: created.remaining,
          }),
        )
        await runPreview()

        return
      }

      if (created.skipped.length > 0) {
        // Rows can become invalid between preview and apply. Keep the dialog
        // open so the reasons stay visible instead of a toast-only count.
        toast.success(
          t('orders.assignment.fromOrder.createdToast', {
            created: created.created.length,
            skipped: created.skipped.length,
          }),
        )
        await runPreview()

        return
      }

      toast.success(
        t('orders.assignment.fromOrder.createdToast', {
          created: created.created.length,
          skipped: 0,
        }),
      )
      onOpenChange(false)
    } catch (failure) {
      // The loop may have created some batches before failing; show them and
      // offer a restart. Re-running is safe: the server skips created rows.
      const partial = partialOrderAssignments(failure)

      if (partial !== null) {
        setResult(partial)
        setProgress({ created: partial.created.length, remaining: partial.remaining })
      }

      setError(toApiError(failure).message)
    }
  }

  const pending = previewMutation.isPending || createMutation.isPending
  const readyCount = preview ? preview.summary.create + preview.summary.warning : 0
  const hasRows = preview !== null && preview.students.length > 0

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        if (!next && pending) {
          return
        }

        onOpenChange(next)
      }}
    >
      <DialogContent className="max-h-[90vh] max-w-4xl overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t('orders.assignment.fromOrder.title')}</DialogTitle>
          <DialogDescription>{t('orders.assignment.fromOrder.description')}</DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          {order?.status === 'draft' ? (
            <Alert>{t('orders.assignment.fromOrder.draftHint')}</Alert>
          ) : null}

          {hasRows ? (
            <div className="space-y-2">
              <p className="text-sm font-medium">
                {t('orders.assignment.fromOrder.summary', {
                  create: preview.summary.create,
                  warning: preview.summary.warning,
                  skip: preview.summary.skip,
                  weeks: preview.summary.weeks,
                })}
              </p>

              <div className="max-h-80 overflow-y-auto rounded-md border">
                <table className="w-full text-sm">
                  <thead className="bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                    <tr>
                      <th className="px-3 py-2">{t('orders.label.student')}</th>
                      <th className="px-3 py-2">{t('orders.label.institution')}</th>
                      <th className="px-3 py-2">{t('orders.label.tutor')}</th>
                      <th className="px-3 py-2">{t('orders.label.period')}</th>
                      <th className="px-3 py-2">{t('orders.label.status')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {preview.students.map((row, index) => (
                      <tr
                        key={`${row.student_id}-${row.starts_on ?? 'no-date'}-${index}`}
                        className="border-t"
                      >
                        <td className="px-3 py-2">
                          <p className="font-medium">{row.student?.full_name ?? '—'}</p>
                          <p className="text-xs text-muted-foreground">{row.student?.iin ?? ''}</p>
                        </td>
                        <td className="px-3 py-2">
                          <p>
                            {row.place_label ??
                              (row.institution_id === null
                                ? t('orders.assignment.fromOrder.notSet')
                                : `#${row.institution_id}`)}
                          </p>
                          {row.institution_id === null ? (
                            <p className="text-xs text-muted-foreground">
                              {t('orders.assignment.fromOrder.notSet')}
                            </p>
                          ) : null}
                        </td>
                        <td className="px-3 py-2">
                          <p>
                            {row.supervisor_label ??
                              (row.tutor_id === null
                                ? t('orders.assignment.fromOrder.notSet')
                                : `#${row.tutor_id}`)}
                          </p>
                          {row.tutor_id === null ? (
                            <p className="text-xs text-muted-foreground">
                              {t('orders.assignment.fromOrder.notSet')}
                            </p>
                          ) : null}
                        </td>
                        <td className="px-3 py-2">
                          {row.starts_on && row.ends_on
                            ? `${formatIsoDate(row.starts_on)} — ${formatIsoDate(row.ends_on)}`
                            : t('orders.assignment.fromOrder.noDates')}
                        </td>
                        <td className="px-3 py-2">
                          <p>{statusLabel(t, row.status)}</p>
                          {row.reason ? (
                            <p className="text-xs text-muted-foreground">
                              {t(`orders.assignment.skip.${row.reason}`, {
                                defaultValue: row.reason,
                              })}
                            </p>
                          ) : null}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          ) : null}

          {createMutation.isPending ? (
            <Alert>
              {progress === null
                ? t('orders.assignment.fromOrder.progressStarting')
                : t('orders.assignment.fromOrder.progress', {
                    created: progress.created,
                    remaining: progress.remaining,
                  })}
            </Alert>
          ) : null}

          {result && result.remaining > 0 && !createMutation.isPending ? (
            <Alert>
              {t('orders.assignment.fromOrder.resultRemaining', {
                created: result.created.length,
                remaining: result.remaining,
              })}
            </Alert>
          ) : null}

          {result && result.skipped.length > 0 ? (
            <Alert>
              {t('orders.assignment.fromOrder.skippedToast', {
                skipped: result.skipped.length,
              })}
            </Alert>
          ) : null}
        </div>

        <DialogFooter>
          {error !== null && result !== null && result.remaining > 0 ? (
            <Button
              variant="outline"
              onClick={() => {
                void runApply()
              }}
              disabled={pending}
            >
              {t('orders.assignment.fromOrder.retry')}
            </Button>
          ) : null}
          <Button
            variant="outline"
            onClick={() => {
              void runPreview()
            }}
            disabled={pending || order?.status === 'draft'}
          >
            {previewMutation.isPending ? <Spinner /> : t('orders.assignment.check')}
          </Button>
          <Button
            onClick={() => {
              void runApply()
            }}
            disabled={pending || !preview || readyCount === 0 || order?.status === 'draft'}
          >
            {createMutation.isPending ? <Spinner /> : t('orders.assignment.fromOrder.create')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
