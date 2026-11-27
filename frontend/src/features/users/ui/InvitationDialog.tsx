import { useState } from 'react'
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
import { toApiError } from '@/lib/api-error'
import type { AdminUser, IssuedInvitation } from '../api/usersApi'
import { useIssueInvitation } from '../model/useUsers'

export interface InvitationDialogProps {
  user: AdminUser | null
  onClose: () => void
}

export function InvitationDialog({ user, onClose }: InvitationDialogProps) {
  const mutation = useIssueInvitation()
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
          ? 'Ссылка отправлена на email.'
          : 'Код создан. Передайте его пользователю лично.',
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
      toast.success('Код скопирован.')
    } catch {
      toast.error('Браузер не разрешил копирование.')
    }
  }

  return (
    <Dialog open={user !== null} onOpenChange={(open) => (open ? undefined : close())}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Код активации</DialogTitle>
          <DialogDescription>
            {user
              ? `Для ${user.full_name}. Код показывается один раз.`
              : ''}
          </DialogDescription>
        </DialogHeader>

        {error ? <Alert variant="destructive">{error}</Alert> : null}

        {invitation ? (
          <div className="space-y-3">
            {invitation.delivery === 'email' ? (
              <Alert>
                Ссылка для установки пароля отправлена на {user?.email ?? 'email пользователя'}.
              </Alert>
            ) : (
              <>
                <Alert variant="warning">
                  Передайте код лично или через WhatsApp/Telegram. Студент не должен видеть код
                  другого пользователя.
                </Alert>
                <div className="rounded-lg border bg-muted px-4 py-4 text-center">
                  <p className="text-xs uppercase tracking-wide text-muted-foreground">Код</p>
                  <p className="font-mono text-2xl tracking-[0.3em]">{invitation.code}</p>
                </div>
              </>
            )}
            <p className="text-sm text-muted-foreground">
              Действует до{' '}
              {invitation.expires_at
                ? new Date(invitation.expires_at).toLocaleString('ru-RU')
                : '—'}
            </p>
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">
            Новое приглашение отменит предыдущее неактивированное.
          </p>
        )}

        <DialogFooter>
          <Button variant="outline" onClick={close}>
            Закрыть
          </Button>
          {invitation && invitation.code !== null ? (
            <Button onClick={() => void copy()}>Скопировать код</Button>
          ) : invitation === null ? (
            <>
              {canSendEmail ? (
                <Button disabled={mutation.isPending} onClick={() => void issue('email')}>
                  {mutation.isPending ? <Spinner /> : null}
                  Отправить ссылку
                </Button>
              ) : null}
              <Button
                variant={canSendEmail ? 'outline' : 'default'}
                disabled={mutation.isPending}
                onClick={() => void issue('code')}
              >
                {mutation.isPending ? <Spinner /> : null}
                Выдать код
              </Button>
            </>
          ) : null}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
