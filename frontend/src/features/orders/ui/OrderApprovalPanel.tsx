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
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { toApiError, type ApiError } from '@/lib/api-error'
import { applyFieldErrors } from '@/lib/form-errors'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import {
  approveOrder,
  reopenOrder,
  returnOrder,
  revertSignOrder,
  signOrder,
  submitOrder,
  withdrawOrder,
  type OrderDetailItem,
} from '../api/ordersApi'
import {
  approveOrderSchema,
  reopenOrderSchema,
  returnOrderSchema,
  signOrderSchema,
  type ApproveOrderValues,
  type ReopenOrderValues,
  type ReturnOrderValues,
  type SignOrderValues,
} from '../model/schemas'

type DialogKind = 'approve' | 'return' | 'sign' | 'reopen' | null

export interface OrderApprovalPanelProps {
  order: OrderDetailItem
  onChanged: () => Promise<void> | void
  routeDirty?: boolean
  viewerId?: number | undefined
  showHeading?: boolean
}

function readinessMessage(error: ApiError): string {
  const readiness = error.body?.readiness

  if (Array.isArray(readiness)) {
    const messages = readiness
      .map((item) =>
        typeof item === 'object' && item !== null
          ? (item as { message?: unknown }).message
          : undefined,
      )
      .filter((message): message is string => typeof message === 'string' && message !== '')

    if (messages.length > 0) {
      return [...new Set(messages)].join(' ')
    }
  }

  return error.message
}

export function OrderApprovalPanel({
  order,
  onChanged,
  routeDirty = false,
  viewerId,
  showHeading = true,
}: OrderApprovalPanelProps) {
  const { t } = useTranslation()
  const [dialog, setDialog] = useState<DialogKind>(null)
  const [confirmSubmit, setConfirmSubmit] = useState(false)
  const [confirmWithdraw, setConfirmWithdraw] = useState(false)
  const [confirmRevert, setConfirmRevert] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState<string | null>(null)

  const approveForm = useForm<ApproveOrderValues>({
    resolver: zodResolver(approveOrderSchema),
    defaultValues: { comment: '' },
  })
  const returnForm = useForm<ReturnOrderValues>({
    resolver: zodResolver(returnOrderSchema),
    defaultValues: { comment: '' },
  })
  const reopenForm = useForm<ReopenOrderValues>({
    resolver: zodResolver(reopenOrderSchema),
    defaultValues: { reason: '' },
  })
  const signForm = useForm<SignOrderValues>({
    resolver: zodResolver(signOrderSchema),
    defaultValues: { number: order.number ?? '', registered_at: order.registered_at ?? '' },
  })
  const returnComment = useWatch({ control: returnForm.control, name: 'comment' })
  const reopenReason = useWatch({ control: reopenForm.control, name: 'reason' })
  const signNumber = useWatch({ control: signForm.control, name: 'number' })
  const signDate = useWatch({ control: signForm.control, name: 'registered_at' })
  const returnDisabled =
    pending !== null || returnComment.trim().length < 5 || returnComment.trim().length > 500
  const reopenDisabled =
    pending !== null || reopenReason.trim().length < 5 || reopenReason.trim().length > 500
  const signDisabled = pending !== null || signNumber.trim() === '' || signDate === ''

  const closeDialog = () => {
    if (pending !== null) {
      return
    }

    setDialog(null)
    setError(null)
    approveForm.reset({ comment: '' })
    returnForm.reset({ comment: '' })
    reopenForm.reset({ reason: '' })
  }

  const runConfirm = async (
    action: string,
    request: () => Promise<unknown>,
    successKey: string,
    after: () => void,
  ) => {
    setError(null)
    setPending(action)

    try {
      await request()
      toast.success(t(successKey))
      after()
      await onChanged()
    } catch (failure) {
      setError(readinessMessage(toApiError(failure)))
    } finally {
      setPending(null)
    }
  }

  const approvals = order.approvals ?? []
  const roleLabel = (role: string) => t(`orders.approval.roles.${role}`, { defaultValue: role })
  const decisionLabel = (decision: string) =>
    t(`orders.approval.decisions.${decision}`, { defaultValue: decision })

  const submitApprove = approveForm.handleSubmit(async (values) => {
    setError(null)
    setPending('approve')

    try {
      await approveOrder(order.id, values.comment.trim() === '' ? undefined : values.comment.trim())
      toast.success(t('orders.approval.approvedToast'))
      setDialog(null)
      approveForm.reset({ comment: '' })
      await onChanged()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, approveForm.setError, ['comment'] as const)
      setError(readinessMessage(apiError))
    } finally {
      setPending(null)
    }
  })

  const submitReturn = returnForm.handleSubmit(async (values) => {
    setError(null)
    setPending('return')

    try {
      await returnOrder(order.id, values.comment.trim())
      toast.success(t('orders.approval.returnedToast'))
      setDialog(null)
      returnForm.reset({ comment: '' })
      await onChanged()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, returnForm.setError, ['comment'] as const)
      setError(readinessMessage(apiError))
    } finally {
      setPending(null)
    }
  })

  const submitReopen = reopenForm.handleSubmit(async (values) => {
    setError(null)
    setPending('reopen')

    try {
      await reopenOrder(order.id, values.reason.trim())
      toast.success(t('orders.approval.reopenedToast'))
      setDialog(null)
      reopenForm.reset({ reason: '' })
      await onChanged()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, reopenForm.setError, ['reason'] as const)
      setError(readinessMessage(apiError))
    } finally {
      setPending(null)
    }
  })

  const submitSign = signForm.handleSubmit(async (values) => {
    setError(null)
    setPending('sign')

    try {
      await signOrder(order.id, {
        number: values.number.trim(),
        registered_at: values.registered_at,
      })
      toast.success(t('orders.editor.signed'))
      setDialog(null)
      await onChanged()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, signForm.setError, ['number', 'registered_at'] as const)
      setError(readinessMessage(apiError))
    } finally {
      setPending(null)
    }
  })

  const commentDialogOpen = dialog === 'approve' || dialog === 'return' || dialog === 'reopen'
  const latestRound = Math.max(0, ...(order.approvals ?? []).map((row) => row.round))
  const pendingRows = [...(order.approvals ?? [])]
    .filter((row) => row.round === latestRound && row.decision === 'pending')
    .sort((a, b) => a.step - b.step)
  const currentPendingStep = pendingRows[0]?.step
  const isFutureApprover =
    order.status === 'on_approval' &&
    !order.can_approve &&
    viewerId !== undefined &&
    pendingRows.some((row) => row.user_id === viewerId && row.step !== currentPendingStep)

  return (
    <section className="space-y-4 rounded-lg border p-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        {showHeading ? (
          <h2 className="text-lg font-semibold">{t('orders.approval.title')}</h2>
        ) : null}
        <div className="flex flex-wrap items-center gap-2">
          {order.can_submit ? (
            <Button
              size="sm"
              onClick={() => {
                setError(null)
                setConfirmSubmit(true)
              }}
              disabled={pending !== null || routeDirty}
              aria-describedby={routeDirty ? 'approval-route-dirty-hint' : undefined}
            >
              {t('orders.approval.submit')}
            </Button>
          ) : null}
          {order.can_approve ? (
            <Button
              size="sm"
              disabled={pending !== null}
              onClick={() => {
                approveForm.reset({ comment: '' })
                setError(null)
                setDialog('approve')
              }}
            >
              {t('orders.approval.approve')}
            </Button>
          ) : null}
          {order.can_return ? (
            <Button
              size="sm"
              variant="outline"
              disabled={pending !== null}
              onClick={() => {
                returnForm.reset({ comment: '' })
                setError(null)
                setDialog('return')
              }}
            >
              {t('orders.approval.return')}
            </Button>
          ) : null}
          {order.can_withdraw ? (
            <Button
              size="sm"
              variant="outline"
              disabled={pending !== null}
              onClick={() => {
                setError(null)
                setConfirmWithdraw(true)
              }}
            >
              {t('orders.approval.withdraw')}
            </Button>
          ) : null}
          {order.can_sign ? (
            <Button
              size="sm"
              disabled={pending !== null}
              onClick={() => {
                signForm.reset({
                  number: order.number ?? '',
                  registered_at: order.registered_at ?? '',
                })
                setError(null)
                setDialog('sign')
              }}
            >
              {t('orders.approval.sign')}
            </Button>
          ) : null}
          {order.can_reopen ? (
            <Button
              size="sm"
              variant="outline"
              disabled={pending !== null}
              onClick={() => {
                reopenForm.reset({ reason: '' })
                setError(null)
                setDialog('reopen')
              }}
            >
              {t('orders.approval.reopen')}
            </Button>
          ) : null}
          {order.can_revert_sign ? (
            <Button
              size="sm"
              variant="destructive"
              disabled={pending !== null}
              onClick={() => {
                setError(null)
                setConfirmRevert(true)
              }}
            >
              {t('orders.approval.revertSignTitle')}
            </Button>
          ) : null}
        </div>
      </div>

      {order.current_approver_role ? (
        <p className="text-sm text-muted-foreground">
          {roleLabel(order.current_approver_role)}
          {order.current_approver_name ? ` — ${order.current_approver_name}` : ''}
        </p>
      ) : null}
      {order.can_submit && routeDirty ? (
        <p
          id="approval-route-dirty-hint"
          className="text-xs text-amber-700 dark:text-amber-400"
          role="status"
        >
          {t('orders.approval.saveRouteBeforeSubmit')}
        </p>
      ) : null}
      {isFutureApprover ? (
        <p className="text-xs text-muted-foreground" role="status">
          {t('orders.approval.notYourTurn')}
        </p>
      ) : null}

      {approvals.length > 0 ? (
        <div className="space-y-2">
          <h3 className="text-sm font-medium">{t('orders.approval.timelineTitle')}</h3>
          <ul className="space-y-2 text-sm">
            {[...approvals]
              .sort((a, b) => a.round - b.round || a.step - b.step)
              .map((row) => (
                <li
                  key={`${row.round}-${row.step}`}
                  className="flex flex-wrap items-baseline gap-x-2 gap-y-1 rounded-md border px-3 py-2"
                >
                  <span className="text-xs text-muted-foreground">
                    {t('orders.approval.round', { round: row.round })} ·{' '}
                    {t('orders.approval.step', { step: row.step })}
                  </span>
                  <span className="font-medium">{roleLabel(row.role)}</span>
                  <span>{row.user_name ?? '—'}</span>
                  <span className="text-xs">{decisionLabel(row.decision)}</span>
                  {row.decided_at ? (
                    <span className="text-xs text-muted-foreground">
                      {row.decided_at.slice(0, 16).replace('T', ' ')}
                    </span>
                  ) : null}
                  {row.acted_by_name && row.acted_by_name !== row.user_name ? (
                    <span className="w-full text-xs text-muted-foreground">
                      {t('orders.approval.actedBy', { name: row.acted_by_name })}
                    </span>
                  ) : null}
                  {row.comment ? (
                    <p className="w-full text-muted-foreground">{row.comment}</p>
                  ) : null}
                </li>
              ))}
          </ul>
        </div>
      ) : (
        <p className="text-sm text-muted-foreground">{t('orders.approval.noApprovals')}</p>
      )}

      <Dialog
        open={commentDialogOpen}
        onOpenChange={(open) => {
          if (!open) {
            closeDialog()
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {dialog === 'approve'
                ? t('orders.approval.approveTitle')
                : dialog === 'return'
                  ? t('orders.approval.returnTitle')
                  : t('orders.approval.reopenTitle')}
            </DialogTitle>
            <DialogDescription>
              {dialog === 'approve'
                ? t('orders.approval.approveComment')
                : dialog === 'return'
                  ? t('orders.approval.returnComment')
                  : t('orders.approval.reopenReason')}
            </DialogDescription>
          </DialogHeader>
          {error ? <Alert variant="destructive">{error}</Alert> : null}
          {dialog === 'approve' ? (
            <form className="space-y-2" onSubmit={(event) => void submitApprove(event)} noValidate>
              <Label htmlFor="approval-dialog-comment">{t('orders.approval.approveComment')}</Label>
              <textarea
                id="approval-dialog-comment"
                className="min-h-20 w-full rounded-md border border-input bg-transparent p-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                {...approveForm.register('comment')}
              />
              {approveForm.formState.errors.comment?.message ? (
                <p className="text-xs text-destructive" role="alert">
                  {approveForm.formState.errors.comment.message}
                </p>
              ) : null}
              <DialogFooter>
                <Button variant="outline" onClick={closeDialog} disabled={pending !== null}>
                  {t('common.cancel')}
                </Button>
                <Button type="submit" disabled={pending !== null}>
                  {pending === 'approve' ? <Spinner /> : null}
                  {t('orders.approval.approve')}
                </Button>
              </DialogFooter>
            </form>
          ) : null}
          {dialog === 'return' ? (
            <form className="space-y-2" onSubmit={(event) => void submitReturn(event)} noValidate>
              <Label htmlFor="approval-dialog-comment">{t('orders.approval.returnComment')}</Label>
              <textarea
                id="approval-dialog-comment"
                className="min-h-20 w-full rounded-md border border-input bg-transparent p-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                {...returnForm.register('comment')}
              />
              {returnForm.formState.errors.comment?.message ? (
                <p className="text-xs text-destructive" role="alert">
                  {returnForm.formState.errors.comment.message}
                </p>
              ) : null}
              <DialogFooter>
                <Button variant="outline" onClick={closeDialog} disabled={pending !== null}>
                  {t('common.cancel')}
                </Button>
                <Button type="submit" disabled={returnDisabled}>
                  {pending === 'return' ? <Spinner /> : null}
                  {t('orders.approval.return')}
                </Button>
              </DialogFooter>
            </form>
          ) : null}
          {dialog === 'reopen' ? (
            <form className="space-y-2" onSubmit={(event) => void submitReopen(event)} noValidate>
              <Label htmlFor="approval-dialog-comment">{t('orders.approval.reopenReason')}</Label>
              <textarea
                id="approval-dialog-comment"
                className="min-h-20 w-full rounded-md border border-input bg-transparent p-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                {...reopenForm.register('reason')}
              />
              {reopenForm.formState.errors.reason?.message ? (
                <p className="text-xs text-destructive" role="alert">
                  {reopenForm.formState.errors.reason.message}
                </p>
              ) : null}
              <DialogFooter>
                <Button variant="outline" onClick={closeDialog} disabled={pending !== null}>
                  {t('common.cancel')}
                </Button>
                <Button type="submit" disabled={reopenDisabled}>
                  {pending === 'reopen' ? <Spinner /> : null}
                  {t('orders.approval.reopen')}
                </Button>
              </DialogFooter>
            </form>
          ) : null}
        </DialogContent>
      </Dialog>

      <Dialog
        open={dialog === 'sign'}
        onOpenChange={(open) => {
          if (!open) {
            closeDialog()
          }
        }}
      >
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('orders.approval.signTitle')}</DialogTitle>
          </DialogHeader>
          {error ? <Alert variant="destructive">{error}</Alert> : null}
          <form className="space-y-3" onSubmit={(event) => void submitSign(event)} noValidate>
            <div className="grid gap-3 sm:grid-cols-2">
              <div className="space-y-2">
                <Label htmlFor="approval-sign-number">{t('orders.approval.signNumber')}</Label>
                <Input id="approval-sign-number" {...signForm.register('number')} />
                {signForm.formState.errors.number?.message ? (
                  <p className="text-xs text-destructive" role="alert">
                    {signForm.formState.errors.number.message}
                  </p>
                ) : null}
              </div>
              <div className="space-y-2">
                <Label htmlFor="approval-sign-date">{t('orders.approval.signDate')}</Label>
                <DateField
                  id="approval-sign-date"
                  value={signDate}
                  onChange={(value) =>
                    signForm.setValue('registered_at', value, {
                      shouldValidate: true,
                      shouldDirty: true,
                    })
                  }
                />
                {signForm.formState.errors.registered_at?.message ? (
                  <p className="text-xs text-destructive" role="alert">
                    {signForm.formState.errors.registered_at.message}
                  </p>
                ) : null}
              </div>
            </div>
            <DialogFooter>
              <Button variant="outline" onClick={closeDialog} disabled={pending !== null}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={signDisabled}>
                {pending === 'sign' ? <Spinner /> : null}
                {t('orders.approval.sign')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={confirmSubmit}
        onOpenChange={(open) => {
          if (pending !== 'submit') {
            setConfirmSubmit(open)
          }
        }}
        title={t('orders.approval.submit')}
        description={t('orders.approval.routeHint')}
        confirmLabel={t('orders.approval.submit')}
        isPending={pending === 'submit'}
        errorMessage={error ?? undefined}
        onConfirm={() => {
          void runConfirm(
            'submit',
            () => submitOrder(order.id),
            'orders.approval.submittedToast',
            () => setConfirmSubmit(false),
          )
        }}
      />

      <ConfirmDialog
        open={confirmWithdraw}
        onOpenChange={(open) => {
          if (pending !== 'withdraw') {
            setConfirmWithdraw(open)
          }
        }}
        title={t('orders.approval.withdrawTitle')}
        description={t('orders.approval.withdrawDescription')}
        confirmLabel={t('orders.approval.withdraw')}
        isPending={pending === 'withdraw'}
        errorMessage={error ?? undefined}
        onConfirm={() => {
          void runConfirm(
            'withdraw',
            () => withdrawOrder(order.id),
            'orders.approval.withdrawnToast',
            () => setConfirmWithdraw(false),
          )
        }}
      />

      <ConfirmDialog
        open={confirmRevert}
        onOpenChange={(open) => {
          if (pending !== 'revert') {
            setConfirmRevert(open)
          }
        }}
        title={t('orders.approval.revertSignTitle')}
        description={t('orders.approval.revertSignDescription')}
        confirmLabel={t('orders.approval.revertSignTitle')}
        isPending={pending === 'revert'}
        errorMessage={error ?? undefined}
        onConfirm={() => {
          void runConfirm(
            'revert',
            () => revertSignOrder(order.id),
            'orders.approval.revertSignToast',
            () => setConfirmRevert(false),
          )
        }}
      />
    </section>
  )
}
