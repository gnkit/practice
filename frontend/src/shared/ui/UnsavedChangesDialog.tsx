import { useTranslation } from 'react-i18next'
import type { Blocker } from 'react-router-dom'
import { ConfirmDialog } from './ConfirmDialog'

export function UnsavedChangesDialog({
  blocker,
  message,
}: {
  blocker: Blocker | null
  message: string
}) {
  const { t } = useTranslation()

  if (blocker === null || blocker.state !== 'blocked') {
    return null
  }

  return (
    <ConfirmDialog
      open
      title={t('common.leavePageTitle')}
      description={message}
      confirmLabel={t('common.leavePageConfirm')}
      onConfirm={() => blocker.proceed()}
      onOpenChange={(open) => {
        if (!open) {
          blocker.reset()
        }
      }}
    />
  )
}
