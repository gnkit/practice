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
import { UserSelect } from '@/features/users/ui/UserSelect'
import { toApiError } from '@/lib/api-error'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import type { BulkAssignmentUpdatePreview, BulkAssignmentUpdateResult } from '../api/ordersApi'
import { loadInstitutionOptions } from '../model/remoteOptions'
import { useBulkAssignmentUpdate, useBulkAssignmentUpdatePreview } from '../model/useOrders'

interface BulkAssignmentUpdateDialogProps {
  open: boolean
  ids: number[]
  onOpenChange: (open: boolean) => void
  onDone?: (() => void) | undefined
}

/** Server limit for one bulk update request. Larger selections are chunked. */
const CHUNK_SIZE = 500

export function BulkAssignmentUpdateDialog({
  open,
  ids,
  onOpenChange,
  onDone,
}: BulkAssignmentUpdateDialogProps) {
  const { t } = useTranslation()
  const previewMutation = useBulkAssignmentUpdatePreview()
  const applyMutation = useBulkAssignmentUpdate()

  const [institutionId, setInstitutionId] = useState('')
  const [tutorId, setTutorId] = useState('')
  const [reason, setReason] = useState('')
  const [confirm, setConfirm] = useState(false)
  const [preview, setPreview] = useState<BulkAssignmentUpdatePreview | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [applied, setApplied] = useState<{
    updated: BulkAssignmentUpdateResult['updated']
    skipped: BulkAssignmentUpdateResult['skipped']
    chunks: number
  }>({ updated: [], skipped: [], chunks: 0 })

  const targets = () => ({
    institution_id: institutionId === '' ? undefined : Number(institutionId),
    tutor_id: tutorId === '' ? undefined : Number(tutorId),
    reason: reason.trim() === '' ? undefined : reason.trim(),
    confirm,
  })

  // The endpoint accepts at most 500 ids; a "select all filtered" selection
  // can be larger, so preview and apply walk it in chunks in one click.
  const chunks = (): number[][] => {
    const result: number[][] = []

    for (let index = 0; index < ids.length; index += CHUNK_SIZE) {
      result.push(ids.slice(index, index + CHUNK_SIZE))
    }

    return result
  }

  const validate = (): string | null => {
    if (institutionId === '' && tutorId === '') {
      return t('orders.assignment.bulkEdit.targetRequired')
    }

    if (ids.length === 0) {
      return t('orders.assignment.bulkEdit.selectionRequired')
    }

    return null
  }

  const runPreview = async () => {
    const invalid = validate()

    if (invalid !== null) {
      setError(invalid)

      return
    }

    setError(null)

    try {
      const merged: BulkAssignmentUpdatePreview = {
        assignments: [],
        summary: { ready: 0, skipped: 0 },
      }

      for (const chunk of chunks()) {
        const result = await previewMutation.mutateAsync({ ids: chunk, ...targets() })

        merged.assignments.push(...result.assignments)
        merged.summary.ready += result.summary.ready
        merged.summary.skipped += result.summary.skipped
      }

      setPreview(merged)
      setApplied({ updated: [], skipped: [], chunks: 0 })
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const resetPreview = () => {
    setPreview(null)
    setApplied({ updated: [], skipped: [], chunks: 0 })
  }

  const runApply = async () => {
    const invalid = validate()

    if (invalid !== null) {
      setError(invalid)

      return
    }

    setError(null)

    // Chunks already applied in a failed attempt are not repeated; the server
    // would report them as `noop` and skew the counts.
    const chunkList = chunks()
    const updated = [...applied.updated]
    const skipped = [...applied.skipped]
    let done = applied.chunks

    try {
      for (let index = done; index < chunkList.length; index += 1) {
        const result = await applyMutation.mutateAsync({
          ids: chunkList[index]!,
          ...targets(),
        })

        updated.push(...result.updated)
        skipped.push(...result.skipped)
        done = index + 1
        setApplied({ updated: [...updated], skipped: [...skipped], chunks: done })
      }

      toast.success(
        t('orders.assignment.bulkEdit.updatedToast', {
          updated: updated.length,
          skipped: skipped.length,
        }),
      )

      if (skipped.length > 0) {
        // Keep the applied/skipped rows on screen instead of closing on a
        // partial result.
        setPreview({
          assignments: [...updated, ...skipped],
          summary: { ready: 0, skipped: skipped.length },
        })
        onDone?.()

        return
      }

      onDone?.()
      onOpenChange(false)
    } catch (failure) {
      if (updated.length > 0 || skipped.length > 0) {
        setPreview({
          assignments: [...updated, ...skipped],
          summary: { ready: 0, skipped: skipped.length },
        })
        onDone?.()
      }

      setError(toApiError(failure).message)
    }
  }

  const pending = previewMutation.isPending || applyMutation.isPending
  const readyCount = preview ? preview.summary.ready : 0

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
          <DialogTitle>{t('orders.assignment.bulkEdit.title')}</DialogTitle>
          <DialogDescription>
            {t('orders.assignment.bulkEdit.description', { count: ids.length })}
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-4">
          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="grid gap-4 sm:grid-cols-2">
            <RemoteSelect
              id="bulk-update-institution"
              label={t('orders.label.institution')}
              value={institutionId}
              placeholder={t('orders.assignment.bulkEdit.keepValue')}
              queryKey="institutions"
              load={loadInstitutionOptions}
              disabled={pending}
              onChange={(value) => {
                setInstitutionId(value)
                resetPreview()
              }}
            />

            <UserSelect
              id="bulk-update-tutor"
              label={t('orders.label.tutor')}
              value={tutorId}
              role="teacher"
              placeholder={t('orders.assignment.bulkEdit.keepValue')}
              disabled={pending}
              onChange={(value) => {
                setTutorId(value)
                resetPreview()
              }}
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor="bulk-update-reason">{t('orders.assignment.bulkEdit.reason')}</Label>
            <Input
              id="bulk-update-reason"
              value={reason}
              maxLength={500}
              disabled={pending}
              onChange={(event) => {
                setReason(event.target.value)
                resetPreview()
              }}
            />
            <p className="text-xs text-muted-foreground">
              {t('orders.assignment.bulkEdit.reasonHint')}
            </p>
          </div>

          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={confirm}
              disabled={pending}
              onChange={(event) => {
                setConfirm(event.target.checked)
                resetPreview()
              }}
            />
            {t('orders.assignment.bulkEdit.confirm')}
          </label>

          {preview ? (
            <div className="space-y-2">
              <p className="text-sm font-medium">
                {t('orders.assignment.bulkEdit.summary', {
                  ready: preview.summary.ready,
                  skipped: preview.summary.skipped,
                })}
              </p>

              <div className="max-h-80 overflow-y-auto rounded-md border">
                <table className="w-full text-sm">
                  <thead className="bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                    <tr>
                      <th className="px-3 py-2">{t('orders.label.student')}</th>
                      <th className="px-3 py-2">{t('orders.label.order')}</th>
                      <th className="px-3 py-2">{t('orders.label.status')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {preview.assignments.map((row) => (
                      <tr key={row.id} className="border-t">
                        <td className="px-3 py-2">{row.student_name ?? '—'}</td>
                        <td className="px-3 py-2">{row.order_number ?? '—'}</td>
                        <td className="px-3 py-2">
                          <p>
                            {row.status === 'ready'
                              ? t('orders.assignment.bulkEdit.statusReady')
                              : row.status === 'updated'
                                ? t('orders.assignment.bulkEdit.statusUpdated')
                                : t('orders.assignment.bulkEdit.statusSkipped')}
                          </p>
                          {row.code ? (
                            <p className="text-xs text-muted-foreground">
                              {t(`orders.assignment.bulkEdit.code.${row.code}`, {
                                defaultValue: row.message ?? row.code,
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
        </div>

        <DialogFooter>
          {error !== null && applied.chunks > 0 && applied.chunks < chunks().length ? (
            <Button
              variant="outline"
              onClick={() => {
                void runApply()
              }}
              disabled={pending}
            >
              {t('orders.assignment.bulkEdit.continue')}
            </Button>
          ) : null}
          <Button
            variant="outline"
            onClick={() => {
              void runPreview()
            }}
            disabled={pending}
          >
            {previewMutation.isPending ? <Spinner /> : t('orders.assignment.check')}
          </Button>
          <Button
            onClick={() => {
              void runApply()
            }}
            disabled={pending || !preview || readyCount === 0}
          >
            {applyMutation.isPending ? <Spinner /> : t('orders.assignment.bulkEdit.apply')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
