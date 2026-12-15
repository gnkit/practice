import { describe, expect, it } from 'vitest'
import type { OrderDetailItem } from '../api/ordersApi'
import { buildChecklist, hasChecklistErrors } from './checklist'

function order(overrides: Partial<OrderDetailItem> = {}): OrderDetailItem {
  return {
    id: 5,
    number: null,
    type: 'direction',
    status: 'draft',
    faculty_id: 6,
    department_id: 33,
    academic_year: '2025-2026',
    semester: 2,
    practice_type_id: null,
    locale: 'kk',
    title: 'Заголовок',
    registered_at: null,
    document_status: 'none',
    document_error: null,
    has_document: false,
    has_docx: false,
    has_pdf: false,
    assignments_count: 0,
    students_count: 1,
    sections_count: 1,
    can_edit: true,
    can_delete: true,
    author: null,
    periods: [],
    created_at: '2026-01-01T00:00:00Z',
    preamble: 'БҰЙЫРАМЫН:',
    basis: null,
    signatory_label: 'Ректор',
    approval_route: [
      { role: 'department_head', user_id: 201, user_name: 'Зав. кафедрой' },
      { role: 'rector', user_id: 204, user_name: 'Ректор' },
    ],
    sections: [
      {
        id: 11,
        sort_order: 1,
        number_label: '1',
        body: 'Текст',
        starts_on: '2026-01-19',
        ends_on: '2026-05-01',
        groups: [
          {
            id: 21,
            sort_order: 1,
            group_id: 31,
            group_label: 'Группа',
            students: [
              {
                id: 1001,
                row_no: 1,
                student_id: 1001,
                institution_id: 26,
                place_label: 'Место',
                tutor_id: 620,
                supervisor_label: 'Руководитель',
              },
            ],
          },
        ],
      },
    ],
    ...overrides,
  } as OrderDetailItem
}

describe('buildChecklist', () => {
  it('is ok for a complete order', () => {
    const items = buildChecklist(order())

    expect(items.every((item) => item.status === 'ok')).toBe(true)
    expect(hasChecklistErrors(items)).toBe(false)
  })

  it('flags an incomplete header', () => {
    const items = buildChecklist(order({ signatory_label: '' }))

    expect(items.find((item) => item.id === 'header')?.status).toBe('error')
  })

  it('flags a group section without dates', () => {
    const base = order()
    const items = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            starts_on: null,
            ends_on: null,
          },
        ],
      }),
    )

    expect(items.find((item) => item.id === 'section-dates')?.sectionId).toBe(11)
  })

  it('flags an empty group and missing labels', () => {
    const base = order()
    const empty = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            groups: [{ ...base.sections[0]!.groups[0]!, students: [] }],
          },
        ],
      }),
    )
    expect(empty.find((item) => item.id === 'group-empty')?.status).toBe('error')

    const missing = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            groups: [
              {
                ...base.sections[0]!.groups[0]!,
                students: [{ ...base.sections[0]!.groups[0]!.students[0]!, place_label: ' ' }],
              },
            ],
          },
        ],
      }),
    )
    expect(missing.find((item) => item.id === 'student-labels')?.status).toBe('error')

    const noTutor = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            groups: [
              {
                ...base.sections[0]!.groups[0]!,
                students: [{ ...base.sections[0]!.groups[0]!.students[0]!, tutor_id: null }],
              },
            ],
          },
        ],
      }),
    )
    expect(noTutor.find((item) => item.id === 'student-place-tutor')?.status).toBe('error')
  })

  it('flags a student listed twice in the order', () => {
    const base = order()
    const items = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            groups: [
              base.sections[0]!.groups[0]!,
              {
                ...base.sections[0]!.groups[0]!,
                id: 22,
              },
            ],
          },
        ],
      }),
    )

    expect(items.find((item) => item.id === 'student-duplicate')?.status).toBe('error')
  })

  it('flags a section with neither text nor groups', () => {
    const base = order()
    const items = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            number_label: null,
            body: '   ',
            groups: [],
          },
        ],
      }),
    )

    expect(items.find((item) => item.id === 'section-empty')?.sectionId).toBe(11)
    expect(hasChecklistErrors(items)).toBe(true)
  })

  it('accepts a text-only section without a number', () => {
    const base = order()
    const items = buildChecklist(
      order({
        sections: [
          {
            ...base.sections[0]!,
            number_label: null,
            body: 'Текст пункта',
            starts_on: null,
            ends_on: null,
            groups: [],
          },
        ],
      }),
    )

    expect(items.find((item) => item.id === 'section-empty')).toBeUndefined()
  })

  it('flags a missing academic year and incomplete approval route', () => {
    const missingYear = buildChecklist(order({ academic_year: null }))
    expect(missingYear.find((item) => item.id === 'academicYear')?.status).toBe('error')

    const missingRoute = buildChecklist(order({ approval_route: [] }))
    expect(missingRoute.find((item) => item.id === 'approvalRoute')?.status).toBe('error')

    const missingApprover = buildChecklist(
      order({
        approval_route: [
          { role: 'department_head', user_id: 201, user_name: 'Зав. кафедрой' },
          { role: 'rector', user_id: null, user_name: null },
        ],
      }),
    )
    expect(missingApprover.find((item) => item.id === 'approvalRoute')?.status).toBe('error')
  })

  it('accepts an effective route draft override', () => {
    const items = buildChecklist(order({ approval_route: [] }), [
      { role: 'rector', user_id: 204, user_name: 'Ректор' },
    ])

    expect(items.find((item) => item.id === 'approvalRoute')?.status).toBe('ok')
  })

  it('returns nothing without an order', () => {
    expect(buildChecklist(undefined)).toEqual([])
  })
})
