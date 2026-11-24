import { Link } from 'react-router-dom'
import { useState } from 'react'
import { Label } from '@/components/ui/label'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import { Select } from '@/components/ui/select'
import { formatIsoDate } from '@/lib/dates'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import type { DiaryItem, OrderItem } from '../api/ordersApi'
import {
  DIARY_STATUS_LABELS,
  DIARY_STATUS_TONES,
} from '../model/labels'
import { useResourceList } from '../model/useOrders'

export function DiariesPage() {
  const { user } = useUser()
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
      header: 'Студент',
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
      header: 'Приказ',
      render: (row) => row.assignment?.order.number ?? '—',
    },
    {
      key: 'period',
      header: 'Период',
      render: (row) => `${formatIsoDate(row.starts_on)} — ${formatIsoDate(row.ends_on)}`,
    },
    {
      key: 'weeks',
      header: 'Недель',
      render: (row) => row.weeks.length,
    },
    {
      key: 'status',
      header: 'Статус',
      render: (row) => (
        <StatusBadge
          label={DIARY_STATUS_LABELS[row.status] ?? row.status}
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
          Открыть
        </Link>
      ),
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title="Дневники"
        description="Практика студентов: период, недели и оценивающие."
      />

      {canSeeOrders ? (
        <div className="w-full max-w-xs space-y-2">
          <Label htmlFor="diaries-order">Приказ</Label>
          <Select
            id="diaries-order"
            value={orderFilter}
            onChange={(event) => {
              setOrderFilter(event.target.value)
              setPage(1)
            }}
          >
            <option value="">Все</option>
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
        emptyTitle="Дневников нет"
        emptyDescription="Дневники создаются вместе с назначением."
      />
    </div>
  )
}
