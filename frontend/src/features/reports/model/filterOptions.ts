import type { ReportFilterOptions, ReportFilters } from '../api/reportsApi'

export interface FilteredReportOptions {
  departments: ReportFilterOptions['departments']
  programs: ReportFilterOptions['programs']
  groups: ReportFilterOptions['groups']
}

/**
 * Narrows the dependent selects: departments by faculty, programmes by
 * department/faculty, groups by programme/department/faculty.
 */
export function filterReportOptions(
  options: ReportFilterOptions | undefined,
  values: ReportFilters,
): FilteredReportOptions {
  if (options === undefined) {
    return { departments: [], programs: [], groups: [] }
  }

  const facultyId = values.faculty_id ? Number(values.faculty_id) : null
  const departmentId = values.department_id ? Number(values.department_id) : null
  const programId = values.program_id ? Number(values.program_id) : null

  const departments = options.departments.filter(
    (department) => facultyId === null || department.faculty_id === facultyId,
  )
  const allowedDepartmentIds = new Set(departments.map((department) => department.id))

  const programs = options.programs.filter((program) =>
    departmentId !== null
      ? program.department_id === departmentId
      : allowedDepartmentIds.has(program.department_id),
  )
  const allowedProgramIds = new Set(programs.map((program) => program.id))

  const groups = options.groups.filter((group) =>
    programId !== null
      ? group.program_id === programId
      : allowedProgramIds.has(group.program_id),
  )

  return { departments, programs, groups }
}
