import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'

export interface ConfirmDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description: string
  confirmLabel?: string | undefined
  isPending?: boolean | undefined
  errorMessage?: string | undefined
  onConfirm: () => void
  children?: ReactNode | undefined
}

export function ConfirmDialog({
  open,
  onOpenChange,
  title,
  description,
  confirmLabel,
  isPending = false,
  errorMessage,
  onConfirm,
  children,
}: ConfirmDialogProps) {
  const { t } = useTranslation()

  // While the mutation runs the dialog is the only place showing its outcome
  // (progress and error), so Escape, an outside click and the X are ignored.
  const handleOpenChange = (next: boolean): void => {
    if (isPending && !next) {
      return
    }

    onOpenChange(next)
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent
        closeDisabled={isPending}
        aria-busy={isPending}
        onEscapeKeyDown={(event) => {
          if (isPending) {
            event.preventDefault()
          }
        }}
        onPointerDownOutside={(event) => {
          if (isPending) {
            event.preventDefault()
          }
        }}
        onInteractOutside={(event) => {
          if (isPending) {
            event.preventDefault()
          }
        }}
      >
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>

        {children}

        {errorMessage ? (
          <p className="text-sm text-destructive" role="alert">
            {errorMessage}
          </p>
        ) : null}

        <DialogFooter>
          <Button variant="outline" disabled={isPending} onClick={() => handleOpenChange(false)}>
            {t('common.cancel')}
          </Button>
          <Button variant="destructive" disabled={isPending} onClick={onConfirm}>
            {isPending ? t('common.deleting') : (confirmLabel ?? t('common.delete'))}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
