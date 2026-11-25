import { describe, expect, it } from 'vitest'
import { reviewersText } from './labels'

describe('reviewersText', () => {
  it('shows a dash without reviewers', () => {
    expect(reviewersText([])).toBe('—')
  })

  it('joins reviewers with their role and grade', () => {
    expect(
      reviewersText([
        { full_name: 'Иванов Иван', role_label: 'Руководитель', grade: 85 },
        { full_name: 'Петров Пётр', role_label: 'Предметник', grade: null },
      ]),
    ).toBe('Иванов Иван (Руководитель) — 85; Петров Пётр (Предметник)')
  })
})
