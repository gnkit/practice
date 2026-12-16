import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { addDaysIso, isoDateInTimeZone } from '@/lib/dates'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { useListUrlState } from '@/shared/hooks/useListUrlState'
import type { AuditLogEntry } from '../api/auditApi'
import { AUDIT_TIMEZONE, formatAuditDateTime, formatAuditEntity } from '../model/auditFormat'
import { useAuditLogs } from '../model/useAuditLogs'
import { AuditDetailDialog } from './AuditDetailDialog'
import { AuditFilters } from './AuditFilters'

function defaultDateRange(): { from: string; to: string } {
  const to = isoDateInTimeZone(AUDIT_TIMEZONE)

  return { from: addDaysIso(to, -6), to }
}

export function AuditLogPage() {
  const { t, i18n } = useTranslation()
  const defaults = useMemo(() => defaultDateRange(), [])
  const [selected, setSelected] = useState<AuditLogEntry | null>(null)

  const {
    page,
    setPage,
    perPage,
    setPerPage,
    search,
    setSearch,
    query,
    filters,
    setFilter,
    reset,
  } = useListUrlState({
    filterKeys: ['entity_type', 'entity_id', 'user_id', 'request_id', 'date_from', 'date_to'],
    searchKey: 'action',
    minSearchLength: 2,
    initialFilters: {
      date_from: defaults.from,
      date_to: defaults.to,
    },
  })

  const entityType = filters.entity_type ?? ''
  const entityId = filters.entity_id ?? ''
  const userId = filters.user_id ?? ''
  const requestId = filters.request_id ?? ''
  const dateFrom = filters.date_from || defaults.from
  const dateTo = filters.date_to || defaults.to

  const { rows, meta, isLoading, error, refetch } = useAuditLogs({
    page,
    perPage,
    filter: {
      action: query || undefined,
      entity_type: entityType || undefined,
      entity_id: entityId || undefined,
      user_id: userId || undefined,
      request_id: requestId || undefined,
      date_from: dateFrom || undefined,
      date_to: dateTo || undefined,
    },
  })

  const resetActive =
    search !== '' ||
    entityType !== '' ||
    entityId !== '' ||
    userId !== '' ||
    requestId !== '' ||
    dateFrom !== defaults.from ||
    dateTo !== defaults.to

  const columns: DataColumn<AuditLogEntry>[] = [
    {
      key: 'createdAt',
      header: t('audit.list.createdAt'),
      render: (row) => formatAuditDateTime(row.created_at, i18n.language),
    },
    {
      key: 'user',
      header: t('audit.list.user'),
      render: (row) => row.user?.full_name ?? t('audit.list.systemActor'),
    },
    {
      key: 'action',
      header: t('audit.list.action'),
      render: (row) => <span className="font-mono text-xs">{row.action}</span>,
    },
    {
      key: 'entity',
      header: t('audit.list.entity'),
      className: 'hidden md:table-cell',
      render: (row) => (
        <span className="font-mono text-xs">
          {formatAuditEntity(row.entity_type, row.entity_id)}
        </span>
      ),
    },
    {
      key: 'ip',
      header: t('audit.list.ip'),
      className: 'hidden lg:table-cell',
      render: (row) => row.ip ?? '—',
    },
    {
      key: 'details',
      header: '',
      className: 'text-right',
      render: (row) => (
        <Button variant="outline" size="sm" onClick={() => setSelected(row)}>
          {t('audit.list.details')}
        </Button>
      ),
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader title={t('audit.title')} description={t('audit.description')} />

      <AuditFilters
        values={{ action: search, entityType, entityId, userId, requestId, dateFrom, dateTo }}
        resetActive={resetActive}
        onActionChange={setSearch}
        onFilterChange={setFilter}
        onReset={reset}
      />

      <DataTable<AuditLogEntry>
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
        emptyTitle={t('audit.list.emptyTitle')}
        emptyDescription={t('audit.list.emptyDescription')}
        perPage={perPage}
        onPerPageChange={setPerPage}
        emptyAction={
          <Button variant="outline" size="sm" onClick={reset}>
            {t('common.resetFilters')}
          </Button>
        }
      />

      <AuditDetailDialog entry={selected} onClose={() => setSelected(null)} />
    </div>
  )
}
