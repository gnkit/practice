import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import type {
  ReportFilterKey,
  ReportFilterOptions,
  ReportFilters,
} from '../api/reportsApi'

const LABELS: Record<ReportFilterKey, string> = {
  order_id: 'Приказ',
  faculty_id: 'Факультет',
  department_id: 'Кафедра',
  program_id: 'Программа',
  group_id: 'Группа',
  institution_id: 'Организация',
  tutor_id: 'Тьютор',
  status: 'Статус',
  min_overdue: 'Мин. просрочено',
}

export interface ReportFilterBarProps {
  values: ReportFilters
  options: ReportFilterOptions | undefined
  keys: ReportFilterKey[]
  onChange: (key: ReportFilterKey, value: string) => void
}

export function ReportFilterBar({ values, options, keys, onChange }: ReportFilterBarProps) {
  const facultyId = values.faculty_id ? Number(values.faculty_id) : null
  const departmentId = values.department_id ? Number(values.department_id) : null

  const departments = (options?.departments ?? []).filter(
    (department) => facultyId === null || department.faculty_id === facultyId,
  )
  const programs = (options?.programs ?? []).filter(
    (program) => departmentId === null || program.department_id === departmentId,
  )
  const programIds = new Set(programs.map((program) => program.id))
  const groups = (options?.groups ?? []).filter((group) => {
    if (values.program_id) {
      return group.program_id === Number(values.program_id)
    }

    if (departmentId !== null) {
      return programIds.has(group.program_id)
    }

    return true
  })

  return (
    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
      {keys.map((key) => {
        const id = `report-filter-${key}`
        const value = values[key] ?? ''

        return (
          <div key={key} className="space-y-2">
            <Label htmlFor={id}>{LABELS[key]}</Label>
            {key === 'min_overdue' ? (
              <Input
                id={id}
                type="number"
                min={0}
                max={100}
                value={value}
                onChange={(event) => onChange(key, event.target.value)}
              />
            ) : (
              <Select
                id={id}
                value={value}
                onChange={(event) => onChange(key, event.target.value)}
              >
                <option value="">Все</option>
                {key === 'order_id'
                  ? options?.orders.map((order) => (
                      <option key={order.id} value={order.id}>
                        {order.number}
                      </option>
                    ))
                  : null}
                {key === 'faculty_id'
                  ? options?.faculties.map((faculty) => (
                      <option key={faculty.id} value={faculty.id}>
                        {faculty.name}
                      </option>
                    ))
                  : null}
                {key === 'department_id'
                  ? departments.map((department) => (
                      <option key={department.id} value={department.id}>
                        {department.name}
                      </option>
                    ))
                  : null}
                {key === 'program_id'
                  ? programs.map((program) => (
                      <option key={program.id} value={program.id}>
                        {program.code} · {program.name}
                      </option>
                    ))
                  : null}
                {key === 'group_id'
                  ? groups.map((group) => (
                      <option key={group.id} value={group.id}>
                        {group.name}
                      </option>
                    ))
                  : null}
                {key === 'institution_id'
                  ? options?.institutions.map((institution) => (
                      <option key={institution.id} value={institution.id}>
                        {institution.name}
                      </option>
                    ))
                  : null}
                {key === 'tutor_id'
                  ? options?.tutors.map((tutor) => (
                      <option key={tutor.id} value={tutor.id}>
                        {tutor.full_name}
                      </option>
                    ))
                  : null}
                {key === 'status'
                  ? options?.statuses.map((status) => (
                      <option key={status.value} value={status.value}>
                        {status.label}
                      </option>
                    ))
                  : null}
              </Select>
            )}
          </div>
        )
      })}
    </div>
  )
}
