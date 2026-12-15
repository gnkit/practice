import { useTranslation } from 'react-i18next'
import { buttonVariants } from '@/components/ui/button'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { reportExportUrl, type FacultyProgressRow } from '../api/reportsApi'
import { numberOrDash } from '../model/labels'
import { useFacultyProgress, useReportFilterState, useReportFilters } from '../model/useReports'
import { ReportExportButton } from './ReportExportButton'
import { ReportFilterBar } from './ReportFilterBar'

export function FacultyProgressPage() {
  const { t } = useTranslation()
  const { user } = useUser()
  const canExport = can(user?.permissions ?? [], PERMISSIONS.reportsExport)
  const { options } = useReportFilters()
  const { filters, page, setPage, perPage, setPerPage, update, reset } = useReportFilterState({})
  const { rows, meta, isLoading, error, refetch } = useFacultyProgress(filters, page, perPage)

  const columns: DataColumn<FacultyProgressRow>[] = [
    {
      key: 'faculty',
      header: t('reference.field.faculty'),
      render: (row) => row.faculty?.name ?? t('reports.faculty.notSpecified'),
    },
    {
      key: 'students',
      header: t('reports.faculty.students'),
      render: (row) => row.students,
    },
    {
      key: 'diaries',
      header: t('reports.faculty.diaries'),
      render: (row) => row.diaries,
    },
    {
      key: 'weeks',
      header: t('reports.faculty.weeks'),
      render: (row) => `${row.past_weeks} / ${row.weeks}`,
    },
    {
      key: 'submitted',
      header: t('reports.faculty.submitted'),
      render: (row) => row.submitted,
    },
    {
      key: 'checked',
      header: t('reports.faculty.checked'),
      render: (row) => row.checked,
    },
    {
      key: 'overdue',
      header: t('reports.faculty.overdue'),
      render: (row) => (
        <span className={row.overdue > 0 ? 'font-medium text-destructive' : ''}>{row.overdue}</span>
      ),
    },
    {
      key: 'without_report',
      header: t('reports.faculty.withoutReport'),
      render: (row) => row.without_report,
    },
    {
      key: 'progress',
      header: t('reports.faculty.progress'),
      render: (row) => `${row.progress}%`,
    },
    {
      key: 'published',
      header: t('reports.faculty.published'),
      render: (row) => row.published,
    },
    {
      key: 'average',
      header: t('reports.faculty.average'),
      render: (row) => numberOrDash(row.average),
    },
    {
      key: 'success',
      header: t('reports.faculty.success'),
      render: (row) => row.success,
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('reports.faculty.title')}
        description={t('reports.faculty.description')}
        actions={
          canExport ? (
            <div className="flex items-start gap-2">
              <a
                className={buttonVariants({ variant: 'outline' })}
                href={reportExportUrl('faculty-progress', filters)}
              >
                {t('reports.export.excel')}
              </a>
              <ReportExportButton path="faculty-progress" filters={filters} />
            </div>
          ) : null
        }
      />

      <ReportFilterBar
        values={filters}
        options={options}
        keys={['order_id', 'faculty_id', 'department_id', 'program_id', 'institution_id']}
        onChange={update}
        onReset={reset}
      />

      <div className="overflow-x-auto" tabIndex={0}>
        <DataTable<FacultyProgressRow>
          columns={columns}
          rows={rows}
          rowKey={(row) => row.faculty?.id ?? 'none'}
          isLoading={isLoading}
          error={error?.message ?? null}
          meta={meta}
          onPageChange={setPage}
          perPage={perPage}
          onPerPageChange={setPerPage}
          onRetry={() => {
            void refetch()
          }}
          emptyTitle={t('reports.faculty.emptyTitle')}
          emptyDescription={t('reports.gradeSheet.emptyDescription')}
        />
      </div>
    </div>
  )
}
