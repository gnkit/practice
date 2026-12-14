import type { OrderDetailItem } from '../api/ordersApi'

export type ChecklistStatus = 'ok' | 'warning' | 'error'

export interface ChecklistItem {
  id: string
  status: ChecklistStatus
  sectionId?: number | undefined
}

/**
 * Mirrors OrderValidationService::assertCanGenerate on the client so the
 * "Проверка" panel can show what will block generation before the server
 * rejects it. Warnings stay server-side; this is only the hard readiness.
 */
export function buildChecklist(order: OrderDetailItem | undefined): ChecklistItem[] {
  if (!order) {
    return []
  }

  const items: ChecklistItem[] = []
  const headerOk =
    (order.title ?? '').trim() !== '' &&
    (order.preamble ?? '').trim() !== '' &&
    (order.signatory_label ?? '').trim() !== ''

  items.push({ id: 'header', status: headerOk ? 'ok' : 'error' })
  items.push({
    id: 'sections',
    status: order.sections.length > 0 ? 'ok' : 'error',
  })

  for (const section of order.sections) {
    const hasDates = section.starts_on !== null && section.ends_on !== null

    if (section.groups.length === 0 && (section.body ?? '').trim() === '') {
      items.push({ id: 'section-empty', status: 'error', sectionId: section.id })
      continue
    }

    if (section.groups.length > 0 && !hasDates) {
      items.push({ id: 'section-dates', status: 'error', sectionId: section.id })
      continue
    }

    for (const group of section.groups) {
      if (group.students.length === 0) {
        items.push({ id: 'group-empty', status: 'error', sectionId: section.id })
        continue
      }

      const missingLabels = group.students.some(
        (student) => student.place_label.trim() === '' || student.supervisor_label.trim() === '',
      )

      if (missingLabels) {
        items.push({ id: 'student-labels', status: 'error', sectionId: section.id })
      }
    }
  }

  return items
}

export function hasChecklistErrors(items: ChecklistItem[]): boolean {
  return items.some((item) => item.status === 'error')
}
