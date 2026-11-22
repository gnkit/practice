import { describe, expect, it } from 'vitest'
import { actionLabels, canImport, importTypeLabels } from './importsApi'

describe('importsApi helpers', () => {
  it('lets admin and umo import', () => {
    expect(canImport(['admin'])).toBe(true)
    expect(canImport(['umo'])).toBe(true)
  })

  it('denies other roles', () => {
    for (const role of ['dean', 'department_head', 'teacher', 'student', 'ccibp']) {
      expect(canImport([role])).toBe(false)
    }
  })

  it('labels import types', () => {
    expect(importTypeLabels.students).toBe('Студенты')
    expect(importTypeLabels.teachers).toBe('Преподаватели')
  })

  it('labels row actions', () => {
    expect(actionLabels.create).toBe('Создать')
    expect(actionLabels.update).toBe('Обновить')
    expect(actionLabels.error).toBe('Ошибка')
  })
})
