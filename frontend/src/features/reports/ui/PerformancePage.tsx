import { useTranslation } from 'react-i18next'
import { buttonVariants } from '@/components/ui/button'
import { useUser } from '@/features/auth/model/useUser'
import { DIARY_STATUS_TONES, diaryStatusLabels } from '@/features/orders/model/labels'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import { reportExportUrl, type PerformanceRow } from '../api/reportsApi'
import { numberOrDash, reviewersText } from '../model/labels'
import { usePerformanceReport, useReportFilterState, useReportFilters } from '../model/useReports'
import { ReportExportButton } from './ReportExportButton'
import { ReportFilterBar } from './ReportFilterBar'

export function PerformancePage() {
  const { t } = useTranslation()
  const { user } = useUser()
  const canExport = can(user?.permissions ?? [], PERMISSIONS.reportsExport)
  const { options } = useReportFilters()
  const { filters, page, setPage, perPage, setPerPage, update, reset } = useReportFilterState(
    { min_overdue: '1' },
    { resetMinOverdueOnStatus: true },
  )
  const { rows, meta, isLoading, error, refetch } = usePerformanceReport(filters, page, perPage)

  const columns: DataColumn<PerformanceRow>[] = [
    {
      key: 'student',
      header: t('orders.label.student'),
      render: (row) => (
        <div>
          <p className="font-medium">{row.student.full_name}</p>
          <p className="text-xs text-muted-foreground">{row.student.iin ?? ''}</p>
        </div>
      ),
    },
    {
      key: 'group',
      header: t('reference.field.group'),
      render: (row) =>
        row.group === null ? (
          '—'
        ) : (
          <div>
            <p>{row.group.name}</p>
            <p className="text-xs text-muted-foreground">
              {t('reports.performance.groupCourse', { course: row.group.course })}
            </p>
          </div>
        ),
    },
    {
      key: 'faculty',
      header: t('reports.performance.facultyDepartment'),
      render: (row) => (
        <div>
          <p>{row.faculty?.name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.department?.name ?? ''}</p>
        </div>
      ),
    },
    {
      key: 'order',
      header: t('orders.label.order'),
      render: (row) => row.order.number,
    },
    {
      key: 'institution',
      header: t('orders.label.institution'),
      render: (row) => row.institution.name,
    },
    {
      key: 'period',
      header: t('orders.label.period'),
      render: (row) =>
        `${formatIsoDate(row.period.starts_on)} — ${formatIsoDate(row.period.ends_on)}`,
    },
    {
      key: 'weeks',
      header: t('reports.performance.pastWeeks'),
      render: (row) => `${row.past_weeks} / ${row.total_weeks}`,
    },
    {
      key: 'overdue',
      header: t('reports.performance.overdue'),
      render: (row) => (
        <span className={row.overdue_weeks > 0 ? 'font-medium text-destructive' : ''}>
          {row.overdue_weeks}
        </span>
      ),
    },
    {
      key: 'without_report',
      header: t('reports.performance.withoutReport'),
      render: (row) => row.without_report,
    },
    {
      key: 'reviewers',
      header: t('orders.diary.reviewers'),
      className: 'min-w-[260px]',
      render: (row) => (
        <span className="text-xs text-muted-foreground">{reviewersText(row.reviewers)}</span>
      ),
    },
    {
      key: 'average',
      header: t('reports.performance.average'),
      render: (row) => numberOrDash(row.average),
    },
    {
      key: 'final_grade',
      header: t('orders.diary.result'),
      render: (row) => numberOrDash(row.final_grade),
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
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('reports.performance.title')}
        description={t('reports.performance.description')}
        actions={
          canExport ? (
            <div className="flex items-start gap-2">
              <a
                className={buttonVariants({ variant: 'outline' })}
                href={reportExportUrl('performance', filters)}
              >
                {t('reports.export.excel')}
              </a>
              <ReportExportButton path="performance" filters={filters} />
            </div>
          ) : null
        }
      />

      <ReportFilterBar
        values={filters}
        options={options}
        keys={[
          'order_id',
          'faculty_id',
          'department_id',
          'group_id',
          'institution_id',
          'tutor_id',
          'status',
          'min_overdue',
        ]}
        onChange={update}
        onReset={reset}
      />
      <p className="text-xs text-muted-foreground">{t('reports.performance.hint')}</p>

      <div className="overflow-x-auto" tabIndex={0}>
        <DataTable<PerformanceRow>
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          isLoading={isLoading}
          error={error?.message ?? null}
          meta={meta}
          onPageChange={setPage}
          perPage={perPage}
          onPerPageChange={setPerPage}
          onRetry={() => {
            void refetch()
          }}
          emptyTitle={t('reports.performance.emptyTitle')}
          emptyDescription={t('reports.performance.emptyDescription')}
        />
      </div>
    </div>
  )
}
