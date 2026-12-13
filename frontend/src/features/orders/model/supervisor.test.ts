import { describe, expect, it } from 'vitest'
import { composeSupervisorLabel, shortName } from './supervisor'

describe('shortName', () => {
  it('keeps the last name and initials', () => {
    expect(shortName('Макарова Елена Александровна')).toBe('Макарова Е.А.')
  })

  it('keeps a single-word name', () => {
    expect(shortName('Платон')).toBe('Платон')
  })

  it('collapses extra spaces', () => {
    expect(shortName('  Ахметов   Данияр  ')).toBe('Ахметов Д.')
  })
})

describe('composeSupervisorLabel', () => {
  it('joins the degree and the academic title', () => {
    expect(
      composeSupervisorLabel({
        full_name: 'Макарова Елена Александровна',
        degree: 'Кандидат наук',
        academic_title: 'Доцент',
      }),
    ).toBe('Макарова Е.А.\nКандидат наук, Доцент')
  })

  it('falls back to the position', () => {
    expect(
      composeSupervisorLabel({
        full_name: 'Умаров Асилбек Хожалиевич',
        degree: null,
        academic_title: null,
        position: 'старший преподаватель',
      }),
    ).toBe('Умаров А.Х.\nстарший преподаватель')
  })

  it('returns only the name when no attributes exist', () => {
    expect(composeSupervisorLabel({ full_name: 'Баймурзин Айтказы' })).toBe('Баймурзин А.')
  })
})
