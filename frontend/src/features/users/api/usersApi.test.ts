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

  it('sends placement filters in bracket notation', () => {
    expect(
      buildUserParams({
        role: 'student',
        status: 'active',
        filter: {
          group_id: 4,
          faculty_id: '',
          department_id: '7',
          program_id: 8,
          program_group_id: '3',
          course: 2,
        },
      }),
    ).toMatchObject({
      'filter[role]': 'student',
      'filter[status]': 'active',
      'filter[group_id]': 4,
      'filter[department_id]': '7',
      'filter[program_id]': 8,
      'filter[program_group_id]': '3',
      'filter[course]': 2,
    })
  })
})
