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
  'orders.view',
  'orders.manage',
  'assignments.manage',
]

const umoPermissions = [
  'reference.view',
  'reference.manage',
  'users.view',
  'users.view_all',
  'users.import',
  'roles.view',
  'orders.view',
  'orders.manage',
  'assignments.manage',
]

const deanPermissions = ['reference.view', 'users.view', 'orders.view']

const ordersPages = ['Приказы', 'Назначения', 'Типы практик', 'Организации']

const referencePages = ['Факультеты', 'Кафедры', 'Программы', 'Группы']

function labels(permissions: string[]): string[] {
  return navigationFor(permissions).flatMap((group) => group.items.map((item) => item.label))
}

describe('navigationFor', () => {
  it('gives admin the full menu', () => {
    expect(labels(adminPermissions)).toEqual([
      'Рабочий стол',
      'Пользователи',
      'Импорт',
      ...ordersPages,
      'Роли и права',
      ...referencePages,
    ])
  })

  it('gives umo the operational pages', () => {
    expect(labels(umoPermissions)).toEqual([
      'Рабочий стол',
      'Пользователи',
      'Импорт',
      ...ordersPages,
      'Роли и права',
      ...referencePages,
    ])
  })

  it('gives a scoped dean users, orders and reference data', () => {
    expect(labels(deanPermissions)).toEqual([
      'Рабочий стол',
      'Пользователи',
      ...ordersPages,
      ...referencePages,
    ])
  })

  it('shows only the dashboard without permissions', () => {
    expect(labels([])).toEqual(['Рабочий стол'])
  })

  it('lets a custom role with one permission see one section', () => {
    expect(labels(['users.view'])).toEqual(['Рабочий стол', 'Пользователи'])
    expect(labels(['roles.view'])).toEqual(['Рабочий стол', 'Роли и права'])
    expect(labels(['orders.view'])).toEqual(['Рабочий стол', ...ordersPages])
  })

  it('groups reference pages under one heading', () => {
    const groups = navigationFor(['reference.view'])

    expect(groups).toHaveLength(2)
    expect(groups[1]?.label).toBe('Справочники')
  })
})
