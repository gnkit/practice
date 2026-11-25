import { buttonVariants } from '@/components/ui/button'
import { useUser } from '@/features/auth/model/useUser'
import { DIARY_STATUS_LABELS, DIARY_STATUS_TONES } from '@/features/orders/model/labels'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import {
  reportExportUrl,
  type PerformanceRow,
} from '../api/reportsApi'
import { numberOrDash, reviewersText } from '../model/labels'
import {
  usePerformanceReport,
  useReportFilterState,
  useReportFilters,
} from '../model/useReports'
import { ReportFilterBar } from './ReportFilterBar'

export function PerformancePage() {
  const { user } = useUser()
  const canExport = can(user?.permissions ?? [], PERMISSIONS.reportsExport)
  const { options } = useReportFilters()
  const { filters, page, setPage, update } = useReportFilterState(
    { min_overdue: '1' },
    { resetMinOverdueOnStatus: true },
  )
  const { rows, meta, isLoading, error, refetch } = usePerformanceReport(filters, page)

  const columns: DataColumn<PerformanceRow>[] = [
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
      render: (row) =>
        row.group === null ? '—' : (
          <div>
            <p>{row.group.name}</p>
            <p className="text-xs text-muted-foreground">{row.group.course} курс</p>
          </div>
        ),
    },
    {
      key: 'faculty',
      header: 'Факультет / кафедра',
      render: (row) => (
        <div>
          <p>{row.faculty?.name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.department?.name ?? ''}</p>
        </div>
      ),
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
      key: 'weeks',
      header: 'Прошло недель',
      render: (row) => `${row.past_weeks} / ${row.total_weeks}`,
    },
    {
      key: 'overdue',
      header: 'Просрочено',
      render: (row) => (
        <span className={row.overdue_weeks > 0 ? 'font-medium text-destructive' : ''}>
          {row.overdue_weeks}
        </span>
      ),
    },
    {
      key: 'without_report',
      header: 'Без отчёта',
      render: (row) => row.without_report,
    },
    {
      key: 'reviewers',
      header: 'Оценивающие',
      className: 'min-w-[260px]',
      render: (row) => (
        <span className="text-xs text-muted-foreground">{reviewersText(row.reviewers)}</span>
      ),
    },
    {
      key: 'average',
      header: 'Средний',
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
  ]

  return (
    <div className="space-y-6">
      <PageHeader
        title="Успеваемость и отстающие"
        description="Прошлые недели, просрочки, недели без отчёта и оценки по студентам."
        actions={
          canExport ? (
            <a
              className={buttonVariants({ variant: 'outline' })}
              href={reportExportUrl('performance', filters)}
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
          'min_overdue',
        ]}
        onChange={update}
      />
      <p className="text-xs text-muted-foreground">
        Для статусов «Сдан», «Проверен» и «Оценён» порог просрочек автоматически
        сбрасывается на 0, иначе такие строки скрываются.
      </p>

      <div className="overflow-x-auto">
        <DataTable<PerformanceRow>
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
          emptyDescription="Измените фильтры или снизьте порог просрочек."
        />
      </div>
    </div>
  )
}
