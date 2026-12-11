import { describe, expect, it } from 'vitest'
import { buildReportParams, reportExportUrl } from './reportsApi'

describe('buildReportParams', () => {
  it('keeps only filled filters and adds the page', () => {
    expect(
      buildReportParams(
        {
          order_id: '12',
          faculty_id: '',
          min_overdue: '1',
          status: undefined,
        },
        3,
      ),
    ).toEqual({
      page: 3,
      order_id: '12',
      min_overdue: '1',
    })
  })
})

describe('reportExportUrl', () => {
  it('builds an export link with the same filters', () => {
    const url = reportExportUrl('grade-sheet', {
      order_id: '5',
      group_id: '',
      status: 'checked',
    })

    expect(url).toContain('/api/v1/reports/grade-sheet/export?')
    expect(url).toContain('order_id=5')
    expect(url).toContain('status=checked')
    expect(url).toContain('locale=ru')
    expect(url).not.toContain('group_id')
  })
})
