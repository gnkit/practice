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
  'audit.view',
  'orders.view',
  'orders.manage',
  'assignments.manage',
  'diaries.view',
  'diaries.manage',
  'reports.view',
  'reports.export',
]

const staffPermissions = [
  'reference.view',
  'reference.manage',
  'users.view',
  'users.view_all',
  'users.import',
  'roles.view',
  'orders.view',
  'orders.manage',
  'assignments.manage',
  'diaries.view',
  'diaries.manage',
  'reports.view',
  'reports.export',
]

const deanPermissions = [
  'reference.view',
  'users.view',
  'orders.view',
  'diaries.view',
  'reports.view',
  'reports.export',
]

const ordersPages = ['Приказы', 'Организации', 'Назначения']
const diaryPages = ['Дневники']

const referencePages = [
  'Факультеты',
  'Кафедры',
  'Программы',
  'Группы программ',
  'Группы',
  'Учебные годы',
  'Виды практики',
]
const reportPages = ['Успеваемость', 'Ведомость', 'Прогресс факультетов']

function labels(permissions: string[]): string[] {
  return navigationFor(permissions).flatMap((group) => group.items.map((item) => item.label))
}

describe('navigationFor', () => {
  it('gives admin the full menu', () => {
    expect(labels(adminPermissions)).toEqual([
      'Рабочий стол',
      ...ordersPages,
      ...diaryPages,
      ...reportPages,
      ...referencePages,
      'Пользователи',
      'Импорт',
      'Роли и права',
      'Журнал аудита',
    ])
  })

  it('gives operational staff the full set of pages', () => {
    expect(labels(staffPermissions)).toEqual([
      'Рабочий стол',
      ...ordersPages,
      ...diaryPages,
      ...reportPages,
      ...referencePages,
      'Пользователи',
      'Импорт',
      'Роли и права',
    ])
  })

  it('gives a scoped dean users, orders and reference data', () => {
    expect(labels(deanPermissions)).toEqual([
      'Рабочий стол',
      ...ordersPages,
      ...diaryPages,
      ...reportPages,
      ...referencePages,
      'Пользователи',
    ])
  })

  it('shows only the dashboard without permissions', () => {
    expect(labels([])).toEqual(['Рабочий стол'])
  })

  it('gives a student only the diary section', () => {
    expect(labels(['diaries.view'])).toEqual(['Рабочий стол', 'Дневники'])
  })

  it('lets a custom role with one permission see one section', () => {
    expect(labels(['users.view'])).toEqual(['Рабочий стол', 'Пользователи'])
    expect(labels(['roles.view'])).toEqual(['Рабочий стол', 'Роли и права'])
    expect(labels(['orders.view'])).toEqual(['Рабочий стол', ...ordersPages])
    expect(labels(['diaries.view'])).toEqual(['Рабочий стол', ...diaryPages])
    expect(labels(['reports.view'])).toEqual(['Рабочий стол', ...reportPages])
  })

  it('shows the audit log item only with audit.view in the admin group', () => {
    expect(labels(['audit.view'])).toEqual(['Рабочий стол', 'Журнал аудита'])
    expect(labels(deanPermissions)).not.toContain('Журнал аудита')

    const adminGroup = navigationFor(['audit.view']).find(
      (group) => group.label === 'Администрирование',
    )

    expect(adminGroup?.items.map((item) => item.label)).toEqual(['Журнал аудита'])
  })

  it('groups practice and admin pages under their headings', () => {
    const practiceGroups = navigationFor(['orders.view', 'diaries.view'])

    expect(practiceGroups[1]?.label).toBe('Практика')
    expect(practiceGroups[1]?.items.map((item) => item.label)).toEqual([
      ...ordersPages,
      ...diaryPages,
    ])

    const adminGroups = navigationFor(adminPermissions)
    const adminGroup = adminGroups.find((group) => group.label === 'Администрирование')

    expect(adminGroup?.items.map((item) => item.label)).toEqual([
      'Пользователи',
      'Импорт',
      'Роли и права',
      'Журнал аудита',
    ])
  })

  it('groups reference pages under one heading', () => {
    const groups = navigationFor(['reference.view'])

    expect(groups).toHaveLength(2)
    expect(groups[1]?.label).toBe('Справочники')
  })

  it('groups report pages under one heading', () => {
    const groups = navigationFor(['reports.view'])

    expect(groups).toHaveLength(2)
    expect(groups[1]?.label).toBe('Отчёты')
    expect(groups[1]?.items.map((item) => item.label)).toEqual(reportPages)
  })
})
