import { buttonVariants } from '@/components/ui/button'
import { useUser } from '@/features/auth/model/useUser'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { reportExportUrl, type FacultyProgressRow } from '../api/reportsApi'
import { numberOrDash } from '../model/labels'
import {
  useFacultyProgress,
  useReportFilterState,
  useReportFilters,
} from '../model/useReports'
import { ReportFilterBar } from './ReportFilterBar'

export function FacultyProgressPage() {
  const { user } = useUser()
  const canExport = can(user?.permissions ?? [], PERMISSIONS.reportsExport)
  const { options } = useReportFilters()
  const { filters, page, setPage, update } = useReportFilterState({})
  const { rows, meta, isLoading, error, refetch } = useFacultyProgress(filters, page)

  const columns: DataColumn<FacultyProgressRow>[] = [
    {
      key: 'faculty',
      header: 'Факультет',
      render: (row) => row.faculty?.name ?? 'Не указан',
    },
    {
      key: 'students',
      header: 'Студентов',
      render: (row) => row.students,
    },
    {
      key: 'diaries',
      header: 'Дневников',
      render: (row) => row.diaries,
    },
    {
      key: 'weeks',
      header: 'Недель (прошло / всего)',
      render: (row) => `${row.past_weeks} / ${row.weeks}`,
    },
    {
      key: 'submitted',
      header: 'Сдано',
      render: (row) => row.submitted,
    },
    {
      key: 'checked',
      header: 'Проверено',
      render: (row) => row.checked,
    },
    {
      key: 'overdue',
      header: 'Просрочено',
      render: (row) => (
        <span className={row.overdue > 0 ? 'font-medium text-destructive' : ''}>
          {row.overdue}
        </span>
      ),
    },
    {
      key: 'without_report',
      header: 'Без отчёта',
      render: (row) => row.without_report,
    },
    {
      key: 'progress',
      header: 'Прогресс',
      render: (row) => `${row.progress}%`,
    },
    {
      key: 'published',
      header: 'Опубликовано',
      render: (row) => row.published,
    },
    {
      key: 'average',
      header: 'Средний итог',
      render: (row) => numberOrDash(row.average),
    },
    {
      key: 'success',
      header: 'Успешно опубликованных (> 70)',
      render: (row) => row.success,
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title="Прогресс по факультетам"
        description="Недели, сдачи, проверки и итоговые баллы в разрезе факультетов."
        actions={
          canExport ? (
            <a
              className={buttonVariants({ variant: 'outline' })}
              href={reportExportUrl('faculty-progress', filters)}
            >
              Экспорт в Excel
            </a>
          ) : null
        }
      />

      <ReportFilterBar
        values={filters}
        options={options}
        keys={['order_id', 'faculty_id', 'department_id', 'program_id', 'institution_id']}
        onChange={update}
      />

      <div className="overflow-x-auto">
        <DataTable<FacultyProgressRow>
          columns={columns}
          rows={rows}
          rowKey={(row) => row.faculty?.id ?? 'none'}
          isLoading={isLoading}
          error={error?.message ?? null}
          meta={meta}
          onPageChange={setPage}
          onRetry={() => {
            void refetch()
          }}
          emptyTitle="Данных нет"
          emptyDescription="По выбранным фильтрам дневников не найдено."
        />
      </div>
    </div>
  )
}
