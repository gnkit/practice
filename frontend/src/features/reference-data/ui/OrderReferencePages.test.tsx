import { render, screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { z } from 'zod'
import { AcademicYearPage } from './AcademicYearPage'
import { PracticeTypePage } from './PracticeTypePage'

const mocks = vi.hoisted(() => ({
  permissions: ['reference.view', 'reference.manage'] as string[],
  props: [] as Record<string, unknown>[],
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { permissions: mocks.permissions } }),
}))

vi.mock('./ReferencePage', () => ({
  ReferencePage: (props: Record<string, unknown>) => {
    mocks.props.push(props)

    return <div data-testid="reference-page">{String(props.resource)}</div>
  },
}))

interface CapturedField {
  name: string
  type?: string | undefined
}

function lastProps() {
  const props = mocks.props.at(-1)

  if (!props) {
    throw new Error('ReferencePage was not rendered')
  }

  return props
}

describe('order reference management pages', () => {
  beforeEach(() => {
    mocks.permissions = ['reference.view', 'reference.manage']
    mocks.props = []
  })

  it('wires academic years with editable dates and a year format', () => {
    render(<AcademicYearPage />)

    expect(screen.getByTestId('reference-page').textContent).toBe('academic-years')

    const props = lastProps()
    expect(props.canWrite).toBe(true)

    const fields = props.fields as CapturedField[]
    expect(fields.map((field) => field.name)).toEqual(['year', 'starts_on', 'ends_on'])
    expect(fields.filter((field) => field.type === 'date')).toHaveLength(2)

    const schema = props.schema as z.ZodType
    expect(
      schema.safeParse({ year: '2026-2027', starts_on: '2026-09-01', ends_on: '2027-08-31' })
        .success,
    ).toBe(true)
    expect(
      schema.safeParse({ year: '2026/2027', starts_on: '2026-09-01', ends_on: '2027-08-31' })
        .success,
    ).toBe(false)
    expect(
      schema.safeParse({ year: '2026-2027', starts_on: '2027-08-31', ends_on: '2026-09-01' })
        .success,
    ).toBe(false)
  })

  it('wires practice types with localized names only', () => {
    render(<PracticeTypePage />)

    expect(screen.getByTestId('reference-page').textContent).toBe('practice-types')

    const fields = lastProps().fields as CapturedField[]
    expect(fields.map((field) => field.name)).toEqual(['code', 'name_ru', 'name_kk', 'name_en'])

    const schema = lastProps().schema as z.ZodType
    expect(schema.safeParse({ code: 'study', name_ru: 'Учебная' }).success).toBe(true)
    expect(schema.safeParse({ code: 'Bad Code', name_ru: 'Учебная' }).success).toBe(false)

    const emptied = schema.safeParse({
      code: 'study',
      name_ru: 'Учебная',
      name_kk: '',
      name_en: '',
    })
    expect(emptied.success).toBe(true)

    if (emptied.success) {
      const values = emptied.data as { name_kk: string | null; name_en: string | null }
      expect(values.name_kk).toBeNull()
      expect(values.name_en).toBeNull()
    }
  })

  it('hides write actions for a read-only role', () => {
    mocks.permissions = ['reference.view']

    render(<AcademicYearPage />)
    expect(lastProps().canWrite).toBe(false)

    render(<PracticeTypePage />)
    expect(lastProps().canWrite).toBe(false)
  })
})
