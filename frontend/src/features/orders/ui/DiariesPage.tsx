import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { Label } from '@/components/ui/label'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import { Select } from '@/components/ui/select'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import type { DiaryItem, OrderItem } from '../api/ordersApi'
import { DIARY_STATUS_TONES, diaryStatusLabels } from '../model/labels'
import { useResourceList } from '../model/useOrders'

export function DiariesPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const canSeeOrders = can(user?.permissions ?? [], PERMISSIONS.ordersView)
  const [page, setPage] = useState(1)
  const [orderFilter, setOrderFilter] = useState('')

  const { rows: orders } = useResourceList<OrderItem>(
    'orders',
    { perPage: 100 },
    { enabled: canSeeOrders },
  )

  const { rows, meta, isLoading, error, refetch } = useResourceList<DiaryItem>('diaries', {
    page,
    filter: { order_id: orderFilter || undefined },
  })

  const columns: DataColumn<DiaryItem>[] = [
    {
      key: 'student',
      header: t('orders.label.student'),
      render: (row) => (
        <div>
          <p className="font-medium">{row.assignment?.student.full_name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">
            {row.assignment?.student.iin ?? ''}
          </p>
        </div>
      ),
    },
    {
      key: 'order',
      header: t('orders.label.order'),
      render: (row) => row.assignment?.order.number ?? '—',
    },
    {
      key: 'period',
      header: t('orders.label.period'),
      render: (row) => `${formatIsoDate(row.starts_on)} — ${formatIsoDate(row.ends_on)}`,
    },
    {
      key: 'weeks',
      header: t('orders.label.weeks'),
      render: (row) => row.weeks.length,
    },
    {
      key: 'status',
      header: t('orders.label.status'),
      render: (row) => (
        <StatusBadge
          label={diaryStatusLabels()[row.status] ?? row.status}
          tone={DIARY_STATUS_TONES[row.status] ?? 'neutral'}
        />
      ),
    },
    {
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) => (
        <Link className="text-sm underline" to={`/diaries/${row.id}`}>
          {t('orders.diaryList.open')}
        </Link>
      ),
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader title={t('nav.diaries')} description={t('orders.diaryList.description')} />

      {canSeeOrders ? (
        <div className="w-full max-w-xs space-y-2">
          <Label htmlFor="diaries-order">{t('orders.label.order')}</Label>
          <Select
            id="diaries-order"
            value={orderFilter}
            onChange={(event) => {
              setOrderFilter(event.target.value)
              setPage(1)
            }}
          >
            <option value="">{t('common.all')}</option>
            {orders.map((order) => (
              <option key={order.id} value={order.id}>
                {order.number}
              </option>
            ))}
          </Select>
        </div>
      ) : null}

      <DataTable<DiaryItem>
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        error={error?.message ?? null}
        meta={meta}
        onPageChange={setPage}
        onRetry={() => {
          void refetch()
        }}
        emptyTitle={t('orders.diaryList.emptyTitle')}
        emptyDescription={t('orders.diaryList.emptyDescription')}
      />
    </div>
  )
}
