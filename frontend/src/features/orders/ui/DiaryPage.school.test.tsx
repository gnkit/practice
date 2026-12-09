import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/lib/api-error'
import type * as OrdersModule from '../model/useOrders'
import type { DiaryItem, DiaryReviewerItem, DiaryWeekItem } from '../api/ordersApi'
import {
  ReviewerRow,
  SchoolCharacteristicSection,
  SchoolConfirmationCell,
  SchoolConfirmationForm,
} from './DiaryPage'

const mocks = vi.hoisted(() => ({
  confirm: vi.fn(),
  upload: vi.fn(),
  removeFile: vi.fn(),
  updateGrade: vi.fn(),
  regrade: vi.fn(),
  removeReviewer: vi.fn(),
}))

vi.mock('@/features/auth/model/useUser', () => ({
  useUser: () => ({ user: { id: 1, full_name: 'Представитель школы' } }),
}))

vi.mock('../model/useOrders', async (importOriginal) => {
  const original = await importOriginal<typeof OrdersModule>()

  return {
    ...original,
    useConfirmSchoolWeek: () => ({ mutateAsync: mocks.confirm, isPending: false }),
    useUploadSchoolCharacteristicFile: () => ({ mutateAsync: mocks.upload, isPending: false }),
    useDeleteSchoolCharacteristicFile: () => ({ mutateAsync: mocks.removeFile, isPending: false }),
    useUpdateReviewerGrade: () => ({ mutateAsync: mocks.updateGrade, isPending: false }),
    useRegradeReviewer: () => ({ mutateAsync: mocks.regrade, isPending: false }),
    useDeleteDiaryReviewer: () => ({ mutateAsync: mocks.removeReviewer, isPending: false }),
  }
})

function week(overrides: Partial<DiaryWeekItem> = {}): DiaryWeekItem {
  return {
    id: 5,
    number: 1,
    starts_on: '2026-01-05',
    ends_on: '2026-01-11',
    status: 'draft',
    student_comment: null,
    reviewer_comment: null,
    is_overdue: false,
    is_open_for_submission: false,
    submission_state: 'closed',
    submission_open_until: null,
    can_review: false,
    can_return: false,
    can_open_submission: false,
    can_close_submission: false,
    school_confirmations: [],
    school_confirmed: false,
    can_confirm_school: false,
    can_remove_school_confirmation: false,
    report: null,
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
    weeks: [],
    reviewers: [],
    school_characteristic_file: null,
    can_manage_school_characteristic: true,
    all_weeks_checked: false,
    is_period_locked: false,
    can_manage: false,
    can_update_dates: false,
    can_extend_submission: false,
    can_correct_period: false,
    can_manage_reviewers: false,
    can_correct_reviewers: false,
    can_change_tutor: false,
    can_invite_reviewer: false,
    can_publish: false,
    publish_blockers: [],
    created_at: null,
    ...overrides,
  }
}

const ownConfirmation = {
  id: 11,
  comment: 'Замечаний нет',
  user: { id: 1, full_name: 'Представитель школы' },
  created_at: '2026-12-03T01:00:00+00:00',
}

describe('SchoolConfirmationCell', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('shows the status and prefers the own confirmation comment', () => {
    render(
      <SchoolConfirmationCell
        week={week({
          school_confirmations: [ownConfirmation],
          school_confirmed: true,
          can_confirm_school: true,
          can_remove_school_confirmation: true,
        })}
        onOpen={vi.fn()}
        onRemove={vi.fn()}
      />,
    )

    expect(screen.getByText('Подтверждено школой')).toBeInTheDocument()
    expect(screen.getByText('Замечаний нет')).toHaveAttribute('title', 'Замечаний нет')
    expect(screen.getByRole('button', { name: 'Изменить подтверждение' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Снять подтверждение' })).toBeInTheDocument()
  })

  it('offers confirmation when the week has no confirmations', () => {
    const onOpen = vi.fn()

    render(
      <SchoolConfirmationCell
        week={week({ can_confirm_school: true })}
        onOpen={onOpen}
        onRemove={vi.fn()}
      />,
    )

    expect(screen.getByText('—')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Подтвердить неделю' }))

    expect(onOpen).toHaveBeenCalled()
  })

  it('hides removal without an own confirmation', () => {
    const other = { ...ownConfirmation, id: 12, user: { id: 2, full_name: 'Другая школа' } }

    render(
      <SchoolConfirmationCell
        week={week({
          school_confirmations: [other],
          school_confirmed: true,
          can_confirm_school: false,
          can_remove_school_confirmation: true,
        })}
        onOpen={vi.fn()}
        onRemove={vi.fn()}
      />,
    )

    expect(screen.getByText('Замечаний нет')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Снять подтверждение' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Изменить подтверждение' })).not.toBeInTheDocument()
  })

  it('falls back to the latest non-empty comment when the own comment is blank', () => {
    const other = {
      ...ownConfirmation,
      id: 12,
      comment: 'Комментарий другой школы',
      user: { id: 2, full_name: 'Другая школа' },
    }

    render(
      <SchoolConfirmationCell
        week={week({
          school_confirmations: [{ ...ownConfirmation, comment: '   ' }, other],
          school_confirmed: true,
          can_remove_school_confirmation: true,
        })}
        onOpen={vi.fn()}
        onRemove={vi.fn()}
      />,
    )

    expect(screen.getByText('Комментарий другой школы')).toBeInTheDocument()
  })

  it('asks the parent to remove an own confirmation', () => {
    const onRemove = vi.fn()

    render(
      <SchoolConfirmationCell
        week={week({
          school_confirmations: [ownConfirmation],
          school_confirmed: true,
          can_remove_school_confirmation: true,
        })}
        onOpen={vi.fn()}
        onRemove={onRemove}
      />,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Снять подтверждение' }))

    expect(onRemove).toHaveBeenCalled()
  })
})

describe('SchoolConfirmationForm', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('prefills the own comment and saves it', async () => {
    mocks.confirm.mockResolvedValue({})
    const onDone = vi.fn()

    render(
      <SchoolConfirmationForm
        week={week({ school_confirmations: [ownConfirmation] })}
        onDone={onDone}
      />,
    )

    const comment = screen.getByLabelText('Комментарий (необязательно)')
    expect(comment).toHaveValue('Замечаний нет')
    expect(comment).toHaveAttribute('maxlength', '500')

    fireEvent.change(comment, { target: { value: 'Замечаний нет, проверено' } })
    fireEvent.click(screen.getByRole('button', { name: 'Сохранить' }))

    await waitFor(() =>
      expect(mocks.confirm).toHaveBeenCalledWith({
        weekId: 5,
        comment: 'Замечаний нет, проверено',
      }),
    )
    expect(onDone).toHaveBeenCalled()
  })

  it('syncs the own comment after a refresh before editing', () => {
    const { rerender } = render(
      <SchoolConfirmationForm
        week={week({ school_confirmations: [ownConfirmation] })}
        onDone={vi.fn()}
      />,
    )

    rerender(
      <SchoolConfirmationForm
        week={week({
          school_confirmations: [{ ...ownConfirmation, comment: 'Обновлено' }],
        })}
        onDone={vi.fn()}
      />,
    )

    expect(screen.getByLabelText('Комментарий (необязательно)')).toHaveValue('Обновлено')
  })

  it('keeps unsaved input after a refresh once editing started', () => {
    const { rerender } = render(
      <SchoolConfirmationForm
        week={week({ school_confirmations: [ownConfirmation] })}
        onDone={vi.fn()}
      />,
    )
    const comment = screen.getByLabelText('Комментарий (необязательно)')

    fireEvent.change(comment, { target: { value: 'Мой несохранённый текст' } })
    rerender(
      <SchoolConfirmationForm
        week={week({
          school_confirmations: [{ ...ownConfirmation, comment: 'Обновлено извне' }],
        })}
        onDone={vi.fn()}
      />,
    )

    expect(comment).toHaveValue('Мой несохранённый текст')
  })

  it('confirms a week with an empty optional comment', async () => {
    mocks.confirm.mockResolvedValue({})

    render(<SchoolConfirmationForm week={week()} onDone={vi.fn()} />)

    fireEvent.click(screen.getByRole('button', { name: 'Подтвердить неделю' }))

    await waitFor(() =>
      expect(mocks.confirm).toHaveBeenCalledWith({ weekId: 5, comment: '' }),
    )
  })

  it('maps a server field error to the comment', async () => {
    mocks.confirm.mockRejectedValue(
      new ApiError('Проверьте поля', 422, undefined, {
        comment: ['Комментарий слишком длинный.'],
      }),
    )

    render(<SchoolConfirmationForm week={week()} onDone={vi.fn()} />)

    fireEvent.change(screen.getByLabelText('Комментарий (необязательно)'), {
      target: { value: 'Текст' },
    })
    fireEvent.click(screen.getByRole('button', { name: 'Подтвердить неделю' }))

    expect(await screen.findByText('Комментарий слишком длинный.')).toBeInTheDocument()
  })
})

describe('SchoolCharacteristicSection', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  const scan = {
    download_url: '/api/v1/diaries/7/school-characteristic/file',
    file_name: 'characteristic.pdf',
  }

  it('shows only an upload action when the scan is missing', () => {
    render(<SchoolCharacteristicSection diary={diary()} />)

    expect(
      screen.getByRole('heading', { name: 'Характеристика школы (подписанный скан)' }),
    ).toBeInTheDocument()
    expect(screen.getByText('Скан не загружен')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Загрузить скан' })).toBeInTheDocument()
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument()
  })

  it('uploads the selected scan with the file-only extension list', async () => {
    mocks.upload.mockResolvedValue({})

    render(<SchoolCharacteristicSection diary={diary()} />)

    const input = screen.getByLabelText('Загрузить скан')

    expect(input).toHaveAttribute('accept', '.pdf,.jpg,.jpeg,.png')

    const selected = new File(['scan'], 'scan.pdf', { type: 'application/pdf' })
    fireEvent.change(input, { target: { files: [selected] } })

    await waitFor(() =>
      expect(mocks.upload).toHaveBeenCalledWith({ diaryId: 7, file: selected }),
    )
  })

  it('offers download, replace and delete when a scan exists', async () => {
    mocks.removeFile.mockResolvedValue({})

    render(
      <SchoolCharacteristicSection diary={diary({ school_characteristic_file: scan })} />,
    )

    expect(
      screen.getByRole('link', { name: 'Скачать скан (characteristic.pdf)' }),
    ).toHaveAttribute('href', '/api/v1/diaries/7/school-characteristic/file')
    expect(screen.getByRole('button', { name: 'Заменить скан' })).toBeInTheDocument()

    fireEvent.click(screen.getByRole('button', { name: 'Удалить скан' }))

    expect(mocks.removeFile).not.toHaveBeenCalled()
    expect(screen.getByRole('dialog')).toHaveTextContent('Удалить файл характеристики?')

    fireEvent.click(
      within(screen.getByRole('dialog')).getByRole('button', { name: 'Удалить' }),
    )

    await waitFor(() => expect(mocks.removeFile).toHaveBeenCalledWith(7))
  })

  it('keeps a published scan downloadable without write actions', () => {
    render(
      <SchoolCharacteristicSection
        diary={diary({
          school_characteristic_file: scan,
          can_manage_school_characteristic: false,
          final_grade: 85,
        })}
      />,
    )

    expect(
      screen.getByRole('link', { name: 'Скачать скан (characteristic.pdf)' }),
    ).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Заменить скан' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Удалить скан' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Загрузить скан' })).not.toBeInTheDocument()
  })
})

describe('ReviewerRow grade gate', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('removes a reviewer only after confirmation', async () => {
    mocks.removeReviewer.mockResolvedValue({})

    const reviewer: DiaryReviewerItem = {
      id: 21,
      role: 'external',
      role_label: 'Внешний оценивающий',
      grade: null,
      can_grade: false,
      can_regrade: false,
      user: { id: 2, full_name: 'Внешний Проверяющий', iin: null },
    }

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={reviewer}
            canManage
            allWeeksChecked={false}
            isPublished={false}
          />
        </tbody>
      </table>,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))

    expect(mocks.removeReviewer).not.toHaveBeenCalled()
    expect(screen.getByRole('dialog')).toHaveTextContent('Удалить проверяющего?')

    fireEvent.click(
      within(screen.getByRole('dialog')).getByRole('button', { name: 'Удалить' }),
    )

    await waitFor(() =>
      expect(mocks.removeReviewer).toHaveBeenCalledWith({ reviewerId: 21 }),
    )
  })

  it('limits the regrade reason to 500 characters', () => {
    const reviewer: DiaryReviewerItem = {
      id: 21,
      role: 'external',
      role_label: 'Внешний оценивающий',
      grade: 80,
      can_grade: true,
      can_regrade: true,
      user: { id: 1, full_name: 'Представитель школы', iin: null },
    }

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={reviewer}
            canManage={false}
            allWeeksChecked
            isPublished
          />
        </tbody>
      </table>,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Переоценить' }))

    expect(screen.getByLabelText('Причина')).toHaveAttribute('maxlength', '500')
  })

  it('disables the grade input and shows the hint until all weeks are checked', () => {
    const reviewer: DiaryReviewerItem = {
      id: 21,
      role: 'external',
      role_label: 'Внешний оценивающий',
      grade: null,
      can_grade: false,
      can_regrade: false,
      user: { id: 1, full_name: 'Представитель школы', iin: null },
    }

    render(
      <table>
        <tbody>
          <ReviewerRow
            reviewer={reviewer}
            canManage={false}
            allWeeksChecked={false}
            isPublished={false}
          />
        </tbody>
      </table>,
    )

    expect(screen.getByRole('spinbutton', { name: 'Оценка' })).toBeDisabled()
    expect(
      screen.getByText('Оценка откроется после проверки всех недель.'),
    ).toBeInTheDocument()
  })
})
