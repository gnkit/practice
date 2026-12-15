import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type * as OrdersModule from '../model/useOrders'
import { BulkAssignmentUpdateDialog } from './BulkAssignmentUpdateDialog'

const mocks = vi.hoisted(() => ({
  preview: vi.fn(),
  apply: vi.fn(),
  onOpenChange: vi.fn(),
  onDone: vi.fn(),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useBulkAssignmentUpdatePreview: () => ({
      mutateAsync: mocks.preview,
      isPending: false,
    }),
    useBulkAssignmentUpdate: () => ({
      mutateAsync: mocks.apply,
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

function row(id: number, status: 'ready' | 'skipped' | 'updated', code: string | null) {
  return {
    id,
    student_id: 100 + id,
    student_name: `Студент ${id}`,
    order_id: 1,
    order_number: 'DEMO-1',
    institution_id: 1,
    tutor_id: 2,
    starts_on: '2026-01-19',
    ends_on: '2026-02-01',
    published: false,
    status,
    code,
    message: null,
  }
}

function renderDialog(ids: number[] = [1, 2]) {
  render(
    <BulkAssignmentUpdateDialog
      open
      ids={ids}
      onOpenChange={mocks.onOpenChange}
      onDone={mocks.onDone}
    />,
  )
}

describe('BulkAssignmentUpdateDialog', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    mocks.preview.mockResolvedValue({
      assignments: [row(1, 'ready', null), row(2, 'skipped', 'published_locked')],
      summary: { ready: 1, skipped: 1 },
    })
    mocks.apply.mockResolvedValue({
      updated: [row(1, 'updated', null)],
      skipped: [row(2, 'skipped', 'published_locked')],
      summary: { updated: 1, skipped: 1 },
    })
  })

  it('requires a target field', async () => {
    renderDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))

    expect(await screen.findByText('Выберите организацию и/или тьютора.')).toBeInTheDocument()
    expect(mocks.preview).not.toHaveBeenCalled()
  })

  it('previews per-row readiness and skip codes', async () => {
    renderDialog()

    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))

    await waitFor(() =>
      expect(mocks.preview).toHaveBeenCalledWith({
        ids: [1, 2],
        institution_id: 10,
        tutor_id: undefined,
        reason: undefined,
        confirm: false,
      }),
    )

    expect(await screen.findByText('Студент 1')).toBeInTheDocument()
    expect(screen.getByText('итог опубликован, изменение недоступно')).toBeInTheDocument()
  })

  it('applies and closes when nothing is skipped', async () => {
    mocks.apply.mockResolvedValue({
      updated: [row(1, 'updated', null), row(2, 'updated', null)],
      skipped: [],
      summary: { updated: 2, skipped: 0 },
    })

    renderDialog()

    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))
    await screen.findByText('Студент 1')

    fireEvent.click(screen.getByRole('button', { name: 'Применить' }))

    await waitFor(() => expect(mocks.apply).toHaveBeenCalled())
    expect(mocks.onDone).toHaveBeenCalled()
    expect(mocks.onOpenChange).toHaveBeenCalledWith(false)
  })

  it('keeps the dialog open and shows skipped rows on a partial result', async () => {
    renderDialog()

    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))
    await screen.findByText('Студент 1')

    fireEvent.click(screen.getByRole('button', { name: 'Применить' }))

    await waitFor(() => expect(mocks.apply).toHaveBeenCalled())
    expect(mocks.onOpenChange).not.toHaveBeenCalledWith(false)
    expect(await screen.findByText('итог опубликован, изменение недоступно')).toBeInTheDocument()
    expect(await screen.findByText('обновлено')).toBeInTheDocument()
  })

  it('chunks a large selection into server-sized requests', async () => {
    mocks.preview.mockImplementation(async ({ ids }: { ids: number[] }) => ({
      assignments: [],
      summary: { ready: ids.length, skipped: 0 },
    }))

    renderDialog(Array.from({ length: 501 }, (_, index) => index + 1))

    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))

    await waitFor(() => expect(mocks.preview).toHaveBeenCalledTimes(2))

    const sizes = mocks.preview.mock.calls.map(
      ([payload]) => (payload as { ids: number[] }).ids.length,
    )

    expect(sizes).toEqual([500, 1])
    expect(await screen.findByText('К применению: 501 · пропущено: 0')).toBeInTheDocument()
  })

  it('resumes a chunked apply without repeating finished chunks', async () => {
    mocks.preview.mockImplementation(async ({ ids }: { ids: number[] }) => ({
      assignments: ids.map((id) => row(id, 'ready', null)),
      summary: { ready: ids.length, skipped: 0 },
    }))

    let applyCalls = 0

    mocks.apply.mockImplementation(async ({ ids }: { ids: number[] }) => {
      applyCalls += 1

      if (applyCalls === 2) {
        throw new Error('network down')
      }

      return {
        updated: ids.map((id) => row(id, 'updated', null)),
        skipped: [],
        summary: { updated: ids.length, skipped: 0 },
      }
    })

    renderDialog(Array.from({ length: 501 }, (_, index) => index + 1))

    fireEvent.change(screen.getByLabelText('Организация'), { target: { value: '10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Проверить' }))
    await waitFor(() => expect(mocks.preview).toHaveBeenCalledTimes(2))

    fireEvent.click(screen.getByRole('button', { name: 'Применить' }))
    await waitFor(() => expect(mocks.apply).toHaveBeenCalledTimes(2))
    expect(await screen.findByText('network down')).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Продолжить' }))
    await waitFor(() => expect(mocks.apply).toHaveBeenCalledTimes(3))
    await waitFor(() => expect(mocks.onOpenChange).toHaveBeenCalledWith(false))
  })
})
