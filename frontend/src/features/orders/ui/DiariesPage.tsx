import { Link } from 'react-router-dom'
import { useState } from 'react'
import { formatIsoDate } from '@/lib/dates'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import type { DiaryItem } from '../api/ordersApi'
import { useResourceList } from '../model/useOrders'
import { DIARY_STATUS_LABELS } from '../model/labels'

export function DiariesPage() {
  const [page, setPage] = useState(1)

  const { rows, meta, isLoading, error, refetch } = useResourceList<DiaryItem>('diaries', {
    page,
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
      render: (row) => DIARY_STATUS_LABELS[row.status] ?? row.status,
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
