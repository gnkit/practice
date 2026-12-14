import { describe, expect, it } from 'vitest'
import type { OrderDetailItem, OrderSectionItem } from '../api/ordersApi'
import { assignmentPeriods } from './assignmentPeriods'

function section(overrides: Partial<OrderSectionItem>): OrderSectionItem {
  return {
    id: 1,
    sort_order: 1,
    number_label: '1',
    body: 'Текст',
    starts_on: '2026-01-19',
    ends_on: '2026-05-01',
    groups: [],
    ...overrides,
  }
}

function order(sections: OrderSectionItem[]): OrderDetailItem {
  return { sections } as OrderDetailItem
}

describe('assignmentPeriods', () => {
  it('offers valid section ranges and deduplicates identical dates', () => {
    const periods = assignmentPeriods(
      order([
        section({ id: 1 }),
        section({ id: 2 }),
        section({ id: 3, starts_on: '2026-03-01', ends_on: '2026-04-01' }),
      ]),
    )

    expect(periods).toEqual([
      { key: 'section-1', starts_on: '2026-01-19', ends_on: '2026-05-01' },
      { key: 'section-3', starts_on: '2026-03-01', ends_on: '2026-04-01' },
    ])
  })

  it('skips text-only and inverted sections', () => {
    const periods = assignmentPeriods(
      order([
        section({ id: 1, starts_on: null, ends_on: null }),
        section({ id: 2, starts_on: '2026-05-01', ends_on: '2026-01-19' }),
      ]),
    )

    expect(periods).toEqual([])
  })

  it('returns an empty list without an order', () => {
    expect(assignmentPeriods(undefined)).toEqual([])
  })
})
