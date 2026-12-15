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
import { reportExportUrl, type GradeSheetRow } from '../api/reportsApi'
import { numberOrDash, reviewersText } from '../model/labels'
import { useGradeSheet, useReportFilterState, useReportFilters } from '../model/useReports'
import { ReportExportButton } from './ReportExportButton'
import { ReportFilterBar } from './ReportFilterBar'

export function GradeSheetPage() {
  const { t } = useTranslation()
  const { user } = useUser()
  const canExport = can(user?.permissions ?? [], PERMISSIONS.reportsExport)
  const { options } = useReportFilters()
  const { filters, page, setPage, perPage, setPerPage, update, reset } = useReportFilterState({})
  const { rows, meta, isLoading, error, refetch } = useGradeSheet(filters, page, perPage)

  const columns: DataColumn<GradeSheetRow>[] = [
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
      render: (row) => row.group?.name ?? '—',
    },
    {
      key: 'faculty',
      header: t('reference.field.faculty'),
      render: (row) => row.faculty?.name ?? '—',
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
      key: 'reviewers',
      header: t('orders.diary.reviewers'),
      className: 'min-w-[300px]',
      render: (row) => (
        <span className="text-xs text-muted-foreground">{reviewersText(row.reviewers)}</span>
      ),
    },
    {
      key: 'average',
      header: t('reports.gradeSheet.average'),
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
    {
      key: 'published',
      header: t('reports.gradeSheet.published'),
      render: (row) => (row.published ? t('common.yes') : t('common.no')),
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('reports.gradeSheet.title')}
        description={t('reports.gradeSheet.description')}
        actions={
          canExport ? (
            <div className="flex items-start gap-2">
              <a
                className={buttonVariants({ variant: 'outline' })}
                href={reportExportUrl('grade-sheet', filters)}
              >
                {t('reports.export.excel')}
              </a>
              <ReportExportButton path="grade-sheet" filters={filters} />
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
        ]}
        onChange={update}
        onReset={reset}
      />

      <div className="overflow-x-auto" tabIndex={0}>
        <DataTable<GradeSheetRow>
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
          emptyDescription={t('reports.gradeSheet.emptyDescription')}
        />
      </div>
    </div>
  )
}
