import { describe, expect, it } from 'vitest'
import type { ReportFilterOptions } from '../api/reportsApi'
import { filterReportOptions } from './filterOptions'

const options: ReportFilterOptions = {
  faculties: [
    { id: 1, name: 'Факультет А' },
    { id: 2, name: 'Факультет Б' },
  ],
  departments: [
    { id: 10, faculty_id: 1, name: 'Кафедра А' },
    { id: 20, faculty_id: 2, name: 'Кафедра Б' },
  ],
  programs: [
    { id: 100, department_id: 10, code: 'P1', name: 'Программа А' },
    { id: 200, department_id: 20, code: 'P2', name: 'Программа Б' },
  ],
  groups: [
    { id: 1000, program_id: 100, code: 'G1', name: 'Группа А', course: 1 },
    { id: 2000, program_id: 200, code: 'G2', name: 'Группа Б', course: 2 },
  ],
  orders: [],
  institutions: [],
  tutors: [],
  statuses: [],
}

describe('filterReportOptions', () => {
  it('keeps everything without filters', () => {
    expect(filterReportOptions(options, {})).toEqual({
      departments: options.departments,
      programs: options.programs,
      groups: options.groups,
    })
  })

  it('narrows programmes and groups by faculty even without a department', () => {
    const result = filterReportOptions(options, { faculty_id: '1' })

    expect(result.departments.map((department) => department.id)).toEqual([10])
    expect(result.programs.map((program) => program.id)).toEqual([100])
    expect(result.groups.map((group) => group.id)).toEqual([1000])
  })

  it('narrows programmes and groups by department', () => {
    const result = filterReportOptions(options, { department_id: '20' })

    expect(result.programs.map((program) => program.id)).toEqual([200])
    expect(result.groups.map((group) => group.id)).toEqual([2000])
  })

  it('keeps only the selected programme groups', () => {
    const result = filterReportOptions(options, { program_id: '100' })

    expect(result.groups.map((group) => group.id)).toEqual([1000])
  })

  it('returns empty lists before options are loaded', () => {
    expect(filterReportOptions(undefined, { faculty_id: '1' })).toEqual({
      departments: [],
      programs: [],
      groups: [],
    })
  })
})
