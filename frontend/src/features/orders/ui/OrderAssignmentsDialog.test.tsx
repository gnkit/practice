import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type * as OrdersModule from '../model/useOrders'
import { OrderAssignmentsDialog } from './OrderAssignmentsDialog'

const mocks = vi.hoisted(() => ({
  preview: vi.fn(),
  create: vi.fn(),
  onOpenChange: vi.fn(),
  onDone: vi.fn(),
}))

let orderStatus: 'draft' | 'signed' = 'signed'

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useOrderDetails: () => ({
      order: {
        id: 1,
        status: orderStatus,
        sections: [],
      },
      isLoading: false,
      error: null,
    }),
    useOrderAssignmentPreview: () => ({
      mutateAsync: mocks.preview,
      isPending: false,
    }),
    useCreateOrderAssignments: () => ({
      mutateAsync: mocks.create,
      isPending: false,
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
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
        <option value="10">Организация 10</option>
      </select>
    </div>
  ),
}))

vi.mock('@/features/users/ui/UserSelect', () => ({
  UserSelect: ({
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
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{placeholder}</option>
        <option value="7">Тьютор 7</option>
      </select>
    </div>
  ),
}))

const preview = {
  students: [
    {
      student_id: 5,
      student: { id: 5, full_name: 'Иван Студентов', iin: '990000000001' },
      status: 'create' as const,
      weeks: 2,
      reason: null,
      institution_id: 10,
      tutor_id: 7,
      starts_on: '2026-01-19',
      ends_on: '2026-02-01',
      place_label: 'Тараз, №5',
      supervisor_label: 'Кудебаева З.Н.',
    },
    {
      student_id: 6,
      student: { id: 6, full_name: 'Пётр Студентов', iin: '990000000002' },
      status: 'skip' as const,
      weeks: 2,
      reason: 'institution_missing',
      institution_id: null,
      tutor_id: 7,
      starts_on: '2026-01-19',
      ends_on: '2026-02-01',
      place_label: 'Шымкент, №1',
      supervisor_label: 'Иванов И.И.',
    },
  ],
  summary: { create: 1, skip: 1, warning: 0, weeks: 2 },
}

function renderDialog() {
  render(
    <OrderAssignmentsDialog
      open
      orderId={1}
      sectionId={3}
      onOpenChange={mocks.onOpenChange}
      onDone={mocks.onDone}
    />,
  )
}

describe('OrderAssignmentsDialog', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    orderStatus = 'signed'
    mocks.preview.mockResolvedValue(preview)
    mocks.create.mockResolvedValue({
      created: [{ assignment_id: 1, diary_id: 1 }],
      skipped: [],
      warnings: [],
      remaining: 0,
      summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 0 },
    })
  })

  it('renders preview statuses, snapshots and skip reasons', async () => {
    renderDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))

    await waitFor(() =>
      expect(mocks.preview).toHaveBeenCalledWith({
        orderId: 1,
        payload: {
          section_id: 3,
          group_id: undefined,
        },
      }),
    )

    expect(await screen.findByText('Иван Студентов')).toBeInTheDocument()
    expect(screen.getByText('Пётр Студентов')).toBeInTheDocument()
    expect(screen.getByText('Шымкент, №1')).toBeInTheDocument()
    expect(screen.getByText('не указана организация')).toBeInTheDocument()
  })

  it('has no fallback institution or tutor selects (spec 123)', async () => {
    renderDialog()

    expect(screen.queryByLabelText('Организация по умолчанию')).not.toBeInTheDocument()
    expect(screen.queryByLabelText('Тьютор по умолчанию')).not.toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))

    await waitFor(() =>
      expect(mocks.preview).toHaveBeenCalledWith({
        orderId: 1,
        payload: { section_id: 3, group_id: undefined },
      }),
    )
  })

  it('applies and closes on success', async () => {
    renderDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))
    await screen.findByText('Иван Студентов')

    fireEvent.click(screen.getByRole('button', { name: 'Создать назначения и дневники' }))

    await waitFor(() => expect(mocks.create).toHaveBeenCalled())
    expect(mocks.onDone).toHaveBeenCalled()
    expect(mocks.onOpenChange).toHaveBeenCalledWith(false)
  })

  it('keeps the dialog open and refreshes the preview when rows are skipped', async () => {
    mocks.create.mockResolvedValue({
      created: [],
      skipped: [{ student_id: 6, reason: 'institution_missing' }],
      warnings: [],
      remaining: 0,
      summary: { create: 0, skip: 1, warning: 0, weeks: 2, remaining: 0 },
    })

    renderDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))
    await screen.findByText('Иван Студентов')

    fireEvent.click(screen.getByRole('button', { name: 'Создать назначения и дневники' }))

    await waitFor(() => expect(mocks.create).toHaveBeenCalled())
    expect(mocks.onOpenChange).not.toHaveBeenCalledWith(false)
    expect(await screen.findByText('Пропущено строк: 1.')).toBeInTheDocument()
    await waitFor(() => expect(mocks.preview).toHaveBeenCalledTimes(2))
  })

  it('shows partial progress and a retry action when the loop fails mid-way', async () => {
    const failure = new ApiError('network down', 0) as ApiError & { partialResult?: unknown }
    failure.partialResult = {
      created: [{ assignment_id: 1, diary_id: 1 }],
      skipped: [],
      warnings: [],
      remaining: 4,
      summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 4 },
    }
    mocks.create.mockRejectedValue(failure)

    renderDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))
    await screen.findByText('Иван Студентов')

    fireEvent.click(screen.getByRole('button', { name: 'Создать назначения и дневники' }))

    expect(await screen.findByText('Создано назначений: 1. Осталось: 4.')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Повторить' }))

    await waitFor(() => expect(mocks.create).toHaveBeenCalledTimes(2))
    expect(
      (mocks.create.mock.calls[1]?.[0] as { previous?: unknown } | undefined)?.previous,
    ).toBeTruthy()
  })

  it('keeps a draft order non-applicable', async () => {
    orderStatus = 'draft'
    renderDialog()

    expect(screen.getByText(/Приказ ещё не подписан/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Проверить' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Создать назначения и дневники' })).toBeDisabled()
  })
})
