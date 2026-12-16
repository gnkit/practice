import { zodResolver } from '@hookform/resolvers/zod'
import { ChevronDown, ChevronUp } from 'lucide-react'
import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import type { FormEvent } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { DateField } from '@/components/ui/date-field'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { FieldError } from '@/components/ui/field-error'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { toApiError } from '@/lib/api-error'
import { addDaysIso, formatIsoDate, localIsoDate, nextMondayIso } from '@/lib/dates'
import { CHARACTERISTIC_FILE_RULES, REPORT_FILE_RULES, validateFile } from '@/lib/file-validation'
import { applyFieldErrors } from '@/lib/form-errors'
import { useRegisterDirty } from '@/shared/hooks/dirtyNavigationContext'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { PageHeader } from '@/shared/ui/PageHeader'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import type {
  AssignmentItem,
  DiaryItem,
  DiaryReviewerItem,
  DiaryWeekItem,
  ReviewerLookup,
} from '../api/ordersApi'
import {
  DIARY_STATUS_TONES,
  WEEK_STATUS_TONES,
  diaryStatusLabels,
  reviewerRoleLabels,
  weekStatusLabels,
} from '../model/labels'
import { loadTeacherOptions } from '../model/remoteOptions'
import {
  gradeSchema,
  inviteReviewerSchema,
  regradeSchema,
  removeReviewerSchema,
  returnWeekSchema,
  reviewerAddSchema,
  weekConfirmationSchema,
  submissionWindowSchema,
  tutorChangeSchema,
  weekCommentSchema,
  type GradeValues,
  type InviteReviewerValues,
  type RegradeValues,
  type RemoveReviewerValues,
  type ReturnWeekValues,
  type ReviewerAddValues,
  type WeekConfirmationValues,
  type SubmissionWindowValues,
  type TutorChangeValues,
  type WeekCommentValues,
} from '../model/schemas'
import { DiaryReviewerSelect } from './DiaryReviewerSelect'
import {
  useAddDiaryReviewer,
  useCheckWeek,
  useCloseWeekSubmission,
  useCorrectDiaryPeriod,
  useConfirmWeek,
  useDeleteDiaryReviewer,
  useDeleteSchoolCharacteristicFile,
  useDeleteWeekReport,
  useDiary,
  useInviteReviewerByIin,
  useLookupReviewer,
  useOpenWeekSubmission,
  usePublishDiary,
  useRegradeReviewer,
  useRemoveWeekConfirmation,
  useReturnWeek,
  useSubmitWeek,
  useUpdateResource,
  useUpdateReviewerGrade,
  useUpdateWeekComment,
  useUploadSchoolCharacteristicFile,
  useUploadWeekReport,
} from '../model/useOrders'

export function DiaryPage() {
  const { id } = useParams()
  const diaryId = Number(id)
  const { diary, isLoading, error, refetch } = useDiary(diaryId)
  const { t } = useTranslation()
  const { user } = useUser()

  if (isLoading) {
    return (
      <p className="flex items-center gap-2 text-sm text-muted-foreground">
        <Spinner />
        {t('orders.diary.loading')}
      </p>
    )
  }

  if (error || !diary) {
    return (
      <div className="space-y-3">
        <Alert variant="destructive">{error?.message ?? t('orders.diary.notFound')}</Alert>
        {error ? (
          <Button variant="outline" size="sm" onClick={() => void refetch()}>
            {t('common.retry')}
          </Button>
        ) : null}
      </div>
    )
  }

  const isStudentOwner = user?.id === diary.assignment?.student.id

  return (
    <div className="space-y-6">
      <PageHeader
        title={diary.assignment?.student.full_name ?? t('orders.diary.fallbackTitle')}
        description={`${diary.assignment?.order.number ?? ''} · ${
          diary.assignment?.institution.name ?? ''
        }`}
        actions={
          <Link className="text-sm underline" to="/diaries">
            {t('orders.diary.backToList')}
          </Link>
        }
      />

      <div className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.label.period')}
          </p>
          <p className="text-sm font-medium">
            {formatIsoDate(diary.starts_on)} — {formatIsoDate(diary.ends_on)}
          </p>
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.label.status')}
          </p>
          <StatusBadge
            label={diaryStatusLabels()[diary.status] ?? diary.status}
            tone={DIARY_STATUS_TONES[diary.status] ?? 'neutral'}
          />
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.diary.result')}
          </p>
          <p className="text-sm font-medium">
            {diary.final_grade === null ? t('orders.diary.resultNotSet') : diary.final_grade}
          </p>
        </div>
      </div>

      <DiaryWeeksSection key={diary.id} diary={diary} isStudentOwner={isStudentOwner} />

      <SchoolCharacteristicSection key={diary.id} diary={diary} />

      <ReviewersSection diary={diary} />
    </div>
  )
}

export function DiaryWeeksSection({
  diary,
  isStudentOwner,
}: {
  diary: DiaryItem
  isStudentOwner: boolean
}) {
  const { t } = useTranslation()
  const canEdit = diary.can_correct_period
  const [dateDrafts, setDateDrafts] = useState<
    Record<number, { starts_on: string; ends_on: string }>
  >({})
  const [pendingAction, setPendingAction] = useState<'save' | 'add' | null>(null)
  const [activeEditor, setActiveEditor] = useState<{
    type: 'window' | 'confirmation'
    weekId: number
  } | null>(null)
  const [deleteCandidate, setDeleteCandidate] = useState<DiaryWeekItem | null>(null)
  const [deleteError, setDeleteError] = useState<string | null>(null)
  const [confirmationRemoveCandidate, setConfirmationRemoveCandidate] =
    useState<DiaryWeekItem | null>(null)
  const [confirmationRemoveError, setConfirmationRemoveError] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const correct = useCorrectDiaryPeriod()
  const closeWindow = useCloseWeekSubmission()
  const removeConfirmation = useRemoveWeekConfirmation()
  const weeks = diary.weeks.map((week) => {
    const draft = dateDrafts[week.id]

    return draft === undefined ? week : { ...week, ...draft }
  })
  const dirty = Object.keys(dateDrafts).length > 0
  useRegisterDirty(dirty, t('orders.diary.unsavedLeaveWarning'))
  const [expandedWeeks, setExpandedWeeks] = useState<Set<number>>(
    () => new Set(diary.weeks.filter((week) => week.status !== 'checked').map((week) => week.id)),
  )
  const currentWeekId = weeks.find((week) => week.status === 'draft')?.id
  const lastWeek = weeks[weeks.length - 1]
  const columnCount = canEdit ? 8 : 7

  const updateDate = (id: number, field: 'starts_on' | 'ends_on', value: string) => {
    const source = weeks.find((week) => week.id === id)

    if (source === undefined) {
      return
    }

    const next = { starts_on: source.starts_on, ends_on: source.ends_on, [field]: value }
    const stored = diary.weeks.find((week) => week.id === id)

    setDateDrafts((current) => {
      const drafts = { ...current }

      if (
        stored !== undefined &&
        next.starts_on === stored.starts_on &&
        next.ends_on === stored.ends_on
      ) {
        delete drafts[id]
      } else {
        drafts[id] = next
      }

      return drafts
    })
    setError(null)
  }

  const validateRows = (rows: Array<{ starts_on: string; ends_on: string }>): string | null => {
    let previousEnd: string | null = null

    for (const row of rows) {
      if (row.starts_on === '' || row.ends_on === '') {
        return t('orders.validation.weekDatesRequired')
      }

      if (row.ends_on < row.starts_on) {
        return t('orders.validation.weekDatesOrder')
      }

      if (
        previousEnd !== null &&
        row.starts_on !== addDaysIso(previousEnd, 1) &&
        row.starts_on !== nextMondayIso(previousEnd)
      ) {
        return t('orders.validation.weekDatesGap')
      }

      previousEnd = row.ends_on
    }

    return null
  }

  const validateAddedRows = (
    existing: Array<{ starts_on: string; ends_on: string }>,
    added: Array<{ starts_on: string; ends_on: string }>,
  ): string | null => {
    let previousEnd = existing[existing.length - 1]?.ends_on ?? null

    for (const row of added) {
      if (previousEnd === null) {
        return t('orders.validation.weekDatesRequired')
      }

      if (row.starts_on !== nextMondayIso(previousEnd)) {
        return t('orders.validation.weekDatesGap')
      }

      if (row.ends_on !== addDaysIso(row.starts_on, 6)) {
        return t('orders.validation.weekDatesOrder')
      }

      previousEnd = row.ends_on
    }

    return null
  }

  const applySaved = () => {
    setDateDrafts({})
    setError(null)
  }

  const payloadWeeks = () =>
    weeks.map((week) => ({
      id: week.id,
      starts_on: week.starts_on,
      ends_on: week.ends_on,
    }))

  const saveDates = async () => {
    setError(null)

    if (!dirty) {
      return
    }

    const rows = payloadWeeks()
    const validationError = validateRows(rows)

    if (validationError !== null) {
      setError(validationError)
      return
    }

    setPendingAction('save')

    try {
      await correct.mutateAsync({
        id: diary.id,
        payload: { weeks: rows },
      })
      applySaved()
      toast.success(t('orders.diary.datesSaved'))
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      setPendingAction(null)
    }
  }

  const addWeek = async () => {
    setError(null)

    if (lastWeek === undefined) {
      return
    }

    const startsOn = nextMondayIso(lastWeek.ends_on)
    const addWeeks = [{ starts_on: startsOn, ends_on: addDaysIso(startsOn, 6) }]
    const existingRows = payloadWeeks()
    const validationError = validateRows(existingRows) ?? validateAddedRows(existingRows, addWeeks)

    if (validationError !== null) {
      setError(validationError)
      return
    }

    setPendingAction('add')

    try {
      await correct.mutateAsync({
        id: diary.id,
        payload: {
          weeks: payloadWeeks(),
          add_weeks: addWeeks,
        },
      })
      applySaved()
      toast.success(t('orders.diary.weekAdded'))
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      setPendingAction(null)
    }
  }

  const deleteWeek = async (week: DiaryWeekItem) => {
    setError(null)
    setDeleteError(null)

    const rows = weeks
      .filter((item) => item.id !== week.id)
      .map((item) => ({
        id: item.id,
        starts_on: item.starts_on,
        ends_on: item.ends_on,
      }))
    const validationError = validateRows(rows)

    if (validationError !== null) {
      setDeleteError(validationError)
      return
    }

    try {
      await correct.mutateAsync({
        id: diary.id,
        payload: {
          weeks: rows,
          delete_week_ids: [week.id],
        },
      })
      applySaved()
      setDeleteCandidate(null)
      setDeleteError(null)
      toast.success(t('orders.diary.weekDeleted'))
    } catch (failure) {
      setDeleteError(toApiError(failure).message)
    }
  }

  const handleCloseWindow = async (week: DiaryWeekItem) => {
    if (closeWindow.isPending) {
      return
    }

    setError(null)

    try {
      await closeWindow.mutateAsync(week.id)
      toast.success(t('orders.diary.submissionClosed'))
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleRemoveConfirmation = async (week: DiaryWeekItem) => {
    setConfirmationRemoveError(null)

    try {
      await removeConfirmation.mutateAsync(week.id)
      toast.success(t('orders.diary.confirmationRemoved'))
      setConfirmationRemoveCandidate(null)
    } catch (failure) {
      setConfirmationRemoveError(toApiError(failure).message)
    }
  }

  const toggleWeekDetails = (weekId: number) => {
    setExpandedWeeks((current) => {
      const next = new Set(current)

      if (next.has(weekId)) {
        next.delete(weekId)
      } else {
        next.add(weekId)
      }

      return next
    })
  }

  const closeEditor = (type: 'window' | 'confirmation', weekId: number) => {
    setActiveEditor((current) =>
      current?.type === type && current.weekId === weekId ? null : current,
    )
  }

  return (
    <section className="space-y-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-semibold">{t('orders.diary.weeks')}</h2>
        {canEdit ? (
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              disabled={correct.isPending}
              onClick={() => void addWeek()}
            >
              {pendingAction === 'add' ? <Spinner /> : null}
              {t('orders.diary.addWeek')}
            </Button>
            <Button
              size="sm"
              variant="outline"
              disabled={!dirty || correct.isPending}
              onClick={() => void saveDates()}
            >
              {pendingAction === 'save' ? <Spinner /> : null}
              {t('orders.diary.saveDates')}
            </Button>
            {dirty ? (
              <span className="text-xs text-muted-foreground">
                {t('orders.diary.unsavedDates')}
              </span>
            ) : null}
          </div>
        ) : null}
      </div>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="overflow-x-auto rounded-lg border" tabIndex={0}>
        <table className="block w-full text-sm md:table">
          <thead className="hidden bg-muted/40 text-left md:table-header-group">
            <tr>
              <th className="px-3 py-2">{t('orders.label.no')}</th>
              <th className="px-3 py-2">{t('orders.diary.weekPeriod')}</th>
              <th className="px-3 py-2">{t('orders.diary.weekStatus')}</th>
              <th className="px-3 py-2">{t('orders.diary.submissionWindow')}</th>
              <th className="px-3 py-2">{t('orders.diary.weekConfirmation')}</th>
              <th className="px-3 py-2">{t('orders.diary.studentComment')}</th>
              <th className="px-3 py-2">{t('orders.diary.reviewerComment')}</th>
              {canEdit ? <th className="px-3 py-2">{t('orders.diary.actions')}</th> : null}
            </tr>
          </thead>
          <tbody className="block md:table-row-group">
            {weeks.map((week) => (
              <Fragment key={week.id}>
                <tr
                  className={`block border-t align-top md:table-row ${week.id === currentWeekId ? 'bg-primary/5' : ''}`}
                >
                  <td className="block px-3 py-2 md:table-cell">
                    <div className="flex flex-col items-start gap-1">
                      <span className="flex items-center gap-1">
                        {week.number}
                        <Button
                          variant="ghost"
                          size="sm"
                          className="size-8 p-0 sm:size-7"
                          aria-label={t('orders.diary.toggleWeekDetails')}
                          aria-expanded={expandedWeeks.has(week.id)}
                          onClick={() => toggleWeekDetails(week.id)}
                        >
                          {expandedWeeks.has(week.id) ? (
                            <ChevronUp className="size-4" aria-hidden="true" />
                          ) : (
                            <ChevronDown className="size-4" aria-hidden="true" />
                          )}
                        </Button>
                      </span>
                      {week.id === currentWeekId ? (
                        <StatusBadge label={t('orders.diary.currentWeek')} tone="info" />
                      ) : null}
                    </div>
                  </td>
                  <td className="block px-3 py-2 md:table-cell">
                    <span className="mb-1 block text-xs font-medium uppercase tracking-wide text-muted-foreground md:hidden">
                      {t('orders.diary.weekPeriod')}
                    </span>
                    {canEdit ? (
                      <div className="flex flex-wrap items-center gap-1">
                        <DateField
                          className="w-36"
                          aria-label={t('orders.diary.weekStartLabel', { number: week.number })}
                          value={week.starts_on}
                          onChange={(value) => updateDate(week.id, 'starts_on', value)}
                        />
                        <span>—</span>
                        <DateField
                          className="w-36"
                          aria-label={t('orders.diary.weekEndLabel', { number: week.number })}
                          value={week.ends_on}
                          onChange={(value) => updateDate(week.id, 'ends_on', value)}
                        />
                      </div>
                    ) : (
                      `${formatIsoDate(week.starts_on)} — ${formatIsoDate(week.ends_on)}`
                    )}
                  </td>
                  <td className="block px-3 py-2 md:table-cell">
                    <span className="mb-1 block text-xs font-medium uppercase tracking-wide text-muted-foreground md:hidden">
                      {t('orders.diary.weekStatus')}
                    </span>
                    <div className="flex flex-wrap gap-1">
                      <StatusBadge
                        label={weekStatusLabels()[week.status] ?? week.status}
                        tone={WEEK_STATUS_TONES[week.status] ?? 'neutral'}
                      />
                      {week.is_overdue ? (
                        <StatusBadge label={t('orders.status.overdue')} tone="danger" />
                      ) : null}
                    </div>
                  </td>
                  <td className="block px-3 py-2 md:table-cell">
                    <span className="mb-1 block text-xs font-medium uppercase tracking-wide text-muted-foreground md:hidden">
                      {t('orders.diary.submissionWindow')}
                    </span>
                    <SubmissionWindowCell
                      week={week}
                      busy={closeWindow.isPending}
                      onOpen={() => setActiveEditor({ type: 'window', weekId: week.id })}
                      onClose={() => void handleCloseWindow(week)}
                    />
                  </td>
                  <td className="block px-3 py-2 md:table-cell">
                    <span className="mb-1 block text-xs font-medium uppercase tracking-wide text-muted-foreground md:hidden">
                      {t('orders.diary.weekConfirmation')}
                    </span>
                    <WeekConfirmationCell
                      week={week}
                      busy={removeConfirmation.isPending}
                      onOpen={() => setActiveEditor({ type: 'confirmation', weekId: week.id })}
                      onRemove={() => {
                        setConfirmationRemoveError(null)
                        setConfirmationRemoveCandidate(week)
                      }}
                    />
                  </td>
                  <td className="block px-3 py-2 text-muted-foreground md:table-cell">
                    <span className="mb-1 block text-xs font-medium uppercase tracking-wide text-muted-foreground md:hidden">
                      {t('orders.diary.studentComment')}
                    </span>
                    {week.student_comment ?? '—'}
                  </td>
                  <td className="block px-3 py-2 text-muted-foreground md:table-cell">
                    <span className="mb-1 block text-xs font-medium uppercase tracking-wide text-muted-foreground md:hidden">
                      {t('orders.diary.reviewerComment')}
                    </span>
                    {week.reviewer_comment ?? '—'}
                  </td>
                  {canEdit ? (
                    <td className="block px-3 py-2 md:table-cell md:text-right">
                      {weeks.length > 1 && week.id === lastWeek?.id ? (
                        <Button
                          variant="ghost"
                          size="sm"
                          className="text-destructive"
                          disabled={correct.isPending}
                          onClick={() => {
                            setDeleteError(null)
                            setDeleteCandidate(week)
                          }}
                        >
                          {t('common.delete')}
                        </Button>
                      ) : null}
                    </td>
                  ) : null}
                </tr>

                {activeEditor?.type === 'window' && activeEditor.weekId === week.id ? (
                  <tr className="block border-t bg-muted/10 md:table-row">
                    <td colSpan={columnCount} className="block px-3 py-3 md:table-cell">
                      <SubmissionWindowForm
                        week={week}
                        onDone={() => closeEditor('window', week.id)}
                      />
                    </td>
                  </tr>
                ) : null}

                {activeEditor?.type === 'confirmation' && activeEditor.weekId === week.id ? (
                  <tr className="block border-t bg-muted/10 md:table-row">
                    <td colSpan={columnCount} className="block px-3 py-3 md:table-cell">
                      <WeekConfirmationForm
                        week={week}
                        onDone={() => closeEditor('confirmation', week.id)}
                      />
                    </td>
                  </tr>
                ) : null}

                {expandedWeeks.has(week.id) ? (
                  <tr className="block border-t bg-muted/10 md:table-row">
                    <td colSpan={columnCount} className="block px-3 py-3 md:table-cell">
                      <div className="grid gap-4 lg:grid-cols-2">
                        <WeekFiles
                          week={week}
                          isStudentOwner={isStudentOwner}
                          canManage={
                            isStudentOwner && week.status === 'draft' && week.is_open_for_submission
                          }
                        />

                        <div className="space-y-3">
                          {(week.status === 'submitted' && week.can_review) || week.can_return ? (
                            <ReviewControls week={week} />
                          ) : null}
                        </div>
                      </div>
                    </td>
                  </tr>
                ) : null}
              </Fragment>
            ))}
          </tbody>
        </table>
      </div>

      <ConfirmDialog
        open={deleteCandidate !== null}
        onOpenChange={(next) => {
          if (correct.isPending) {
            return
          }

          if (!next) {
            setDeleteCandidate(null)
            setDeleteError(null)
          }
        }}
        title={t('orders.diary.confirmDeleteWeekTitle', {
          number: deleteCandidate?.number ?? '',
        })}
        description={t('orders.diary.confirmDeleteWeekDescription')}
        confirmLabel={t('common.delete')}
        isPending={correct.isPending}
        errorMessage={deleteError ?? undefined}
        onConfirm={() => {
          if (deleteCandidate !== null) {
            void deleteWeek(deleteCandidate)
          }
        }}
      >
        {deleteCandidate !== null ? (
          <div className="space-y-1 text-sm">
            <p className="font-medium">{t('orders.diary.confirmDeleteWeekData')}</p>
            <ul className="list-disc space-y-1 pl-5 text-muted-foreground">
              <li>
                {t('orders.diary.confirmDeleteWeekStatus', {
                  status: weekStatusLabels()[deleteCandidate.status] ?? deleteCandidate.status,
                })}
              </li>
              {deleteCandidate.report !== null ? (
                <li>{t('orders.diary.confirmDeleteWeekReport')}</li>
              ) : null}
              {deleteCandidate.student_comment !== null ? (
                <li>{t('orders.diary.confirmDeleteWeekStudentComment')}</li>
              ) : null}
              {deleteCandidate.reviewer_comment !== null ? (
                <li>{t('orders.diary.confirmDeleteWeekReviewerComment')}</li>
              ) : null}
              {deleteCandidate.confirmations.length > 0 ? (
                <li>
                  {t('orders.diary.confirmDeleteWeekConfirmations', {
                    count: deleteCandidate.confirmations.length,
                  })}
                </li>
              ) : null}
              {deleteCandidate.submission_open_until !== null ? (
                <li>
                  {t('orders.diary.confirmDeleteWeekSubmissionWindow', {
                    date: formatIsoDate(deleteCandidate.submission_open_until),
                  })}
                </li>
              ) : null}
            </ul>
          </div>
        ) : null}
      </ConfirmDialog>

      <ConfirmDialog
        open={confirmationRemoveCandidate !== null}
        onOpenChange={(next) => {
          if (removeConfirmation.isPending) {
            return
          }

          if (!next) {
            setConfirmationRemoveCandidate(null)
            setConfirmationRemoveError(null)
          }
        }}
        title={t('orders.diary.confirmRemoveConfirmationTitle')}
        description={t('orders.diary.confirmRemoveConfirmationDescription')}
        confirmLabel={t('common.delete')}
        isPending={removeConfirmation.isPending}
        errorMessage={confirmationRemoveError ?? undefined}
        onConfirm={() => {
          if (confirmationRemoveCandidate !== null) {
            void handleRemoveConfirmation(confirmationRemoveCandidate)
          }
        }}
      />
    </section>
  )
}

export function ReviewersSection({ diary }: { diary: DiaryItem }) {
  const { t } = useTranslation()
  const published = diary.final_grade !== null
  const canCompose = diary.can_manage_reviewers || diary.can_correct_reviewers
  const [addOpen, setAddOpen] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [tutorOpen, setTutorOpen] = useState(false)
  const [tutorError, setTutorError] = useState<string | null>(null)
  const add = useAddDiaryReviewer()
  const updateAssignment = useUpdateResource<AssignmentItem>('assignments')
  const publish = usePublishDiary()
  const lookupMutation = useLookupReviewer()
  const inviteMutation = useInviteReviewerByIin()
  const [inviteOpen, setInviteOpen] = useState(false)
  const [lookup, setLookup] = useState<ReviewerLookup | null>(null)
  const [inviteError, setInviteError] = useState<string | null>(null)

  const addSchema = useMemo(() => reviewerAddSchema(published), [published])
  const addForm = useForm<ReviewerAddValues>({
    resolver: zodResolver(addSchema),
    defaultValues: { user_id: '', reason: '', confirm: false },
  })
  const userId = useWatch({ control: addForm.control, name: 'user_id' })

  const tutorSchema = useMemo(() => tutorChangeSchema(published), [published])
  const tutorForm = useForm<TutorChangeValues>({
    resolver: zodResolver(tutorSchema),
    defaultValues: { tutor_id: '', reason: '', confirm: false },
  })
  const tutorId = useWatch({ control: tutorForm.control, name: 'tutor_id' })

  const inviteForm = useForm<InviteReviewerValues>({
    resolver: zodResolver(inviteReviewerSchema),
    defaultValues: {
      iin: '',
      last_name: '',
      first_name: '',
      middle_name: '',
      email: '',
    },
  })
  const iin = useWatch({ control: inviteForm.control, name: 'iin' })

  const resetAddDialog = () => {
    addForm.reset({ user_id: '', reason: '', confirm: false })
    setError(null)
  }

  const resetTutorDialog = () => {
    tutorForm.reset({ tutor_id: '', reason: '', confirm: false })
    setTutorError(null)
  }

  const resetInviteDialog = () => {
    inviteForm.reset({
      iin: '',
      last_name: '',
      first_name: '',
      middle_name: '',
      email: '',
    })
    setLookup(null)
    setInviteError(null)
  }

  const handleAdd = addForm.handleSubmit(async (values) => {
    setError(null)

    try {
      await add.mutateAsync({
        diaryId: diary.id,
        payload: {
          user_id: Number(values.user_id),
          ...(published ? { reason: values.reason.trim(), confirm: true } : {}),
        },
      })
      toast.success(t('orders.diary.reviewerAdded'))
      setAddOpen(false)
      resetAddDialog()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, addForm.setError, ['user_id', 'reason', 'confirm'] as const)
      setError(apiError.message)
    }
  })

  const handleTutorChange = tutorForm.handleSubmit(async (values) => {
    setTutorError(null)

    if (diary.assignment === null || diary.assignment === undefined) {
      setTutorError(t('orders.diary.notFound'))
      return
    }

    try {
      await updateAssignment.mutateAsync({
        id: diary.assignment.id,
        payload: {
          tutor_id: Number(values.tutor_id),
          ...(published ? { reason: values.reason.trim(), confirm: true } : {}),
        },
      })
      toast.success(t('orders.diary.changeTutorSuccess'))
      setTutorOpen(false)
      resetTutorDialog()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, tutorForm.setError, ['tutor_id', 'reason', 'confirm'] as const)
      setTutorError(apiError.message)
    }
  })

  const handleLookup = async () => {
    const valid = await inviteForm.trigger('iin')

    if (!valid) {
      return
    }

    setInviteError(null)

    try {
      const result = await lookupMutation.mutateAsync({
        diaryId: diary.id,
        iin: inviteForm.getValues('iin'),
      })
      setLookup(result)
    } catch (failure) {
      setInviteError(toApiError(failure).message)
    }
  }

  const submitExistingInvite = async (): Promise<void> => {
    const valid = await inviteForm.trigger('iin')

    if (!valid) {
      return
    }

    setInviteError(null)

    try {
      await inviteMutation.mutateAsync({
        diaryId: diary.id,
        payload: { iin: inviteForm.getValues('iin') },
      })
      toast.success(t('orders.diary.reviewerAdded'))
      setInviteOpen(false)
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, inviteForm.setError, ['iin'] as const)
      setInviteError(apiError.message)
    }
  }

  const handleInvite = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()

    if (lookup?.found && lookup.can_add) {
      await submitExistingInvite()

      return
    }

    if (lookup === null || lookup.found) {
      return
    }

    await inviteForm.handleSubmit(async (values) => {
      setInviteError(null)

      try {
        const result = await inviteMutation.mutateAsync({
          diaryId: diary.id,
          payload: {
            iin: values.iin,
            role: 'external_reviewer',
            email: values.email,
            last_name: values.last_name,
            first_name: values.first_name,
            middle_name: values.middle_name,
          },
        })
        toast.success(
          result.delivery === 'email'
            ? t('orders.diary.linkSent')
            : t('orders.diary.reviewerAdded'),
        )
        setInviteOpen(false)
      } catch (failure) {
        const apiError = toApiError(failure)
        applyFieldErrors(apiError, inviteForm.setError, [
          'iin',
          'email',
          'last_name',
          'first_name',
          'middle_name',
        ] as const)
        setInviteError(apiError.message)
      }
    })(event)
  }

  const handlePublish = async () => {
    setError(null)

    try {
      await publish.mutateAsync(diary.id)
      toast.success(t('orders.diary.publishedResult', { grade: diary.final_grade ?? '' }))
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <section className="space-y-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-semibold">{t('orders.diary.reviewers')}</h2>

        <div className="flex flex-wrap gap-2">
          {canCompose ? (
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                resetAddDialog()
                setAddOpen(true)
              }}
            >
              {t('orders.diary.addReviewer')}
            </Button>
          ) : null}

          {diary.can_invite_reviewer ? (
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                resetInviteDialog()
                setInviteOpen(true)
              }}
            >
              {t('orders.diary.inviteReviewer')}
            </Button>
          ) : null}
        </div>
      </div>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="rounded-lg border">
        <table className="w-full text-sm">
          <thead className="bg-muted/40 text-left">
            <tr>
              <th className="px-3 py-2">{t('orders.label.role')}</th>
              <th className="px-3 py-2">{t('orders.label.user')}</th>
              <th className="px-3 py-2">{t('orders.label.grade')}</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {diary.reviewers.map((reviewer) => (
              <ReviewerRow
                key={reviewer.id}
                reviewer={reviewer}
                canManage={canCompose}
                canChangeTutor={diary.can_change_tutor}
                onChangeTutor={() => {
                  resetTutorDialog()
                  setTutorOpen(true)
                }}
                allWeeksChecked={diary.all_weeks_checked}
                isPublished={published}
              />
            ))}
          </tbody>
        </table>
      </div>

      {diary.final_grade_pending ? (
        <Alert>
          {t('orders.diary.finalGradePending', {
            count: diary.pending_reviewers_count,
          })}
        </Alert>
      ) : null}

      {diary.final_grade !== null ? (
        <p className="text-sm">{t('orders.diary.publishedResult', { grade: diary.final_grade })}</p>
      ) : diary.can_manage_reviewers ? (
        <div className="space-y-2 rounded-lg border p-3">
          {diary.publish_blockers.length === 0 ? (
            <p className="text-sm text-muted-foreground">{t('orders.diary.readyToPublish')}</p>
          ) : (
            <ul className="list-disc space-y-1 pl-5 text-sm text-muted-foreground">
              {diary.publish_blockers.map((blocker) => (
                <li key={blocker}>{blocker}</li>
              ))}
            </ul>
          )}

          <Button
            size="sm"
            disabled={!diary.can_publish || publish.isPending}
            onClick={() => void handlePublish()}
          >
            {publish.isPending ? <Spinner /> : null}
            {t('orders.diary.publish')}
          </Button>
          <p className="text-xs text-muted-foreground">{t('orders.diary.publishHint')}</p>
        </div>
      ) : null}

      <Dialog open={addOpen} onOpenChange={setAddOpen}>
        <DialogContent>
          <form className="space-y-4" noValidate onSubmit={handleAdd}>
            <DialogHeader>
              <DialogTitle>{t('orders.diary.addDialogTitle')}</DialogTitle>
              <DialogDescription>{t('orders.diary.addDialogDescription')}</DialogDescription>
            </DialogHeader>

            {error ? <Alert variant="destructive">{error}</Alert> : null}

            <div className="space-y-2">
              <DiaryReviewerSelect
                diaryId={diary.id}
                id="reviewer-user"
                label={t('orders.label.user')}
                value={userId}
                placeholder={t('orders.label.choose')}
                onChange={(value) => {
                  addForm.setValue('user_id', value, {
                    shouldDirty: true,
                    shouldValidate: true,
                  })
                }}
              />
              <FieldError message={addForm.formState.errors.user_id?.message} />
            </div>

            {published ? (
              <>
                <div className="space-y-2">
                  <Label htmlFor="reviewer-composition-reason">
                    {t('orders.diary.compositionReason')}
                  </Label>
                  <textarea
                    id="reviewer-composition-reason"
                    rows={2}
                    maxLength={500}
                    className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    {...addForm.register('reason')}
                  />
                  <FieldError message={addForm.formState.errors.reason?.message} />
                </div>
                <div className="space-y-1">
                  <label className="flex items-start gap-2 text-sm">
                    <input type="checkbox" className="mt-1" {...addForm.register('confirm')} />
                    {t('orders.diary.compositionConfirm')}
                  </label>
                  <FieldError message={addForm.formState.errors.confirm?.message} />
                </div>
              </>
            ) : null}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setAddOpen(false)}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={add.isPending}>
                {add.isPending ? <Spinner /> : null}
                {t('orders.diary.add')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={tutorOpen} onOpenChange={setTutorOpen}>
        <DialogContent>
          <form className="space-y-4" noValidate onSubmit={handleTutorChange}>
            <DialogHeader>
              <DialogTitle>{t('orders.diary.changeTutorTitle')}</DialogTitle>
              <DialogDescription>{t('orders.diary.changeTutorDescription')}</DialogDescription>
            </DialogHeader>

            {tutorError ? <Alert variant="destructive">{tutorError}</Alert> : null}

            <div className="space-y-2">
              <RemoteSelect
                id="diary-tutor"
                label={t('orders.label.tutor')}
                value={tutorId}
                placeholder={t('orders.validation.chooseTutor')}
                queryKey="teachers"
                load={loadTeacherOptions}
                initialLabel={diary.assignment?.tutor?.full_name}
                onChange={(value) => {
                  tutorForm.setValue('tutor_id', value, {
                    shouldDirty: true,
                    shouldValidate: true,
                  })
                }}
              />
              <FieldError message={tutorForm.formState.errors.tutor_id?.message} />
            </div>

            {published ? (
              <>
                <div className="space-y-2">
                  <Label htmlFor="tutor-reason">{t('orders.diary.compositionReason')}</Label>
                  <textarea
                    id="tutor-reason"
                    rows={2}
                    maxLength={500}
                    className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    {...tutorForm.register('reason')}
                  />
                  <FieldError message={tutorForm.formState.errors.reason?.message} />
                </div>
                <div className="space-y-1">
                  <label className="flex items-start gap-2 text-sm">
                    <input type="checkbox" className="mt-1" {...tutorForm.register('confirm')} />
                    {t('orders.diary.compositionConfirm')}
                  </label>
                  <FieldError message={tutorForm.formState.errors.confirm?.message} />
                </div>
              </>
            ) : null}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setTutorOpen(false)}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={updateAssignment.isPending}>
                {updateAssignment.isPending ? <Spinner /> : null}
                {t('orders.diary.changeTutor')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
        <DialogContent>
          <form className="space-y-4" noValidate onSubmit={handleInvite}>
            <DialogHeader>
              <DialogTitle>{t('orders.diary.inviteDialogTitle')}</DialogTitle>
              <DialogDescription>{t('orders.diary.inviteDialogDescription')}</DialogDescription>
            </DialogHeader>

            {inviteError ? <Alert variant="destructive">{inviteError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor="reviewer-iin">{t('orders.diary.iin')}</Label>
              <div className="flex gap-2">
                <Input
                  id="reviewer-iin"
                  inputMode="numeric"
                  maxLength={12}
                  value={iin}
                  onChange={(event) => {
                    inviteForm.setValue('iin', event.target.value, { shouldDirty: true })
                    setLookup(null)
                  }}
                />
                <Button
                  type="button"
                  variant="outline"
                  disabled={lookupMutation.isPending || iin.length !== 12}
                  onClick={() => void handleLookup()}
                >
                  {lookupMutation.isPending ? <Spinner /> : null}
                  {t('orders.diary.find')}
                </Button>
              </div>
              <FieldError message={inviteForm.formState.errors.iin?.message} />
            </div>

            {lookup?.found ? (
              <div className="space-y-2 rounded-md border p-3 text-sm">
                <p className="font-medium">{lookup.user?.full_name}</p>
                <p className="text-muted-foreground">{lookup.user?.role_label}</p>

                {lookup.already_reviewer ? (
                  <Alert>{t('orders.diary.alreadyReviewer')}</Alert>
                ) : lookup.can_add ? (
                  <Button type="submit" disabled={inviteMutation.isPending}>
                    {inviteMutation.isPending ? <Spinner /> : null}
                    {t('orders.diary.add')}
                  </Button>
                ) : (
                  <Alert>{t('orders.diary.cannotBeExternal')}</Alert>
                )}
              </div>
            ) : lookup !== null ? (
              <div className="space-y-3 rounded-md border p-3">
                <p className="text-sm text-muted-foreground">{t('orders.diary.userNotFound')}</p>

                <div className="grid gap-3 sm:grid-cols-2">
                  <div className="space-y-1">
                    <Label htmlFor="reviewer-last-name">{t('orders.diary.lastName')}</Label>
                    <Input id="reviewer-last-name" {...inviteForm.register('last_name')} />
                    <FieldError message={inviteForm.formState.errors.last_name?.message} />
                  </div>
                  <div className="space-y-1">
                    <Label htmlFor="reviewer-first-name">{t('orders.diary.firstName')}</Label>
                    <Input id="reviewer-first-name" {...inviteForm.register('first_name')} />
                    <FieldError message={inviteForm.formState.errors.first_name?.message} />
                  </div>
                  <div className="space-y-1">
                    <Label htmlFor="reviewer-middle-name">{t('orders.diary.middleName')}</Label>
                    <Input id="reviewer-middle-name" {...inviteForm.register('middle_name')} />
                    <FieldError message={inviteForm.formState.errors.middle_name?.message} />
                  </div>
                  <div className="space-y-1">
                    <Label htmlFor="reviewer-email">{t('common.email')}</Label>
                    <Input id="reviewer-email" type="email" {...inviteForm.register('email')} />
                    <FieldError message={inviteForm.formState.errors.email?.message} />
                  </div>
                  <div className="space-y-1 sm:col-span-2">
                    <Label htmlFor="reviewer-new-role">{t('orders.label.role')}</Label>
                    <p className="text-sm text-muted-foreground">
                      {t('orders.diary.externalReviewer')}
                    </p>
                  </div>
                </div>

                <Button type="submit" disabled={inviteMutation.isPending}>
                  {inviteMutation.isPending ? <Spinner /> : null}
                  {t('orders.diary.createAndInvite')}
                </Button>
              </div>
            ) : null}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setInviteOpen(false)}>
                {t('orders.diary.close')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </section>
  )
}

export function ReviewerRow({
  reviewer,
  canManage,
  canChangeTutor = false,
  onChangeTutor,
  allWeeksChecked,
  isPublished,
}: {
  reviewer: DiaryReviewerItem
  canManage: boolean
  canChangeTutor?: boolean | undefined
  onChangeTutor?: (() => void) | undefined
  allWeeksChecked: boolean
  isPublished: boolean
}) {
  const { t } = useTranslation()
  const { user } = useUser()
  const [gradeError, setGradeError] = useState<string | null>(null)
  const [regradeOpen, setRegradeOpen] = useState(false)
  const [regradeError, setRegradeError] = useState<string | null>(null)
  const [removeOpen, setRemoveOpen] = useState(false)
  const [removeError, setRemoveError] = useState<string | null>(null)
  const gradeForm = useForm<GradeValues>({
    resolver: zodResolver(gradeSchema),
    defaultValues: {
      grade: reviewer.grade === null ? '' : String(reviewer.grade),
    },
  })
  const regradeForm = useForm<RegradeValues>({
    resolver: zodResolver(regradeSchema),
    defaultValues: {
      grade: reviewer.grade === null ? '' : String(reviewer.grade),
      reason: '',
    },
  })
  const removeSchema = useMemo(() => removeReviewerSchema(isPublished), [isPublished])
  const removeForm = useForm<RemoveReviewerValues>({
    resolver: zodResolver(removeSchema),
    defaultValues: { reason: '', confirm: false },
  })
  const update = useUpdateReviewerGrade()
  const regrade = useRegradeReviewer()
  const remove = useDeleteDiaryReviewer()

  const isOwnReviewer = user?.id === reviewer.user?.id
  const isTutor = reviewer.role === 'tutor'
  const showGateHint = !allWeeksChecked && isOwnReviewer && !isPublished

  const saveGrade = gradeForm.handleSubmit(async (values) => {
    setGradeError(null)

    try {
      await update.mutateAsync({
        reviewerId: reviewer.id,
        grade: values.grade === '' ? null : Number(values.grade),
      })
      toast.success(t('orders.diary.gradeSaved'))
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, gradeForm.setError, ['grade'] as const)
      setGradeError(apiError.message)
    }
  })

  const openRegrade = () => {
    setRegradeError(null)
    regradeForm.reset({
      grade: reviewer.grade === null ? '' : String(reviewer.grade),
      reason: '',
    })
    setRegradeOpen(true)
  }

  const handleRegrade = regradeForm.handleSubmit(async (values) => {
    setRegradeError(null)

    try {
      await regrade.mutateAsync({
        reviewerId: reviewer.id,
        payload: { grade: Number(values.grade), reason: values.reason },
      })
      toast.success(t('orders.diary.gradeChanged'))
      setRegradeOpen(false)
      regradeForm.reset({
        grade: reviewer.grade === null ? '' : String(reviewer.grade),
        reason: '',
      })
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, regradeForm.setError, ['grade', 'reason'] as const)
      setRegradeError(apiError.message)
    }
  })

  const handleRemove = removeForm.handleSubmit(async (values) => {
    setRemoveError(null)

    try {
      await remove.mutateAsync({
        reviewerId: reviewer.id,
        ...(isPublished ? { payload: { reason: values.reason.trim(), confirm: true } } : {}),
      })
      toast.success(t('orders.diary.reviewerRemoved'))
      setRemoveOpen(false)
      removeForm.reset({ reason: '', confirm: false })
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, removeForm.setError, ['reason', 'confirm'] as const)
      setRemoveError(apiError.message)
    }
  })

  return (
    <>
      <tr className="border-t align-top">
        <td className="px-3 py-2">
          {reviewer.role_label || reviewerRoleLabels()[reviewer.role] || reviewer.role}
        </td>
        <td className="px-3 py-2">{reviewer.user?.full_name ?? '—'}</td>
        <td className="px-3 py-2">
          {reviewer.can_grade ? (
            <div className="space-y-1">
              <form className="flex items-center gap-2" noValidate onSubmit={saveGrade}>
                <Input
                  type="number"
                  min={0}
                  max={100}
                  className="w-24"
                  aria-label={t('orders.label.grade')}
                  {...gradeForm.register('grade')}
                />
                <Button type="submit" size="sm" variant="outline">
                  {t('common.save')}
                </Button>
              </form>
              <FieldError message={gradeForm.formState.errors.grade?.message} />
            </div>
          ) : showGateHint ? (
            <div className="space-y-1">
              <Input
                type="number"
                min={0}
                max={100}
                className="w-24"
                aria-label={t('orders.label.grade')}
                disabled
                {...gradeForm.register('grade')}
              />
              <p className="text-xs text-muted-foreground">{t('orders.diary.gradesAfterChecks')}</p>
            </div>
          ) : reviewer.grade === null ? (
            '—'
          ) : (
            reviewer.grade
          )}
        </td>
        <td className="px-3 py-2 text-right">
          <div className="flex flex-wrap justify-end gap-2">
            {reviewer.can_regrade ? (
              <Button size="sm" variant="outline" onClick={openRegrade}>
                {t('orders.diary.regrade')}
              </Button>
            ) : null}

            {canManage && !isTutor ? (
              <Button
                size="sm"
                variant="ghost"
                onClick={() => {
                  setRemoveError(null)
                  removeForm.reset({ reason: '', confirm: false })
                  setRemoveOpen(true)
                }}
              >
                {t('common.delete')}
              </Button>
            ) : null}

            {isTutor && canChangeTutor ? (
              <Button size="sm" variant="outline" onClick={onChangeTutor}>
                {t('orders.diary.changeTutor')}
              </Button>
            ) : null}
          </div>
        </td>
      </tr>
      {gradeError ? (
        <tr>
          <td colSpan={4} className="px-3 pb-2">
            <Alert variant="destructive">{gradeError}</Alert>
          </td>
        </tr>
      ) : null}

      <ConfirmDialog
        open={removeOpen}
        onOpenChange={(open) => {
          setRemoveOpen(open)

          if (!open) {
            setRemoveError(null)
            removeForm.reset({ reason: '', confirm: false })
          }
        }}
        title={t('orders.diary.confirmRemoveReviewerTitle')}
        description={t('orders.diary.confirmRemoveReviewerDescription')}
        isPending={remove.isPending}
        errorMessage={removeError ?? undefined}
        onConfirm={() => {
          void handleRemove()
        }}
      >
        {isPublished ? (
          <>
            <div className="space-y-2">
              <Label htmlFor={`remove-reviewer-reason-${reviewer.id}`}>
                {t('orders.diary.compositionReason')}
              </Label>
              <textarea
                id={`remove-reviewer-reason-${reviewer.id}`}
                rows={2}
                maxLength={500}
                className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                {...removeForm.register('reason')}
              />
              <FieldError message={removeForm.formState.errors.reason?.message} />
            </div>
            <div className="space-y-1">
              <label className="flex items-start gap-2 text-sm">
                <input type="checkbox" className="mt-1" {...removeForm.register('confirm')} />
                {t('orders.diary.compositionConfirm')}
              </label>
              <FieldError message={removeForm.formState.errors.confirm?.message} />
            </div>
          </>
        ) : null}
      </ConfirmDialog>

      <Dialog open={regradeOpen} onOpenChange={setRegradeOpen}>
        <DialogContent>
          <form className="space-y-4" noValidate onSubmit={handleRegrade}>
            <DialogHeader>
              <DialogTitle>{t('orders.diary.regradeTitle')}</DialogTitle>
              <DialogDescription>{t('orders.diary.regradeDescription')}</DialogDescription>
            </DialogHeader>

            {regradeError ? <Alert variant="destructive">{regradeError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor={`regrade-${reviewer.id}`}>{t('orders.label.grade')}</Label>
              <Input
                id={`regrade-${reviewer.id}`}
                type="number"
                min={0}
                max={100}
                {...regradeForm.register('grade')}
              />
              <FieldError message={regradeForm.formState.errors.grade?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor={`reason-${reviewer.id}`}>{t('orders.diary.reason')}</Label>
              <textarea
                id={`reason-${reviewer.id}`}
                rows={2}
                maxLength={500}
                className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                {...regradeForm.register('reason')}
              />
              <FieldError message={regradeForm.formState.errors.reason?.message} />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setRegradeOpen(false)}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={regrade.isPending}>
                {regrade.isPending ? <Spinner /> : null}
                {t('orders.diary.regrade')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  )
}

export function WeekFiles({
  week,
  isStudentOwner,
  canManage,
}: {
  week: DiaryWeekItem
  isStudentOwner: boolean
  canManage: boolean
}) {
  const { t } = useTranslation()
  const [error, setError] = useState<string | null>(null)
  const [removeOpen, setRemoveOpen] = useState(false)
  const [removeError, setRemoveError] = useState<string | null>(null)
  const fileInput = useRef<HTMLInputElement | null>(null)
  const commentForm = useForm<WeekCommentValues>({
    resolver: zodResolver(weekCommentSchema),
    defaultValues: { student_comment: week.student_comment ?? '' },
  })

  const upload = useUploadWeekReport()
  const remove = useDeleteWeekReport()
  const submit = useSubmitWeek()
  const commentMutation = useUpdateWeekComment()
  const [uploadPercent, setUploadPercent] = useState<number | null>(null)
  const [dragOver, setDragOver] = useState(false)

  const hasReport = week.report !== null

  const handleUpload = async (file: File) => {
    const validation = validateFile(file, REPORT_FILE_RULES)

    if (validation !== null) {
      setError(validation)
      if (fileInput.current) {
        fileInput.current.value = ''
      }

      return
    }

    setError(null)
    setUploadPercent(0)

    try {
      await upload.mutateAsync({ weekId: week.id, file, onProgress: setUploadPercent })
      toast.success(hasReport ? t('orders.diary.reportReplaced') : t('orders.diary.reportUploaded'))
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      setUploadPercent(null)

      if (fileInput.current) {
        fileInput.current.value = ''
      }
    }
  }

  const handleRemove = async () => {
    setRemoveError(null)

    try {
      await remove.mutateAsync(week.id)
      toast.success(t('orders.diary.reportDeleted'))
      setRemoveOpen(false)
    } catch (failure) {
      setRemoveError(toApiError(failure).message)
    }
  }

  const handleSubmit = async () => {
    setError(null)

    if (!hasReport) {
      setError(t('orders.validation.attachReportBeforeSubmit'))
      return
    }

    try {
      await submit.mutateAsync(week.id)
      toast.success(t('orders.diary.weekSubmitted'))
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const saveComment = commentForm.handleSubmit(async (values) => {
    setError(null)

    try {
      await commentMutation.mutateAsync({
        weekId: week.id,
        comment: values.student_comment,
      })
      toast.success(t('orders.diary.commentSaved'))
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, commentForm.setError, ['student_comment'] as const)
      setError(apiError.message)
    }
  })

  const comment = useWatch({ control: commentForm.control, name: 'student_comment' })

  return (
    <div
      className={`space-y-3 ${dragOver ? 'rounded-md bg-primary/5 p-2 ring-2 ring-primary/40' : ''}`}
      onDragOver={(event) => {
        if (canManage) {
          event.preventDefault()
          setDragOver(true)
        }
      }}
      onDragLeave={() => setDragOver(false)}
      onDrop={(event) => {
        setDragOver(false)

        if (!canManage) {
          return
        }

        event.preventDefault()
        const file = event.dataTransfer.files[0]

        if (file) {
          void handleUpload(file)
        }
      }}
    >
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="flex flex-wrap items-center gap-2 text-sm">
        <span className="text-muted-foreground">{t('orders.diary.report')}</span>
        {week.report ? (
          <a className="underline" href={week.report.download_url}>
            {week.report.file_name}
          </a>
        ) : (
          <span className="text-muted-foreground">{t('orders.diary.notUploaded')}</span>
        )}
      </div>

      {isStudentOwner &&
      week.status === 'draft' &&
      week.is_open_for_submission &&
      week.submission_open_until ? (
        <p className="text-sm text-muted-foreground">
          {t('orders.diary.submissionOpenUntil', {
            date: formatIsoDate(week.submission_open_until),
          })}
        </p>
      ) : null}

      {isStudentOwner && week.status === 'draft' && !week.is_open_for_submission ? (
        <p className="text-sm text-muted-foreground">
          {week.submission_state === 'not_started'
            ? t('orders.diary.weekNotStarted')
            : week.submission_open_until
              ? t('orders.diary.extendedDeadlineExpired')
              : t('orders.diary.deadlineExpired')}
        </p>
      ) : null}

      {canManage ? (
        <div className="space-y-3">
          <div className="flex flex-wrap items-end gap-2">
            <input
              ref={fileInput}
              id={`week-file-${week.id}`}
              type="file"
              className="hidden"
              accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.zip"
              onChange={(event) => {
                const file = event.target.files?.[0]

                if (file) {
                  void handleUpload(file)
                }
              }}
            />

            <Button
              variant="outline"
              size="sm"
              disabled={upload.isPending}
              onClick={() => fileInput.current?.click()}
            >
              {upload.isPending ? <Spinner /> : null}
              {hasReport ? t('orders.diary.replaceReport') : t('orders.diary.uploadReport')}
              {uploadPercent !== null ? ` ${uploadPercent}%` : null}
            </Button>

            {hasReport ? (
              <Button
                variant="ghost"
                size="sm"
                disabled={remove.isPending}
                onClick={() => {
                  setRemoveError(null)
                  setRemoveOpen(true)
                }}
              >
                {t('orders.diary.deleteReport')}
              </Button>
            ) : null}

            <Button
              size="sm"
              disabled={submit.isPending || !hasReport}
              onClick={() => void handleSubmit()}
            >
              {submit.isPending ? <Spinner /> : null}
              {t('orders.diary.submitWeek')}
            </Button>
          </div>

          <form className="space-y-1" noValidate onSubmit={saveComment}>
            <Label htmlFor={`week-comment-${week.id}`}>{t('orders.diary.studentComment')}</Label>
            <textarea
              id={`week-comment-${week.id}`}
              rows={2}
              maxLength={500}
              placeholder={t('orders.diary.studentCommentPlaceholder')}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              {...commentForm.register('student_comment')}
            />
            <FieldError message={commentForm.formState.errors.student_comment?.message} />
            <Button
              type="submit"
              variant="outline"
              size="sm"
              disabled={commentMutation.isPending || comment === (week.student_comment ?? '')}
            >
              {commentMutation.isPending ? <Spinner /> : null}
              {t('orders.diary.saveComment')}
            </Button>
          </form>

          {!hasReport ? (
            <p className="text-xs text-muted-foreground">{t('orders.diary.reportNeeded')}</p>
          ) : null}
          <p className="text-xs text-muted-foreground">{t('orders.diary.dropReportHint')}</p>
        </div>
      ) : null}

      <ConfirmDialog
        open={removeOpen}
        onOpenChange={(open) => {
          setRemoveOpen(open)

          if (!open) {
            setRemoveError(null)
          }
        }}
        title={t('orders.diary.confirmDeleteReportTitle')}
        description={t('orders.diary.confirmDeleteReportDescription')}
        isPending={remove.isPending}
        errorMessage={removeError ?? undefined}
        onConfirm={() => {
          void handleRemove()
        }}
      />
    </div>
  )
}

function ReviewControls({ week }: { week: DiaryWeekItem }) {
  const [checkOpen, setCheckOpen] = useState(false)
  const [checkError, setCheckError] = useState<string | null>(null)
  const [returnOpen, setReturnOpen] = useState(false)
  const [returnError, setReturnError] = useState<string | null>(null)
  const { t } = useTranslation()
  const returnMax = week.return_until_max ?? localIsoDate(7)
  const check = useCheckWeek()
  const returnMutation = useReturnWeek()
  const returnSchema = useMemo(() => returnWeekSchema(returnMax), [returnMax])
  const returnForm = useForm<ReturnWeekValues>({
    resolver: zodResolver(returnSchema),
    defaultValues: { reviewer_comment: '', until: returnMax },
  })
  const returnUntil = useWatch({ control: returnForm.control, name: 'until' })

  const showCheck = week.status === 'submitted' && week.can_review
  const showReturn = week.can_return

  const handleCheck = async () => {
    setCheckError(null)

    try {
      await check.mutateAsync({ weekId: week.id })
      toast.success(t('orders.diary.weekChecked'))
      setCheckOpen(false)
    } catch (failure) {
      setCheckError(toApiError(failure).message)
    }
  }

  const openReturn = () => {
    setReturnError(null)
    returnForm.reset({ reviewer_comment: '', until: returnMax })
    setReturnOpen(true)
  }

  const handleReturn = returnForm.handleSubmit(async (values) => {
    setReturnError(null)

    try {
      await returnMutation.mutateAsync({
        weekId: week.id,
        payload: { reviewer_comment: values.reviewer_comment, until: values.until },
      })
      toast.success(t('orders.diary.weekReturned'))
      setReturnOpen(false)
      returnForm.reset({ reviewer_comment: '', until: returnMax })
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, returnForm.setError, ['reviewer_comment', 'until'] as const)
      setReturnError(apiError.message)
    }
  })

  if (!showCheck && !showReturn) {
    return null
  }

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap gap-2">
        {showCheck ? (
          <Button
            size="sm"
            disabled={check.isPending}
            onClick={() => {
              setCheckError(null)
              setCheckOpen(true)
            }}
          >
            {t('orders.diary.check')}
          </Button>
        ) : null}

        {showReturn ? (
          <Button size="sm" variant="outline" onClick={openReturn}>
            {week.status === 'checked'
              ? t('orders.diary.returnChecked')
              : t('orders.diary.returnToRevision')}
          </Button>
        ) : null}
      </div>

      <ConfirmDialog
        open={checkOpen}
        onOpenChange={setCheckOpen}
        title={t('orders.diary.checkConfirmTitle')}
        description={t('orders.diary.checkConfirmDescription')}
        confirmLabel={t('orders.diary.check')}
        isPending={check.isPending}
        errorMessage={checkError ?? undefined}
        onConfirm={() => {
          void handleCheck()
        }}
      />

      <Dialog open={returnOpen} onOpenChange={setReturnOpen}>
        <DialogContent>
          <form className="space-y-4" noValidate onSubmit={handleReturn}>
            <DialogHeader>
              <DialogTitle>{t('orders.diary.returnDialogTitle')}</DialogTitle>
              <DialogDescription>{t('orders.diary.returnDialogDescription')}</DialogDescription>
            </DialogHeader>

            {returnError ? <Alert variant="destructive">{returnError}</Alert> : null}

            <div className="space-y-2">
              <Label htmlFor={`return-comment-${week.id}`}>{t('orders.diary.whatToFix')}</Label>
              <textarea
                id={`return-comment-${week.id}`}
                rows={3}
                maxLength={500}
                className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                {...returnForm.register('reviewer_comment')}
              />
              <FieldError message={returnForm.formState.errors.reviewer_comment?.message} />
            </div>

            <div className="space-y-2">
              <Label htmlFor={`return-until-${week.id}`}>{t('orders.diary.returnDeadline')}</Label>
              <DateField
                id={`return-until-${week.id}`}
                aria-label={t('orders.diary.returnDeadline')}
                value={returnUntil}
                max={returnMax}
                onChange={(value) => {
                  returnForm.setValue('until', value, { shouldDirty: true })
                }}
              />
              <p className="text-xs text-muted-foreground">
                {t('orders.diary.returnDeadlineHint')}
              </p>
              <FieldError message={returnForm.formState.errors.until?.message} />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setReturnOpen(false)}>
                {t('common.cancel')}
              </Button>
              <Button type="submit" disabled={returnMutation.isPending}>
                {returnMutation.isPending ? <Spinner /> : null}
                {t('orders.diary.return')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  )
}

export function WeekConfirmationCell({
  week,
  busy = false,
  onOpen,
  onRemove,
}: {
  week: DiaryWeekItem
  busy?: boolean | undefined
  onOpen: () => void
  onRemove: () => void
}) {
  const { t } = useTranslation()
  const { user } = useUser()
  const own = week.confirmations.find((item) => item.user.id === user?.id)
  const canRemove = own !== undefined && week.can_remove_confirmation
  const lastComment = [...week.confirmations]
    .reverse()
    .find((item) => item.comment !== null && item.comment.trim() !== '')?.comment
  const comment = own?.comment?.trim() || lastComment || null
  const confirmed = week.confirmations.length > 0

  return (
    <div className="space-y-1">
      {confirmed ? (
        <StatusBadge label={t('orders.diary.weekConfirmed')} tone="success" />
      ) : (
        <span className="text-muted-foreground">—</span>
      )}

      {comment !== null && comment !== '' ? (
        <p className="max-w-[14rem] truncate text-xs text-muted-foreground" title={comment}>
          {comment}
        </p>
      ) : null}

      <div className="flex flex-wrap gap-1">
        {week.can_confirm ? (
          <Button variant="outline" size="sm" disabled={busy} onClick={onOpen}>
            {own !== undefined ? t('orders.diary.editConfirmation') : t('orders.diary.confirmWeek')}
          </Button>
        ) : null}

        {canRemove ? (
          <Button
            variant="ghost"
            size="sm"
            className="text-destructive"
            disabled={busy}
            onClick={onRemove}
          >
            {t('orders.diary.removeConfirmation')}
          </Button>
        ) : null}
      </div>
    </div>
  )
}

export function WeekConfirmationForm({
  week,
  onDone,
}: {
  week: DiaryWeekItem
  onDone: () => void
}) {
  const { t } = useTranslation()
  const { user } = useUser()
  const own = week.confirmations.find((item) => item.user.id === user?.id)
  const ownComment = own?.comment ?? ''
  const [error, setError] = useState<string | null>(null)
  const confirm = useConfirmWeek()
  const actionLabel =
    own !== undefined ? t('orders.diary.editConfirmation') : t('orders.diary.confirmWeek')
  const form = useForm<WeekConfirmationValues>({
    resolver: zodResolver(weekConfirmationSchema),
    defaultValues: { comment: ownComment },
  })

  // Follow a refetched own comment until the user starts editing.
  useEffect(() => {
    if (!form.formState.isDirty && ownComment !== form.getValues('comment')) {
      form.reset({ comment: ownComment })
    }
  }, [ownComment, form])

  const onSubmit = form.handleSubmit(async (values) => {
    setError(null)

    try {
      await confirm.mutateAsync({ weekId: week.id, comment: values.comment })
      toast.success(t('orders.diary.confirmationSaved'))
      onDone()
    } catch (failure) {
      const apiError = toApiError(failure)
      applyFieldErrors(apiError, form.setError, ['comment'] as const)
      setError(apiError.message)
    }
  })

  return (
    <form className="space-y-2" noValidate onSubmit={onSubmit}>
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <p className="text-sm font-medium">{actionLabel}</p>

      <div className="space-y-1">
        <Label htmlFor={`week-confirmation-${week.id}`}>
          {t('orders.diary.confirmationComment')}
        </Label>
        <textarea
          id={`week-confirmation-${week.id}`}
          rows={2}
          maxLength={500}
          className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          {...form.register('comment')}
        />
        <p className="text-xs text-muted-foreground">{t('orders.diary.confirmationHint')}</p>
        <FieldError message={form.formState.errors.comment?.message} />
      </div>

      <div className="flex flex-wrap gap-2">
        <Button type="submit" size="sm" disabled={confirm.isPending}>
          {confirm.isPending ? <Spinner /> : null}
          {own !== undefined ? t('common.save') : t('orders.diary.confirmWeek')}
        </Button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={confirm.isPending}
          onClick={onDone}
        >
          {t('common.cancel')}
        </Button>
      </div>
    </form>
  )
}

export function SchoolCharacteristicSection({ diary }: { diary: DiaryItem }) {
  const { t } = useTranslation()
  const [error, setError] = useState<string | null>(null)
  const [removeOpen, setRemoveOpen] = useState(false)
  const [removeError, setRemoveError] = useState<string | null>(null)
  const fileInput = useRef<HTMLInputElement | null>(null)
  const upload = useUploadSchoolCharacteristicFile()
  const remove = useDeleteSchoolCharacteristicFile()
  const [uploadPercent, setUploadPercent] = useState<number | null>(null)

  const canManage = diary.can_manage_school_characteristic
  const file = diary.school_characteristic_file
  const hasFile = file !== null

  const handleUpload = async (selected: File) => {
    const validation = validateFile(selected, CHARACTERISTIC_FILE_RULES)

    if (validation !== null) {
      setError(validation)
      if (fileInput.current) {
        fileInput.current.value = ''
      }

      return
    }

    setError(null)
    setUploadPercent(0)

    try {
      await upload.mutateAsync({ diaryId: diary.id, file: selected, onProgress: setUploadPercent })
      toast.success(
        hasFile
          ? t('orders.diary.characteristicReplaced')
          : t('orders.diary.characteristicUploaded'),
      )
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      setUploadPercent(null)

      if (fileInput.current) {
        fileInput.current.value = ''
      }
    }
  }

  const handleRemove = async () => {
    setRemoveError(null)

    try {
      await remove.mutateAsync(diary.id)
      toast.success(t('orders.diary.characteristicDeleted'))
      setRemoveOpen(false)
    } catch (failure) {
      setRemoveError(toApiError(failure).message)
    }
  }

  return (
    <section className="space-y-3 rounded-lg border p-4">
      <div>
        <h2 className="text-lg font-semibold">{t('orders.diary.characteristic')}</h2>
        <p className="text-sm text-muted-foreground">{t('orders.diary.characteristicHint')}</p>
      </div>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="flex flex-wrap items-center gap-2 text-sm">
        {file ? (
          <a className="underline" href={file.download_url}>
            {t('orders.diary.downloadCharacteristic')} ({file.file_name})
          </a>
        ) : (
          <span className="text-muted-foreground">
            {t('orders.diary.characteristicNotUploaded')}
          </span>
        )}

        {canManage ? (
          <>
            <input
              ref={fileInput}
              id={`school-characteristic-file-${diary.id}`}
              type="file"
              className="hidden"
              accept=".pdf,.jpg,.jpeg,.png"
              aria-label={
                hasFile
                  ? t('orders.diary.replaceCharacteristic')
                  : t('orders.diary.uploadCharacteristic')
              }
              onChange={(event) => {
                const selected = event.target.files?.[0]

                if (selected) {
                  void handleUpload(selected)
                }
              }}
            />

            <Button
              size="sm"
              variant="outline"
              disabled={upload.isPending}
              onClick={() => fileInput.current?.click()}
            >
              {upload.isPending ? <Spinner /> : null}
              {hasFile
                ? t('orders.diary.replaceCharacteristic')
                : t('orders.diary.uploadCharacteristic')}
              {uploadPercent !== null ? ` ${uploadPercent}%` : null}
            </Button>

            {hasFile ? (
              <Button
                size="sm"
                variant="ghost"
                disabled={remove.isPending}
                onClick={() => {
                  setRemoveError(null)
                  setRemoveOpen(true)
                }}
              >
                {t('orders.diary.deleteCharacteristic')}
              </Button>
            ) : null}
          </>
        ) : null}
      </div>

      <ConfirmDialog
        open={removeOpen}
        onOpenChange={(open) => {
          setRemoveOpen(open)

          if (!open) {
            setRemoveError(null)
          }
        }}
        title={t('orders.diary.confirmDeleteCharacteristicTitle')}
        description={t('orders.diary.confirmDeleteCharacteristicDescription')}
        isPending={remove.isPending}
        errorMessage={removeError ?? undefined}
        onConfirm={() => {
          void handleRemove()
        }}
      />
    </section>
  )
}

export function SubmissionWindowCell({
  week,
  busy = false,
  onOpen,
  onClose,
}: {
  week: DiaryWeekItem
  busy?: boolean | undefined
  onOpen: () => void
  onClose: () => void
}) {
  const { t } = useTranslation()
  const untilMax = week.submission_until_max ?? localIsoDate(7)
  const openUntil = week.submission_open_until
  const extend = openUntil !== null
  const beyondExtensionCap = openUntil !== null && openUntil > untilMax

  return (
    <div className="space-y-1">
      {openUntil !== null ? (
        <p className="text-xs text-muted-foreground">
          {week.is_open_for_submission
            ? t('orders.diary.submissionOpenShort', { date: formatIsoDate(openUntil) })
            : t('orders.diary.extensionExpired', { date: formatIsoDate(openUntil) })}
        </p>
      ) : (
        <p className="text-xs text-muted-foreground">{t('orders.diary.submissionClosedShort')}</p>
      )}

      <div className="flex flex-wrap gap-1">
        {week.can_open_submission && !beyondExtensionCap ? (
          <Button variant="outline" size="sm" disabled={busy} onClick={onOpen}>
            {extend ? t('orders.diary.extendSubmission') : t('orders.diary.openSubmission')}
          </Button>
        ) : null}
        {openUntil !== null && week.can_close_submission ? (
          <Button variant="ghost" size="sm" disabled={busy} onClick={onClose}>
            {t('orders.diary.closeSubmission')}
          </Button>
        ) : null}
      </div>

      {beyondExtensionCap ? (
        <p className="text-xs text-muted-foreground">
          {t('orders.diary.extensionBeyondCap', { date: formatIsoDate(openUntil) })}
        </p>
      ) : null}
    </div>
  )
}

export function SubmissionWindowForm({
  week,
  onDone,
}: {
  week: DiaryWeekItem
  onDone: () => void
}) {
  const { t } = useTranslation()
  const untilMax = week.submission_until_max ?? localIsoDate(7)
  const open = useOpenWeekSubmission()
  const extend = week.submission_open_until !== null
  const untilHintId = `open-until-hint-${week.id}`
  const schema = useMemo(
    () =>
      submissionWindowSchema({
        min: localIsoDate(0),
        max: untilMax,
        current: week.submission_open_until,
      }),
    [untilMax, week.submission_open_until],
  )
  const form = useForm<SubmissionWindowValues>({
    resolver: zodResolver(schema),
    defaultValues: { until: untilMax },
  })
  const until = useWatch({ control: form.control, name: 'until' })
  const [error, setError] = useState<string | null>(null)

  const onSubmit = form.handleSubmit(async (values) => {
    setError(null)

    try {
      await open.mutateAsync({ weekId: week.id, until: values.until })
      toast.success(
        extend ? t('orders.diary.submissionExtended') : t('orders.diary.submissionOpened'),
      )
      onDone()
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  })

  return (
    <form className="space-y-2" noValidate onSubmit={onSubmit}>
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="flex flex-wrap items-end gap-2">
        <div className="space-y-1">
          <Label htmlFor={`open-until-${week.id}`}>
            {extend
              ? t('orders.diary.extendSubmissionUntil')
              : t('orders.diary.openSubmissionUntil')}
          </Label>
          <DateField
            id={`open-until-${week.id}`}
            aria-label={
              extend
                ? t('orders.diary.extendSubmissionUntil')
                : t('orders.diary.openSubmissionUntil')
            }
            value={until}
            min={localIsoDate(0)}
            max={untilMax}
            aria-required
            aria-describedby={untilHintId}
            onChange={(value) => {
              form.setValue('until', value, { shouldDirty: true })
            }}
          />
          <p id={untilHintId} className="text-xs text-muted-foreground">
            {t('orders.diary.maxDays')}
          </p>
          <FieldError message={form.formState.errors.until?.message} />
        </div>

        <Button type="submit" size="sm" disabled={open.isPending}>
          {open.isPending ? <Spinner /> : null}
          {extend ? t('orders.diary.extendSubmission') : t('orders.diary.openSubmission')}
        </Button>
        <Button
          type="button"
          variant="outline"
          size="sm"
          disabled={open.isPending}
          onClick={onDone}
        >
          {t('common.cancel')}
        </Button>
      </div>
    </form>
  )
}
