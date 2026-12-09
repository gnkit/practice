import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type * as OrdersModule from '../model/useOrders'
import { CreateAssignmentDialog } from './CreateAssignmentDialog'

const mocks = vi.hoisted(() => ({
  create: vi.fn(),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useCreateResource: () => ({ mutateAsync: mocks.create, isPending: false }),
    useOrderDetails: () => ({
      order: {
        id: 1,
        number: 'DEMO-1',
        periods: [],
        has_document: false,
        assignments_count: 0,
        can_delete: false,
        created_at: null,
      },
      isLoading: false,
      error: null,
    }),
  }
})

vi.mock('@/shared/ui/RemoteSelect', () => ({
  RemoteSelect: ({
    id,
    label,
    value,
    onChange,
    placeholder,
  }: {
    id: string
    label: string
    value: string
    onChange: (value: string) => void
    placeholder: string
  }) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select
        id={id}
        value={value}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">{placeholder}</option>
        <option value="1">Вариант 1</option>
      </select>
    </div>
  ),
}))

vi.mock('./StudentPicker', () => ({
  StudentPicker: ({ onChange }: { onChange: (ids: number[]) => void }) => (
    <button type="button" onClick={() => onChange([5])}>
      Выбрать студента
    </button>
  ),
}))

function navigateToMonth(iso: string) {
  const targetMonth = iso.slice(0, 7)

  for (let attempt = 0; attempt < 24; attempt += 1) {
    const current = document
      .querySelector('[data-calendar-month]')
      ?.getAttribute('data-calendar-month')

    if (current === undefined || current === null || current === targetMonth) {
      return
    }

    fireEvent.click(
      screen.getByRole('button', {
        name: current < targetMonth ? 'Следующий месяц' : 'Предыдущий месяц',
      }),
    )
  }
}

function pickDay(label: string, iso: string) {
  fireEvent.click(screen.getByLabelText(label))
  navigateToMonth(iso)
  fireEvent.click(document.querySelector(`[data-date="${iso}"]`)!)
}

function fillForm() {
  fireEvent.change(screen.getByLabelText('Приказ'), { target: { value: '1' } })
  pickDay('С', '2026-01-19')
  pickDay('По', '2026-02-01')
  fireEvent.change(screen.getByLabelText('Организация'), {
    target: { value: '1' },
  })
  fireEvent.change(screen.getByLabelText('Тьютор'), { target: { value: '1' } })
  fireEvent.click(screen.getByRole('button', { name: 'Выбрать студента' }))
}

function overlapError(): ApiError {
  return new ApiError('Есть пересечения', 409, 'overlaps_require_confirmation', undefined, {
    message: 'Есть пересечения',
    code: 'overlaps_require_confirmation',
    warnings: [
      {
        student_id: 5,
        student: { id: 5, full_name: 'Иван Студентов', iin: '990000000007' },
        status: 'warning',
        weeks: 2,
        reason: 'overlap_other_institution',
      },
    ],
  })
}

describe('CreateAssignmentDialog dates', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.create.mockResolvedValue({})
  })

  it('submits ISO dates selected in DateField', async () => {
    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    await waitFor(() =>
      expect(mocks.create).toHaveBeenCalledWith({
        order_id: 1,
        institution_id: 1,
        tutor_id: 1,
        student_id: 5,
        starts_on: '2026-01-19',
        ends_on: '2026-02-01',
      }),
    )
  })

  it('shows overlap warnings and resends with confirm_overlaps', async () => {
    mocks.create.mockRejectedValueOnce(overlapError()).mockResolvedValueOnce({})

    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    expect(await screen.findByText('Пересечения по датам')).toBeInTheDocument()
    expect(screen.getByText(/Иван Студентов/)).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Создать несмотря на пересечения' }))

    await waitFor(() =>
      expect(mocks.create).toHaveBeenLastCalledWith({
        order_id: 1,
        institution_id: 1,
        tutor_id: 1,
        student_id: 5,
        starts_on: '2026-01-19',
        ends_on: '2026-02-01',
        confirm_overlaps: true,
      }),
    )
  })

  it('falls back to the server error when a 409 has no warnings', async () => {
    mocks.create.mockRejectedValueOnce(
      new ApiError('Подтвердите создание', 409, 'overlaps_require_confirmation', undefined, {
        message: 'Подтвердите создание',
        code: 'overlaps_require_confirmation',
      }),
    )

    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    expect(await screen.findByText('Подтвердите создание')).toBeInTheDocument()
    expect(screen.queryByText('Пересечения по датам')).not.toBeInTheDocument()
  })

  it('clears the overlap warning when the form changes', async () => {
    mocks.create.mockRejectedValueOnce(overlapError())

    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    expect(await screen.findByText('Пересечения по датам')).toBeInTheDocument()

    pickDay('С', '2026-01-20')

    expect(screen.queryByText('Пересечения по датам')).not.toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Создать назначение' }),
    ).toBeInTheDocument()
  })

  it('clears the warning when the confirm request fails for another reason', async () => {
    mocks.create
      .mockRejectedValueOnce(overlapError())
      .mockRejectedValueOnce(new ApiError('Организация уже занята', 422))

    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    expect(await screen.findByText('Пересечения по датам')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Создать несмотря на пересечения' }))

    expect(await screen.findByText('Организация уже занята')).toBeInTheDocument()
    expect(screen.queryByText('Пересечения по датам')).not.toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Создать назначение' }),
    ).toBeInTheDocument()
  })

  it('shows a same-institution 422 inline', async () => {
    mocks.create.mockRejectedValueOnce(
      new ApiError('У студента уже есть дневник в этой организации', 422, 'overlap_same_institution'),
    )

    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    expect(
      await screen.findByText('У студента уже есть дневник в этой организации'),
    ).toBeInTheDocument()
  })

  it('maps server field errors to the matching field', async () => {
    mocks.create.mockRejectedValueOnce(
      new ApiError('Проверьте поля', 422, undefined, {
        starts_on: ['Дата начала обязательна.'],
      }),
    )

    render(<CreateAssignmentDialog open onOpenChange={vi.fn()} />)

    fillForm()
    fireEvent.click(screen.getByRole('button', { name: 'Создать назначение' }))

    expect(await screen.findByText('Дата начала обязательна.')).toBeInTheDocument()
  })
})
