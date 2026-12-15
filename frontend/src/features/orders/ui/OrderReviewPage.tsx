import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useUser } from '@/features/auth/model/useUser'
import { Link, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Alert } from '@/components/ui/alert'
import { buttonVariants } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { toApiError } from '@/lib/api-error'
import { formatIsoDate } from '@/lib/dates'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import { getOrderDetail, orderGeneratedDocumentUrl } from '../api/ordersApi'
import { OrderApprovalPanel } from './OrderApprovalPanel'

const STATUS_TONES: Record<string, 'neutral' | 'info' | 'success' | 'warning' | 'danger'> = {
  draft: 'neutral',
  on_approval: 'info',
  approved: 'warning',
  signed: 'success',
}

export function OrderReviewPage() {
  const { id } = useParams()
  const orderId = Number(id)
  const { t } = useTranslation()
  const { user } = useUser()

  const queryClient = useQueryClient()

  const result = useQuery({
    queryKey: ['order-editor', orderId],
    queryFn: () => getOrderDetail(orderId),
    enabled: orderId > 0,
    retry: false,
  })

  if (result.isPending) {
    return (
      <p className="flex items-center gap-2 text-sm text-muted-foreground">
        <Spinner />
        {t('common.loadingEllipsis')}
      </p>
    )
  }

  if (result.isError || result.data === undefined) {
    return <Alert variant="destructive">{toApiError(result.error).message}</Alert>
  }

  const order = result.data
  const statusLabel = t(`orders.orderStatus.${order.status}`, { defaultValue: order.status })
  const invalidate = async () => {
    await result.refetch()
    await queryClient.invalidateQueries({ queryKey: ['orders-data'] })
  }

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('orders.editor.title', { number: order.number ?? '' })}
        description={order.title ?? undefined}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {order.can_edit ? (
              <Link
                className={buttonVariants({ variant: 'outline' })}
                to={`/orders/${order.id}/edit`}
              >
                {t('orders.order.openConstructor')}
              </Link>
            ) : null}
            <Link className={buttonVariants({ variant: 'outline' })} to="/orders">
              {t('orders.editor.toList')}
            </Link>
          </div>
        }
      />

      <div className="flex flex-wrap items-center gap-3">
        <StatusBadge label={statusLabel} tone={STATUS_TONES[order.status] ?? 'neutral'} />
        {order.registered_at ? (
          <span className="text-sm text-muted-foreground">
            {formatIsoDate(order.registered_at)}
          </span>
        ) : null}
        {order.faculty ? <span className="text-sm">{order.faculty.name}</span> : null}
      </div>

      <div className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.editor.type')}
          </p>
          <p className="font-medium">{t(`orders.editor.types.${order.type}`)}</p>
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.editor.academicYear')}
          </p>
          <p className="font-medium">{order.academic_year ?? '—'}</p>
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.editor.signatory')}
          </p>
          <p className="font-medium">{order.signatory_label ?? '—'}</p>
        </div>
      </div>

      {order.has_docx || order.has_pdf || order.has_document ? (
        <div className="flex flex-wrap gap-3 text-sm">
          {order.has_docx ? (
            <a className="underline" href={orderGeneratedDocumentUrl(order.id, 'docx')}>
              DOCX
            </a>
          ) : null}
          {order.has_pdf ? (
            <a className="underline" href={orderGeneratedDocumentUrl(order.id, 'pdf')}>
              PDF
            </a>
          ) : null}
          {order.has_document ? (
            <a className="underline" href={orderGeneratedDocumentUrl(order.id, 'scan')}>
              {t('orders.label.scan')}
            </a>
          ) : null}
        </div>
      ) : null}

      <section className="space-y-3">
        <h2 className="text-lg font-semibold">{t('orders.editor.navSections')}</h2>
        {order.sections.length === 0 ? (
          <p className="text-sm text-muted-foreground">{t('common.emptyTitle')}</p>
        ) : (
          <div className="space-y-3">
            {order.sections.map((section) => (
              <div key={section.id} className="rounded-lg border p-3 text-sm">
                <p className="font-medium">
                  {section.number_label ? `${section.number_label}. ` : ''}
                  {section.starts_on && section.ends_on
                    ? `${formatIsoDate(section.starts_on)} — ${formatIsoDate(section.ends_on)}`
                    : ''}
                </p>
                {section.body ? <p className="mt-1 whitespace-pre-line">{section.body}</p> : null}
                <ul className="mt-1 list-disc pl-5">
                  {section.groups.map((group) => (
                    <li key={group.id}>
                      {group.group_label} — {group.students.length}
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </div>
        )}
      </section>

      <OrderApprovalPanel order={order} viewerId={user?.id} onChanged={invalidate} />
    </div>
  )
}
