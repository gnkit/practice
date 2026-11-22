import { describe, expect, it } from 'vitest'
import { navigationFor } from './navigation'

function labels(roles: string[]): string[] {
  return navigationFor(roles).flatMap((group) => group.items.map((item) => item.label))
}

describe('navigationFor', () => {
  it('gives admin the dashboard, users, import and reference data', () => {
    expect(labels(['admin'])).toEqual([
      'Рабочий стол',
      'Пользователи',
      'Импорт',
      'Факультеты',
      'Кафедры',
      'Программы',
      'Группы',
    ])
  })

  it('gives umo the same pages', () => {
    expect(labels(['umo'])).toHaveLength(7)
  })

  it('hides import from deans but keeps users and reference data', () => {
    for (const role of ['dean', 'department_head']) {
      expect(labels([role])).toEqual([
        'Рабочий стол',
        'Пользователи',
        'Факультеты',
        'Кафедры',
        'Программы',
        'Группы',
      ])
    }
  })

  it('hides users and import from ccibp but keeps reference data', () => {
    expect(labels(['ccibp'])).toEqual([
      'Рабочий стол',
      'Факультеты',
      'Кафедры',
      'Программы',
      'Группы',
    ])
  })

  it('shows only the dashboard to students and teachers', () => {
    for (const role of ['student', 'teacher', 'subject_teacher', 'class_teacher']) {
      expect(labels([role])).toEqual(['Рабочий стол'])
    }
  })

  it('groups reference pages under one heading', () => {
    const groups = navigationFor(['admin'])

    expect(groups).toHaveLength(2)
    expect(groups[1]?.label).toBe('Справочники')
  })

  it('handles a user without roles', () => {
    expect(labels([])).toEqual(['Рабочий стол'])
  })
})
