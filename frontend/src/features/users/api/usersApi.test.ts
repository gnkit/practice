import { describe, expect, it } from 'vitest'
import { buildUserParams } from './usersApi'

describe('buildUserParams', () => {
  it('uses default pagination', () => {
    expect(buildUserParams({})).toEqual({ page: 1, per_page: 20 })
  })

  it('sends filters in Laravel bracket notation', () => {
    expect(buildUserParams({ role: 'student', status: 'active' })).toMatchObject({
      'filter[role]': 'student',
      'filter[status]': 'active',
    })
  })

  it('passes search and sort', () => {
    expect(buildUserParams({ q: 'Иванов', sort: '-created_at' })).toMatchObject({
      q: 'Иванов',
      sort: '-created_at',
    })
  })

  it('skips empty filters', () => {
    expect(buildUserParams({ role: '', status: '' })).toEqual({ page: 1, per_page: 20 })
  })
})
