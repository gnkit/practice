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
  const canSendEmail = user?.status === 'pending' && Boolean(user.email)

  const issue = async (delivery: 'email' | 'code' = 'email') => {
    if (!user) {
      return
    }

    setError(null)

    try {
      const issued = await mutation.mutateAsync({ id: user.id, delivery })
      setInvitation(issued)
      toast.success(
        issued.delivery === 'email'
          ? t('users.invitation.emailSent')
          : t('users.invitation.codeCreated'),
      )
    } catch (issueError) {
      setError(toApiError(issueError).message)
    }
  }

  const close = () => {
    setInvitation(null)
    setError(null)
    onClose()
  }

  const copy = async () => {
    if (!invitation) {
      return
    }

    if (invitation.code === null) {
      return
    }

    try {
      await navigator.clipboard.writeText(invitation.code)
      toast.success(t('users.invitation.copied'))
    } catch {
      toast.error(t('users.invitation.copyFailed'))
    }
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

        {invitation ? (
          <div className="space-y-3">
            {invitation.delivery === 'email' ? (
              <Alert>
                {t('users.invitation.linkSent', {
                  email: user?.email ?? t('users.invitation.userEmail'),
                })}
              </Alert>
            ) : (
              <>
                <Alert variant="warning">
                  {t('users.invitation.codeWarning')}
                </Alert>
                <div className="rounded-lg border bg-muted px-4 py-4 text-center">
                  <p className="text-xs uppercase tracking-wide text-muted-foreground">{t('users.invitation.codeLabel')}</p>
                  <p className="font-mono text-2xl tracking-[0.3em]">{invitation.code}</p>
                </div>
              </>
            )}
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
            {t('users.invitation.replaced')}
          </p>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={close}>
            {t('common.close')}
          </Button>
          {invitation && invitation.code !== null ? (
            <Button onClick={() => void copy()}>{t('users.invitation.copyCode')}</Button>
          ) : invitation === null ? (
            <>
              {canSendEmail ? (
                <Button disabled={mutation.isPending} onClick={() => void issue('email')}>
                  {mutation.isPending ? <Spinner /> : null}
                  {t('users.invitation.sendLink')}
                </Button>
              ) : null}
              <Button
                variant={canSendEmail ? 'outline' : 'default'}
                disabled={mutation.isPending}
                onClick={() => void issue('code')}
              >
                {mutation.isPending ? <Spinner /> : null}
                {t('users.invitation.issueCode')}
              </Button>
            </>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
