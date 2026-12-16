import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import type { AuditLogEntry } from '../api/auditApi'
import { formatAuditDateTime, prettyJson } from '../model/auditFormat'

export interface AuditDetailDialogProps {
  entry: AuditLogEntry | null
  onClose: () => void
}

function DetailRow({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="space-y-1">
      <dt className="text-xs uppercase tracking-wide text-muted-foreground">{label}</dt>
      <dd className="break-words text-sm">{children}</dd>
    </div>
  )
}

function JsonPayload({ label, value }: { label: string; value: Record<string, unknown> | null }) {
  const { t } = useTranslation()
  const json = prettyJson(value)

  return (
    <div className="space-y-2">
      <h3 className="text-sm font-medium">{label}</h3>
      {json === null ? (
        <p className="text-sm text-muted-foreground">{t('audit.detail.empty')}</p>
      ) : (
        <pre className="max-h-80 overflow-auto whitespace-pre-wrap break-words rounded-md bg-muted p-3 text-xs">
          {json}
        </pre>
      )}
    </div>
  )
}

export function AuditDetailDialog({ entry, onClose }: AuditDetailDialogProps) {
  const { t, i18n } = useTranslation()

  return (
    <Dialog
      open={entry !== null}
      onOpenChange={(open) => {
        if (!open) {
          onClose()
        }
      }}
    >
      {entry !== null ? (
        <DialogContent className="max-h-[85vh] max-w-3xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{t('audit.detail.title')}</DialogTitle>
            <DialogDescription>{entry.action}</DialogDescription>
          </DialogHeader>

          <dl className="grid gap-3 sm:grid-cols-2">
            <DetailRow label={t('audit.detail.createdAt')}>
              {formatAuditDateTime(entry.created_at, i18n.language)}
            </DetailRow>
            <DetailRow label={t('audit.detail.user')}>
              {entry.user === null ? (
                t('audit.detail.systemActor')
              ) : (
                <span>
                  {entry.user.full_name}
                  {entry.user.email ? (
                    <span className="block text-xs text-muted-foreground">{entry.user.email}</span>
                  ) : null}
                </span>
              )}
            </DetailRow>
            <DetailRow label={t('audit.detail.action')}>
              <span className="font-mono">{entry.action}</span>
            </DetailRow>
            <DetailRow label={t('audit.detail.entity')}>
              <span className="break-all font-mono">{entry.entity_type}</span>
            </DetailRow>
            <DetailRow label={t('audit.detail.entityId')}>{entry.entity_id ?? '—'}</DetailRow>
            <DetailRow label={t('audit.detail.ip')}>{entry.ip ?? '—'}</DetailRow>
            <DetailRow label={t('audit.detail.requestId')}>
              <span className="break-all font-mono">{entry.request_id ?? '—'}</span>
            </DetailRow>
            <DetailRow label={t('audit.detail.userAgent')}>{entry.user_agent ?? '—'}</DetailRow>
          </dl>

          <div className="grid gap-4 md:grid-cols-2">
            <JsonPayload label={t('audit.detail.before')} value={entry.before} />
            <JsonPayload label={t('audit.detail.after')} value={entry.after} />
          </div>
        </DialogContent>
      ) : null}
    </Dialog>
  )
}
