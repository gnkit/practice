import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryItem, DiaryReviewerItem } from '../api/ordersApi'
import { ReviewerRow, ReviewersSection } from './DiaryPage'

const mocks = vi.hoisted(() => ({
  add: vi.fn(),
  remove: vi.fn(),
  updateAssignment: vi.fn(),
  updateGrade: vi.fn(),
  regrade: vi.fn(),
  publish: vi.fn(),
  lookup: vi.fn(),
  invite: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, full_name: 'Студент' } }),
}))

vi.mock('./DiaryReviewerSelect', () => ({
  DiaryReviewerSelect: ({
    id,
    label,
    value,
    onChange,
  }: {
    id: string
    label: string
    value: string
    onChange: (value: string) => void
  }) => (
    <div>
      <label htmlFor={id}>{label}</label>
      <select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">Выберите</option>
        <option value="2">Внешний Оценивающий</option>
      </select>
    </div>
  ),
}))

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
        <option value="3">Новый Тьютор</option>
      </select>
    </div>
  ),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useAddDiaryReviewer: () => ({ mutateAsync: mocks.add, isPending: false }),
    useDeleteDiaryReviewer: () => ({ mutateAsync: mocks.remove, isPending: false }),
    useUpdateResource: () => ({
      mutateAsync: mocks.updateAssignment,
      isPending: false,
    }),
    useUpdateReviewerGrade: () => ({ mutateAsync: mocks.updateGrade, isPending: false }),
    useRegradeReviewer: () => ({ mutateAsync: mocks.regrade, isPending: false }),
    usePublishDiary: () => ({ mutateAsync: mocks.publish, isPending: false }),
    useLookupReviewer: () => ({ mutateAsync: mocks.lookup, isPending: false }),
    useInviteReviewerByIin: () => ({ mutateAsync: mocks.invite, isPending: false }),
  }
})

function tutorReviewer(overrides: Partial<DiaryReviewerItem> = {}): DiaryReviewerItem {
  return {
    id: 11,
    role: 'tutor',
    role_label: 'Руководитель',
    grade: 80,
    can_grade: false,
    can_regrade: false,
    user: { id: 3, full_name: 'Пётр Тьюторов', iin: '990000000002' },
    ...overrides,
  }
}

function externalReviewer(overrides: Partial<DiaryReviewerItem> = {}): DiaryReviewerItem {
  return {
    id: 21,
    role: 'external',
    role_label: 'Внешний оценивающий',
    grade: null,
    can_grade: false,
    can_regrade: false,
    user: { id: 2, full_name: 'Внешний Оценивающий', iin: null },
    ...overrides,
  }
}

function diary(overrides: Partial<DiaryItem> = {}): DiaryItem {
  return {
    id: 7,
    starts_on: '2026-01-05',
    ends_on: '2026-01-18',
    final_grade: null,
    final_grade_pending: false,
    pending_reviewers: [],
    pending_reviewers_count: 0,
    status: 'in_progress',
    assignment: {
      id: 10,
      order: { id: 1, number: 'DEMO-1' },
      student: { id: 100, full_name: 'Иван Студентов', iin: '990000000001' },
      institution: { id: 1, name: 'Организация' },
      tutor: { id: 3, full_name: 'Пётр Тьюторов', iin: '990000000002' },
    },
    weeks: [],
    reviewers: [tutorReviewer()],
    school_characteristic_file: null,
    can_manage_school_characteristic: false,
    all_weeks_checked: true,
    is_period_locked: false,
    can_manage: true,
    can_update_dates: true,
    can_extend_submission: false,
    can_correct_period: false,
    can_manage_reviewers: true,
    can_correct_reviewers: false,
    can_change_tutor: true,
    can_invite_reviewer: false,
    can_publish: false,
    publish_blockers: [],
    created_at: null,
    ...overrides,
  }
}

describe('Diary reviewer composition UI', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('changes the tutor through the assignment instead of deleting the tutor row', async () => {
    mocks.updateAssignment.mockResolvedValue({})

    render(<ReviewersSection diary={diary()} />)

    expect(screen.queryByRole('button', { name: 'Удалить' })).not.toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Сменить руководителя' }))

    expect(
      screen.getByRole('heading', { name: 'Сменить руководителя практики' }),
    ).toBeInTheDocument()

    const dialog = screen.getByRole('dialog')

    fireEvent.change(within(dialog).getByLabelText('Тьютор'), { target: { value: '3' } })
    fireEvent.click(
      within(dialog).getByRole('button', { name: 'Сменить руководителя' }),
    )

    await waitFor(() =>
      expect(mocks.updateAssignment).toHaveBeenCalledWith({
        id: 10,
        payload: { tutor_id: 3 },
      }),
    )
  })

  it('requires a reason and confirmation to change the tutor after publication', async () => {
    mocks.updateAssignment.mockResolvedValue({})
    const published = diary({
      final_grade: 85,
      reviewers: [tutorReviewer(), externalReviewer({ grade: 70 })],
      can_manage_reviewers: false,
      can_correct_reviewers: true,
      can_change_tutor: true,
    })

    render(<ReviewersSection diary={published} />)

    fireEvent.click(screen.getByRole('button', { name: 'Сменить руководителя' }))

    const dialog = screen.getByRole('dialog')

    fireEvent.change(within(dialog).getByLabelText('Тьютор'), { target: { value: '3' } })
    fireEvent.click(
      within(dialog).getByRole('button', { name: 'Сменить руководителя' }),
    )

    expect(mocks.updateAssignment).not.toHaveBeenCalled()
    expect(
      await within(dialog).findByText('Укажите причину: минимум 5 символов.'),
    ).toBeInTheDocument()

    fireEvent.change(within(dialog).getByLabelText('Причина изменения состава'), {
      target: { value: 'Смена руководителя по приказу' },
    })
    fireEvent.click(
      within(dialog).getByRole('checkbox', { name: /Подтверждаю изменение состава/ }),
    )
    fireEvent.click(
      within(dialog).getByRole('button', { name: 'Сменить руководителя' }),
    )

    await waitFor(() =>
      expect(mocks.updateAssignment).toHaveBeenCalledWith({
        id: 10,
        payload: {
          tutor_id: 3,
          reason: 'Смена руководителя по приказу',
          confirm: true,
        },
      }),
    )
  })

  it('uses pending_reviewers_count instead of rendering reviewer names', () => {
    const published = diary({
      final_grade: 85,
      final_grade_pending: true,
      pending_reviewers: [
        { id: 22, user: { id: 4, full_name: 'Новый Оценивающий' } },
        { id: 23, user: { id: 5, full_name: 'Второй Оценивающий' } },
      ],
      pending_reviewers_count: 2,
      reviewers: [tutorReviewer(), externalReviewer({ grade: 70 })],
      can_manage_reviewers: false,
      can_correct_reviewers: false,
    })

    render(<ReviewersSection diary={published} />)

    expect(
      screen.getByText('Итог будет пересчитан после оценки новых оценивающих: 2.'),
    ).toBeInTheDocument()
    expect(screen.queryByText('Новый Оценивающий')).not.toBeInTheDocument()
    expect(screen.queryByText('Второй Оценивающий')).not.toBeInTheDocument()
  })

  it('requires a reason and confirmation to remove a reviewer after publication', async () => {
    mocks.remove.mockResolvedValue({})
    const published = diary({
      final_grade: 85,
      final_grade_pending: true,
      pending_reviewers: [{ id: 22, user: { id: 4, full_name: 'Новый Оценивающий' } }],
      pending_reviewers_count: 1,
      reviewers: [tutorReviewer(), externalReviewer({ grade: 70 })],
      can_manage_reviewers: false,
      can_correct_reviewers: true,
    })

    render(<ReviewersSection diary={published} />)

    expect(
      screen.getByText('Итог будет пересчитан после оценки новых оценивающих: 1.'),
    ).toBeInTheDocument()

    fireEvent.click(screen.getAllByRole('button', { name: 'Удалить' })[0])

    const dialog = screen.getByRole('dialog')

    fireEvent.click(within(dialog).getByRole('button', { name: 'Удалить' }))

    expect(mocks.remove).not.toHaveBeenCalled()
    expect(
      await within(dialog).findByText('Укажите причину: минимум 5 символов.'),
    ).toBeInTheDocument()

    fireEvent.change(within(dialog).getByLabelText('Причина изменения состава'), {
      target: { value: 'Ошибочно добавленный оценивающий' },
    })
    fireEvent.click(
      within(dialog).getByRole('checkbox', { name: /Подтверждаю изменение состава/ }),
    )
    fireEvent.click(within(dialog).getByRole('button', { name: 'Удалить' }))

    await waitFor(() =>
      expect(mocks.remove).toHaveBeenCalledWith({
        reviewerId: 21,
        payload: {
          reason: 'Ошибочно добавленный оценивающий',
          confirm: true,
        },
      }),
    )
  })

  it('requires a reason and confirmation to add a reviewer after publication', async () => {
    mocks.add.mockResolvedValue({})
    const published = diary({
      final_grade: 85,
      reviewers: [tutorReviewer(), externalReviewer({ grade: 70 })],
      can_manage_reviewers: false,
      can_correct_reviewers: true,
    })

    render(<ReviewersSection diary={published} />)

    fireEvent.click(screen.getByRole('button', { name: 'Добавить оценивающего' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Пользователь'), {
      target: { value: '2' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Добавить' }))

    expect(mocks.add).not.toHaveBeenCalled()
    expect(
      await within(dialog).findByText('Укажите причину: минимум 5 символов.'),
    ).toBeInTheDocument()

    fireEvent.change(within(dialog).getByLabelText('Причина изменения состава'), {
      target: { value: 'Позднее добавление представителя школы' },
    })
    fireEvent.click(
      within(dialog).getByRole('checkbox', { name: /Подтверждаю изменение состава/ }),
    )
    fireEvent.click(within(dialog).getByRole('button', { name: 'Добавить' }))

    await waitFor(() =>
      expect(mocks.add).toHaveBeenCalledWith({
        diaryId: 7,
        payload: {
          user_id: 2,
          reason: 'Позднее добавление представителя школы',
          confirm: true,
        },
      }),
    )
  })

  it('shows an enabled grade input for a new reviewer after publication', async () => {
    mocks.updateGrade.mockResolvedValue({})

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={externalReviewer({ can_grade: true })}
            canManage={false}
            allWeeksChecked
            isPublished
          />
        </tbody>
      </table>,
    )

    const input = screen.getByRole('spinbutton', { name: 'Оценка' })

    expect(input).not.toBeDisabled()

    fireEvent.change(input, { target: { value: '70' } })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() =>
      expect(mocks.updateGrade).toHaveBeenCalledWith({ reviewerId: 21, grade: 70 }),
    )
  })

  it('sends null when the grade field is left empty', async () => {
    mocks.updateGrade.mockResolvedValue({})

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={externalReviewer({ can_grade: true, grade: null })}
            canManage={false}
            allWeeksChecked
            isPublished
          />
        </tbody>
      </table>,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() =>
      expect(mocks.updateGrade).toHaveBeenCalledWith({ reviewerId: 21, grade: null }),
    )
  })

  it('rejects a grade above 100 before calling the API', async () => {
    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={externalReviewer({ can_grade: true, grade: null })}
            canManage={false}
            allWeeksChecked
            isPublished
          />
        </tbody>
      </table>,
    )

    fireEvent.change(screen.getByRole('spinbutton', { name: 'Оценка' }), {
      target: { value: '101' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    expect(
      await screen.findByText('Оценка — целое число от 0 до 100.'),
    ).toBeInTheDocument()
    expect(mocks.updateGrade).not.toHaveBeenCalled()
  })

  it('requires a reason for a regrade and sends the grade/reason', async () => {
    mocks.regrade.mockResolvedValue({})

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={externalReviewer({ grade: 70, can_grade: true, can_regrade: true })}
            canManage={false}
            allWeeksChecked
            isPublished
          />
        </tbody>
      </table>,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Переоценить' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Оценка'), {
      target: { value: '90' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Переоценить' }))

    expect(
      await within(dialog).findByText('Укажите причину переоценки (минимум 5 символов).'),
    ).toBeInTheDocument()
    expect(mocks.regrade).not.toHaveBeenCalled()

    fireEvent.change(within(dialog).getByLabelText('Причина'), {
      target: { value: 'Исправление оценки по апелляции' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Переоценить' }))

    await waitFor(() =>
      expect(mocks.regrade).toHaveBeenCalledWith({
        reviewerId: 21,
        payload: { grade: 90, reason: 'Исправление оценки по апелляции' },
      }),
    )
  })

  it('adds an existing reviewer found by IIN', async () => {
    mocks.lookup.mockResolvedValue({
      found: true,
      can_add: true,
      already_reviewer: false,
      user: {
        id: 2,
        full_name: 'Внешний Оценивающий',
        role: 'external',
        role_label: 'Внешний оценивающий',
      },
    })
    mocks.invite.mockResolvedValue({ delivery: 'code', reviewer: externalReviewer() })

    render(<ReviewersSection diary={diary({ can_invite_reviewer: true })} />)

    fireEvent.click(screen.getByRole('button', { name: 'Пригласить оценивающего' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('ИИН'), {
      target: { value: '990000000007' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Найти' }))

    expect(await within(dialog).findByText('Внешний Оценивающий')).toBeInTheDocument()
    fireEvent.click(within(dialog).getByRole('button', { name: 'Добавить' }))

    await waitFor(() =>
      expect(mocks.invite).toHaveBeenCalledWith({
        diaryId: 7,
        payload: { iin: '990000000007' },
      }),
    )
  })

  it('creates a missing reviewer with the invitation payload', async () => {
    mocks.lookup.mockResolvedValue({ found: false })
    mocks.invite.mockResolvedValue({ delivery: 'email', reviewer: externalReviewer() })

    render(<ReviewersSection diary={diary({ can_invite_reviewer: true })} />)

    fireEvent.click(screen.getByRole('button', { name: 'Пригласить оценивающего' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('ИИН'), {
      target: { value: '990000000008' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Найти' }))

    expect(await within(dialog).findByText('Пользователь не найден. Заполните данные преподавателя.')).toBeInTheDocument()

    fireEvent.change(within(dialog).getByLabelText('Фамилия'), {
      target: { value: 'Иванов' },
    })
    fireEvent.change(within(dialog).getByLabelText('Имя'), {
      target: { value: 'Иван' },
    })
    fireEvent.change(within(dialog).getByLabelText('Email'), {
      target: { value: 'ivan@example.kz' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Создать и пригласить' }))

    await waitFor(() =>
      expect(mocks.invite).toHaveBeenCalledWith({
        diaryId: 7,
        payload: {
          iin: '990000000008',
          role: 'external_reviewer',
          email: 'ivan@example.kz',
          last_name: 'Иванов',
          first_name: 'Иван',
          middle_name: '',
        },
      }),
    )
  })

  it('drops a previous lookup when the IIN changes', async () => {
    mocks.lookup.mockResolvedValue({
      found: true,
      can_add: true,
      already_reviewer: false,
      user: {
        id: 2,
        full_name: 'Внешний Оценивающий',
        role: 'external',
        role_label: 'Внешний оценивающий',
      },
    })

    render(<ReviewersSection diary={diary({ can_invite_reviewer: true })} />)

    fireEvent.click(screen.getByRole('button', { name: 'Пригласить оценивающего' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('ИИН'), {
      target: { value: '990000000007' },
    })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Найти' }))

    expect(await within(dialog).findByText('Внешний Оценивающий')).toBeInTheDocument()

    fireEvent.change(within(dialog).getByLabelText('ИИН'), {
      target: { value: '990000000009' },
    })

    expect(within(dialog).queryByText('Внешний Оценивающий')).not.toBeInTheDocument()
  })

  it('maps add-reviewer server errors to the reason field', async () => {
    mocks.add.mockRejectedValue(
      new ApiError('Проверьте поля', 422, undefined, {
        reason: ['Причина отклонена сервером.'],
      }),
    )
    const published = diary({
      final_grade: 85,
      reviewers: [tutorReviewer(), externalReviewer({ grade: 70 })],
      can_manage_reviewers: false,
      can_correct_reviewers: true,
    })

    render(<ReviewersSection diary={published} />)

    fireEvent.click(screen.getByRole('button', { name: 'Добавить оценивающего' }))

    const dialog = screen.getByRole('dialog')
    fireEvent.change(within(dialog).getByLabelText('Пользователь'), {
      target: { value: '2' },
    })
    fireEvent.change(within(dialog).getByLabelText('Причина изменения состава'), {
      target: { value: 'Позднее добавление' },
    })
    fireEvent.click(
      within(dialog).getByRole('checkbox', { name: /Подтверждаю изменение состава/ }),
    )
    fireEvent.click(within(dialog).getByRole('button', { name: 'Добавить' }))

    expect(await within(dialog).findByText('Причина отклонена сервером.')).toBeInTheDocument()
  })

  it('maps grade server errors to the grade field', async () => {
    mocks.updateGrade.mockRejectedValue(
      new ApiError('Проверьте поля', 422, undefined, {
        grade: ['Оценка отклонена сервером.'],
      }),
    )

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={externalReviewer({ can_grade: true, grade: null })}
            canManage={false}
            allWeeksChecked
            isPublished
          />
        </tbody>
      </table>,
    )

    fireEvent.change(screen.getByRole('spinbutton', { name: 'Оценка' }), {
      target: { value: '70' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    expect(await screen.findByText('Оценка отклонена сервером.')).toBeInTheDocument()
  })
})
