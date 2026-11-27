import { describe, expect, it } from 'vitest'
import { actionLabels, canImport, importTypeLabels } from './importsApi'

describe('importsApi helpers', () => {
  it('lets a role with users.import import', () => {
    expect(canImport(['users.import'])).toBe(true)
  })

  it('denies without the permission', () => {
    expect(canImport(['users.view', 'reference.view'])).toBe(false)
    expect(canImport([])).toBe(false)
  })

  it('labels import types', () => {
    expect(importTypeLabels().students).toBe('Студенты')
    expect(importTypeLabels().teachers).toBe('Преподаватели')
  })

  it('labels row actions', () => {
    expect(actionLabels().create).toBe('Создать')
    expect(actionLabels().update).toBe('Обновить')
    expect(actionLabels().error).toBe('Ошибка')
  })
})
