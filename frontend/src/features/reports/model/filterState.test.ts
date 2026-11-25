import { describe, expect, it } from 'vitest'
import { applyReportFilterChange } from './useReports'

describe('applyReportFilterChange', () => {
  it('sets and removes a filter', () => {
    expect(applyReportFilterChange({}, 'order_id', '5')).toMatchObject({ order_id: '5' })
    expect(applyReportFilterChange({ order_id: '5' }, 'order_id', '')).toEqual({})
  })

  it('clears dependent filters when a parent changes', () => {
    expect(
      applyReportFilterChange(
        {
          faculty_id: '1',
          department_id: '10',
          program_id: '100',
          group_id: '1000',
        },
        'faculty_id',
        '2',
      ),
    ).toEqual({ faculty_id: '2' })

    expect(
      applyReportFilterChange(
        { department_id: '10', program_id: '100', group_id: '1000' },
        'department_id',
        '20',
      ),
    ).toEqual({ department_id: '20' })
  })

  it('resets the laggards threshold when a status is selected', () => {
    const result = applyReportFilterChange(
      { min_overdue: '1' },
      'status',
      'graded',
      { resetMinOverdueOnStatus: true },
    )

    expect(result).toEqual({ min_overdue: '0', status: 'graded' })
  })

  it('does not touch the threshold when status is cleared', () => {
    const result = applyReportFilterChange(
      { min_overdue: '1', status: 'graded' },
      'status',
      '',
      { resetMinOverdueOnStatus: true },
    )

    expect(result).toEqual({ min_overdue: '1' })
  })
})
