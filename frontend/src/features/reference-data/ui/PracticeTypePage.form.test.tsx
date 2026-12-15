import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { PracticeTypePage } from './PracticeTypePage'

const mocks = vi.hoisted(() => ({
  create: vi.fn(),
  update: vi.fn(),
  remove: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { permissions: ['reference.view', 'reference.manage'] } }),
}))

vi.mock('../model/useReference', () => ({
  referenceKeys: (resource: string) => ['reference', resource],
  useReferenceList: () => ({
    rows: [],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
    isLoading: false,
    error: null,
    refetch: vi.fn(),
  }),
  useCreateReference: () => ({ mutateAsync: mocks.create }),
  useUpdateReference: () => ({ mutateAsync: mocks.update }),
  useDeleteReference: () => ({ mutateAsync: mocks.remove, isPending: false }),
}))

function openCreateDialog() {
  render(
    <MemoryRouter>
      <PracticeTypePage />
    </MemoryRouter>,
  )
  fireEvent.click(screen.getByRole('button', { name: 'Добавить вид практики' }))
  fireEvent.change(screen.getByLabelText('Код'), { target: { value: 'study' } })
  fireEvent.change(screen.getByLabelText('Название (ru)'), { target: { value: 'Учебная' } })
}

describe('practice type form', () => {
  beforeEach(() => {
    mocks.create.mockReset()
    mocks.update.mockReset()
    mocks.remove.mockReset()
  })

  it('submits the payload with cleared optional names as null', async () => {
    openCreateDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() =>
      expect(mocks.create).toHaveBeenCalledWith({
        code: 'study',
        name_ru: 'Учебная',
        name_kk: null,
        name_en: null,
      }),
    )
  })

  it('shows the server 409 message inside the dialog', async () => {
    mocks.create.mockRejectedValueOnce({
      isAxiosError: true,
      response: { status: 409, data: { message: 'Вид практики используется' } },
    })
    openCreateDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() => expect(screen.getByText('Вид практики используется')).toBeInTheDocument())
  })
})
