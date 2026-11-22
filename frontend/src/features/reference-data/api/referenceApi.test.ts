import { describe, expect, it } from 'vitest'
import { buildReferenceParams } from './referenceApi'

describe('buildReferenceParams', () => {
  it('uses default pagination', () => {
    expect(buildReferenceParams({})).toEqual({ page: 1, per_page: 20 })
  })

  it('passes search and sort', () => {
    expect(buildReferenceParams({ page: 2, perPage: 50, q: 'эконом', sort: '-name_ru' })).toEqual({
      page: 2,
      per_page: 50,
      q: 'эконом',
      sort: '-name_ru',
    })
  })

  it('sends parent filters in Laravel bracket notation', () => {
    expect(buildReferenceParams({ filter: { faculty_id: 7 } })).toMatchObject({
      'filter[faculty_id]': 7,
    })
  })

  it('skips empty filters', () => {
    const params = buildReferenceParams({ filter: { faculty_id: '', program_id: undefined } })

    expect(params).toEqual({ page: 1, per_page: 20 })
  })
})
