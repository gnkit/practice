import { describe, expect, it } from 'vitest'
import { navigationFor } from './navigation'

const adminPermissions = [
  'reference.view',
  'reference.manage',
  'users.view',
  'users.view_all',
  'users.manage',
  'users.import',
  'roles.view',
  'roles.manage',
  'settings.view',
  'settings.manage',
]

const umoPermissions = ['reference.view', 'reference.manage', 'users.view', 'users.view_all', 'users.import', 'roles.view']

const deanPermissions = ['reference.view', 'users.view']

function labels(permissions: string[]): string[] {
  return navigationFor(permissions).flatMap((group) => group.items.map((item) => item.label))
}

describe('navigationFor', () => {
  it('gives admin the full menu', () => {
    expect(labels(adminPermissions)).toEqual([
      'Рабочий стол',
      'Пользователи',
      'Импорт',
      'Роли и права',
      'Настройки',
      'Факультеты',
      'Кафедры',
      'Программы',
      'Группы',
    ])
  })

  it('gives umo everything except settings', () => {
    expect(labels(umoPermissions)).toEqual([
      'Рабочий стол',
      'Пользователи',
      'Импорт',
      'Роли и права',
      'Факультеты',
      'Кафедры',
      'Программы',
      'Группы',
    ])
  })

  it('gives a scoped dean users and reference data only', () => {
    expect(labels(deanPermissions)).toEqual([
      'Рабочий стол',
      'Пользователи',
      'Факультеты',
      'Кафедры',
      'Программы',
      'Группы',
    ])
  })

  it('shows only the dashboard without permissions', () => {
    expect(labels([])).toEqual(['Рабочий стол'])
  })

  it('lets a custom role with one permission see one section', () => {
    expect(labels(['users.view'])).toEqual(['Рабочий стол', 'Пользователи'])
    expect(labels(['roles.view'])).toEqual(['Рабочий стол', 'Роли и права'])
    expect(labels(['settings.view'])).toEqual(['Рабочий стол', 'Настройки'])
  })

  it('groups reference pages under one heading', () => {
    const groups = navigationFor(['reference.view'])

    expect(groups).toHaveLength(2)
    expect(groups[1]?.label).toBe('Справочники')
  })
})
