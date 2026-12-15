import type { ApprovalRouteStep, OrderDetailItem } from '../api/ordersApi'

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
export function buildChecklist(
  order: OrderDetailItem | undefined,
  routeOverride?: ApprovalRouteStep[],
): ChecklistItem[] {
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
    id: 'academicYear',
    status: (order.academic_year ?? '').trim() !== '' ? 'ok' : 'error',
  })
  const route = routeOverride ?? order.approval_route ?? []
  const routeOk = route.length > 0 && route.every((step) => step.user_id !== null)
  items.push({ id: 'approvalRoute', status: routeOk ? 'ok' : 'error' })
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

      // Spec 123: signing additionally requires a main place and an
      // active-teacher tutor on every row (the server FKs are NOT NULL;
      // this mirror catches stale tutor assignments in the UI data).
      const missingAssignmentData = group.students.some(
        (student) => student.institution_id === null || student.tutor_id === null,
      )

      if (missingAssignmentData) {
        items.push({ id: 'student-place-tutor', status: 'error', sectionId: section.id })
      }
    }
  }

  // Spec 124: a student may appear only once in the order (any section or
  // group). The server blocks this at composition and re-checks it on
  // signing; this mirror flags rows written outside the API.
  const seenStudents = new Set<number>()

  for (const section of order.sections) {
    for (const group of section.groups) {
      for (const student of group.students) {
        if (seenStudents.has(student.student_id)) {
          items.push({
            id: 'student-duplicate',
            status: 'error',
            sectionId: section.id,
          })
        } else {
          seenStudents.add(student.student_id)
        }
      }
    }
  }

  return items
}

export function hasChecklistErrors(items: ChecklistItem[]): boolean {
  return items.some((item) => item.status === 'error')
}
