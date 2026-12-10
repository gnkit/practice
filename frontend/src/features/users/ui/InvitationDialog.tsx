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
import { Spinner } from '@/components/ui/spinner'
import { currentLocale, type Locale } from '@/i18n'
import { toApiError } from '@/lib/api-error'
import type { AdminUser, IssuedInvitation } from '../api/usersApi'
import { useIssueInvitation } from '../model/useUsers'

const DATE_LOCALES: Record<Locale, string> = {
  ru: 'ru-RU',
  kk: 'kk-KZ',
  en: 'en-US',
}

export interface InvitationDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function InvitationDialog({ user, onClose }: InvitationDialogProps) {
  const mutation = useIssueInvitation()
  const { t } = useTranslation()
  const [invitation, setInvitation] = useState<IssuedInvitation | null>(null)
  const [error, setError] = useState<string | null>(null)
  const canSendEmail = Boolean(user?.email)

  const issue = async () => {
    if (!user) {
      return
    }

    setError(null)

    try {
      const issued = await mutation.mutateAsync({ id: user.id })
      setInvitation(issued)
      toast.success(t('users.invitation.emailSent'))
    } catch (issueError) {
      setError(toApiError(issueError).message)
    }
  }

  const close = () => {
    setInvitation(null)
    setError(null)
    onClose()
  }

  return (
    <Dialog open={user !== null} onOpenChange={(open) => (open ? undefined : close())}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{t('users.invitation.title')}</DialogTitle>
          <DialogDescription>
            {user ? t('users.invitation.description', { name: user.full_name }) : ''}
          </DialogDescription>
        </DialogHeader>

        {error ? <Alert variant="destructive">{error}</Alert> : null}

        <Alert>{t('users.invitation.initialPasswordNote')}</Alert>

        {invitation ? (
          <div className="space-y-3">
            <Alert>
              {t('users.invitation.linkSent', {
                email: user?.email ?? t('users.invitation.userEmail'),
              })}
            </Alert>
            <p className="text-sm text-muted-foreground">
              {t('users.invitation.validUntil', {
                date: invitation.expires_at
                  ? new Date(invitation.expires_at).toLocaleString(DATE_LOCALES[currentLocale()])
                  : '—',
              })}
            </p>
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">
            {canSendEmail ? t('users.invitation.replaced') : t('users.invitation.noEmail')}
          </p>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={close}>
            {t('common.close')}
          </Button>
          {invitation === null && canSendEmail ? (
            <Button disabled={mutation.isPending} onClick={() => void issue()}>
              {mutation.isPending ? <Spinner /> : null}
              {t('users.invitation.sendLink')}
            </Button>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
