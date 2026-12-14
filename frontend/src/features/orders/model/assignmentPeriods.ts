import type { OrderDetailItem } from '../api/ordersApi'

export interface PeriodOption {
  key: string
  starts_on: string
  ends_on: string
}

/**
 * Assignment periods come only from valid order sections. A section without
 * both dates or with an inverted range is not offered; identical ranges are
 * deduplicated. `order_periods` is not used by the new orders flow.
 */
export function assignmentPeriods(order: OrderDetailItem | undefined): PeriodOption[] {
  if (!order) {
    return []
  }

  const options: PeriodOption[] = []
  const seen = new Set<string>()

  for (const section of order.sections) {
    if (section.starts_on === null || section.ends_on === null) {
      continue
    }

    if (section.starts_on > section.ends_on) {
      continue
    }

    const range = `${section.starts_on}/${section.ends_on}`

    if (seen.has(range)) {
      continue
    }

    seen.add(range)
    options.push({
      key: `section-${section.id}`,
      starts_on: section.starts_on,
      ends_on: section.ends_on,
    })
  }

  return options
}
