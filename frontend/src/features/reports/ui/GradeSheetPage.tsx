import { buttonVariants } from '@/components/ui/button'
import { useUser } from '@/features/auth/model/useUser'
import { DIARY_STATUS_LABELS, DIARY_STATUS_TONES } from '@/features/orders/model/labels'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import { reportExportUrl, type GradeSheetRow } from '../api/reportsApi'
import { numberOrDash, reviewersText } from '../model/labels'
import {
  useGradeSheet,
  useReportFilterState,
  useReportFilters,
} from '../model/useReports'
import { ReportFilterBar } from './ReportFilterBar'

export function GradeSheetPage() {
  const { user } = useUser()
  const canExport = can(user?.permissions ?? [], PERMISSIONS.reportsExport)
  const { options } = useReportFilters()
  const { filters, page, setPage, update } = useReportFilterState({})
  const { rows, meta, isLoading, error, refetch } = useGradeSheet(filters, page)

  const columns: DataColumn<GradeSheetRow>[] = [
    {
      key: 'student',
      header: 'Студент',
      render: (row) => (
        <div>
          <p className="font-medium">{row.student.full_name}</p>
          <p className="text-xs text-muted-foreground">{row.student.iin ?? ''}</p>
        </div>
      ),
    },
    {
      key: 'group',
      header: 'Группа',
      render: (row) => row.group?.name ?? '—',
    },
    {
      key: 'faculty',
      header: 'Факультет',
      render: (row) => row.faculty?.name ?? '—',
    },
    {
      key: 'order',
      header: 'Приказ',
      render: (row) => row.order.number,
    },
    {
      key: 'institution',
      header: 'Организация',
      render: (row) => row.institution.name,
    },
    {
      key: 'period',
      header: 'Период',
      render: (row) => `${formatIsoDate(row.period.starts_on)} — ${formatIsoDate(row.period.ends_on)}`,
    },
    {
      key: 'reviewers',
      header: 'Оценивающие',
      className: 'min-w-[300px]',
      render: (row) => (
        <span className="text-xs text-muted-foreground">{reviewersText(row.reviewers)}</span>
      ),
    },
    {
      key: 'average',
      header: 'Средний балл',
      render: (row) => numberOrDash(row.average),
    },
    {
      key: 'final_grade',
      header: 'Итог',
      render: (row) => numberOrDash(row.final_grade),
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
      key: 'published',
      header: 'Опубликован',
      render: (row) => (row.published ? 'Да' : 'Нет'),
    },
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title="Ведомость оценок"
        description="Все оценивающие по дневнику, средний балл и опубликованный итог."
        actions={
          canExport ? (
            <a
              className={buttonVariants({ variant: 'outline' })}
              href={reportExportUrl('grade-sheet', filters)}
            >
              Экспорт в Excel
            </a>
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
      />

      <div className="overflow-x-auto">
        <DataTable<GradeSheetRow>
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
          emptyTitle="Строк нет"
          emptyDescription="По выбранным фильтрам дневников не найдено."
        />
      </div>
    </div>
  )
}
