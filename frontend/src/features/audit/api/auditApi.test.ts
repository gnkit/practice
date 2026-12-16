import { describe, expect, it } from 'vitest'
import { buildAuditParams } from './auditApi'

describe('buildAuditParams', () => {
  it('uses default pagination', () => {
    expect(buildAuditParams({})).toEqual({ page: 1, per_page: 20 })
  })

  it('sends every filter in Laravel bracket notation', () => {
    expect(
      buildAuditParams({
        page: 2,
        perPage: 50,
        filter: {
          action: 'order',
          entity_type: 'App\\Models\\Order',
          entity_id: 42,
          user_id: '7',
          request_id: 'req-1',
          date_from: '2026-12-01',
          date_to: '2026-12-16',
        },
      }),
    ).toEqual({
      page: 2,
      per_page: 50,
      'filter[action]': 'order',
      'filter[entity_type]': 'App\\Models\\Order',
      'filter[entity_id]': 42,
      'filter[user_id]': '7',
      'filter[request_id]': 'req-1',
      'filter[date_from]': '2026-12-01',
      'filter[date_to]': '2026-12-16',
    })
  })

  it('skips empty filters', () => {
    expect(
      buildAuditParams({
        filter: {
          action: '',
          entity_type: '',
          entity_id: '',
          user_id: '',
          request_id: '',
          date_from: undefined,
          date_to: undefined,
        },
      }),
    ).toEqual({ page: 1, per_page: 20 })
  })
})
