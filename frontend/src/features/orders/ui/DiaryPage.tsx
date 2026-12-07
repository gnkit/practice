import { Fragment, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { toApiError } from '@/lib/api-error'
import { formatIsoDate, formatIsoDateTime } from '@/lib/dates'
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
import { DiaryPeriodCorrectionDialog } from './DiaryPeriodCorrectionDialog'
import { DiaryReviewerSelect } from './DiaryReviewerSelect'
import {
  useAddDiaryReviewer,
  useCheckWeek,
  useCloseWeekSubmission,
  useConfirmSchoolWeek,
  useDeleteDiaryReviewer,
  useDeleteSchoolCharacteristicFile,
  useDeleteWeekReport,
  useDiary,
  useInviteReviewerByIin,
  useLookupReviewer,
  useOpenWeekSubmission,
  usePublishDiary,
  useRegradeReviewer,
  useRemoveSchoolConfirmation,
  useReturnWeek,
  useSubmitWeek,
  useUpdateDiaryDates,
  useUpdateResource,
  useUpdateReviewerGrade,
  useUpdateWeekComment,
  useUploadSchoolCharacteristicFile,
  useUploadWeekReport,
} from '../model/useOrders'

export function DiaryPage() {
  const { id } = useParams()
  const diaryId = Number(id)
  const { diary, isLoading, error } = useDiary(diaryId)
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
    return <Alert variant="destructive">{error?.message ?? t('orders.diary.notFound')}</Alert>
  }

  const canEditDates =
    diary.can_manage && (!diary.is_period_locked || diary.can_correct_period)
  const isStudentOwner = user?.id === diary.assignment?.student.id

  return (
    <div className="space-y-6">
      <PageHeader
        title={diary.assignment?.student.full_name ?? t('orders.diary.fallbackTitle')}
        description={`${diary.assignment?.order.number ?? ''} · ${
          diary.assignment?.institution.name ?? ''
        }`}
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {diary.can_correct_period ? <DiaryPeriodCorrectionDialog diary={diary} /> : null}
            <Link className="text-sm underline" to="/diaries">
              {t('orders.diary.backToList')}
            </Link>
          </div>
        }
      />

      <div className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">{t('orders.label.period')}</p>
          <p className="text-sm font-medium">
            {formatIsoDate(diary.starts_on)} — {formatIsoDate(diary.ends_on)}
          </p>
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">{t('orders.label.status')}</p>
          <StatusBadge
            label={diaryStatusLabels()[diary.status] ?? diary.status}
            tone={DIARY_STATUS_TONES[diary.status] ?? 'neutral'}
          />
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">{t('orders.diary.result')}</p>
          <p className="text-sm font-medium">
            {diary.final_grade === null ? t('orders.diary.resultNotSet') : diary.final_grade}
          </p>
        </div>
      </div>

      {canEditDates ? (
        <DiaryDatesForm
          key={`${diary.id}-${diary.starts_on}-${diary.ends_on}`}
          diary={diary}
        />
      ) : null}

      {diary.can_manage && !canEditDates ? (
        <p className="text-sm text-muted-foreground">
          {t('orders.diary.datesLocked')}
        </p>
      ) : null}

      <section className="space-y-2">
        <h2 className="text-lg font-semibold">{t('orders.diary.weeks')}</h2>

        <div className="overflow-x-auto rounded-lg border">
          <table className="w-full text-sm">
            <thead className="bg-muted/40 text-left">
              <tr>
                <th className="px-3 py-2">{t('orders.label.no')}</th>
                <th className="px-3 py-2">{t('orders.label.period')}</th>
                <th className="px-3 py-2">{t('orders.label.status')}</th>
                <th className="px-3 py-2">{t('orders.label.student')}</th>
                <th className="px-3 py-2">{t('orders.label.reviewer')}</th>
              </tr>
            </thead>
            <tbody>
              {diary.weeks.map((week) => (
                <Fragment key={week.id}>
                  <tr className="border-t align-top">
                    <td className="px-3 py-2">{week.number}</td>
                    <td className="px-3 py-2">
                      {formatIsoDate(week.starts_on)} — {formatIsoDate(week.ends_on)}
                    </td>
                    <td className="px-3 py-2">
                      <div className="flex flex-wrap gap-1">
                        <StatusBadge
                          label={weekStatusLabels()[week.status] ?? week.status}
                          tone={WEEK_STATUS_TONES[week.status] ?? 'neutral'}
                        />
                        {week.is_overdue ? (
                          <StatusBadge label={t('orders.status.overdue')} tone="danger" />
                        ) : null}
                        {week.school_confirmed ? (
                          <StatusBadge label={t('orders.diary.schoolConfirmed')} tone="success" />
                        ) : null}
                      </div>
                    </td>
                    <td className="px-3 py-2 text-muted-foreground">
                      {week.student_comment ?? '—'}
                    </td>
                    <td className="px-3 py-2 text-muted-foreground">
                      {week.reviewer_comment ?? '—'}
                    </td>
                  </tr>
                  <tr className="border-t bg-muted/10">
                    <td colSpan={5} className="px-3 py-3">
                      <WeekFiles
                        week={week}
                        isStudentOwner={isStudentOwner}
                        canManage={
                          isStudentOwner &&
                          week.status === 'draft' &&
                          week.is_open_for_submission
                        }
                      />
                    </td>
                  </tr>
                </Fragment>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      <SchoolCharacteristicSection key={diary.id} diary={diary} />

      <ReviewersSection diary={diary} />
    </div>
  )
}

export function ReviewersSection({ diary }: { diary: DiaryItem }) {
  const { t } = useTranslation()
  const published = diary.final_grade !== null
  const canCompose = diary.can_manage_reviewers || diary.can_correct_reviewers
  const [addOpen, setAddOpen] = useState(false)
  const [userId, setUserId] = useState('')
  const [compositionReason, setCompositionReason] = useState('')
  const [compositionConfirmed, setCompositionConfirmed] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [tutorOpen, setTutorOpen] = useState(false)
  const [tutorId, setTutorId] = useState('')
  const [tutorReason, setTutorReason] = useState('')
  const [tutorConfirmed, setTutorConfirmed] = useState(false)
  const [tutorError, setTutorError] = useState<string | null>(null)
  const add = useAddDiaryReviewer()
  const updateAssignment = useUpdateResource<AssignmentItem>('assignments')
  const publish = usePublishDiary()
  const lookupMutation = useLookupReviewer()
  const inviteMutation = useInviteReviewerByIin()
  const [inviteOpen, setInviteOpen] = useState(false)
  const [iin, setIin] = useState('')
  const [lookup, setLookup] = useState<ReviewerLookup | null>(null)
  const [inviteError, setInviteError] = useState<string | null>(null)
  const [newUser, setNewUser] = useState({
    last_name: '',
    first_name: '',
    middle_name: '',
    email: '',
    role: 'external_reviewer' as const,
  })

  const resetAddDialog = () => {
    setUserId('')
    setCompositionReason('')
    setCompositionConfirmed(false)
    setError(null)
  }

  const resetTutorDialog = () => {
    setTutorId('')
    setTutorReason('')
    setTutorConfirmed(false)
    setTutorError(null)
  }

  const validateComposition = (reason: string, confirmed: boolean): string | null => {
    if (!published) {
      return null
    }

    if (reason.trim().length < 5) {
      return t('orders.diary.compositionReasonMin')
    }

    if (!confirmed) {
      return t('orders.diary.compositionConfirmRequired')
    }

    return null
  }

  const handleAdd = async () => {
    setError(null)

    if (!userId) {
      setError(t('orders.validation.chooseUser'))
      return
    }

    const invalid = validateComposition(compositionReason, compositionConfirmed)

    if (invalid !== null) {
      setError(invalid)
      return
    }

    try {
      await add.mutateAsync({
        diaryId: diary.id,
        payload: {
          user_id: Number(userId),
          ...(published
            ? { reason: compositionReason.trim(), confirm: true }
            : {}),
        },
      })
      toast.success(t('orders.diary.reviewerAdded'))
      setAddOpen(false)
      resetAddDialog()
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleTutorChange = async () => {
    setTutorError(null)

    if (diary.assignment === null || diary.assignment === undefined) {
      setTutorError(t('orders.diary.notFound'))
      return
    }

    if (!tutorId) {
      setTutorError(t('orders.validation.chooseTutor'))
      return
    }

    const invalid = validateComposition(tutorReason, tutorConfirmed)

    if (invalid !== null) {
      setTutorError(invalid)
      return
    }

    try {
      await updateAssignment.mutateAsync({
        id: diary.assignment.id,
        payload: {
          tutor_id: Number(tutorId),
          ...(published ? { reason: tutorReason.trim(), confirm: true } : {}),
        },
      })
      toast.success(t('orders.diary.changeTutorSuccess'))
      setTutorOpen(false)
      resetTutorDialog()
    } catch (failure) {
      setTutorError(toApiError(failure).message)
    }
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
                setIin('')
                setLookup(null)
                setInviteError(null)
                setNewUser({
                  last_name: '',
                  first_name: '',
                  middle_name: '',
                  email: '',
                  role: 'external_reviewer',
                })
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
            count: diary.pending_reviewers.length,
          })}
        </Alert>
      ) : null}

      {diary.final_grade !== null ? (
        <p className="text-sm">
          {t('orders.diary.publishedResult', { grade: diary.final_grade })}
        </p>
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
          <p className="text-xs text-muted-foreground">
            {t('orders.diary.publishHint')}
          </p>
        </div>
      ) : null}

      <Dialog open={addOpen} onOpenChange={setAddOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('orders.diary.addDialogTitle')}</DialogTitle>
            <DialogDescription>
              {t('orders.diary.addDialogDescription')}
            </DialogDescription>
          </DialogHeader>

          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="space-y-2">
            <DiaryReviewerSelect
              diaryId={diary.id}
              id="reviewer-user"
              label={t('orders.label.user')}
              value={userId}
              placeholder={t('orders.label.choose')}
              onChange={setUserId}
            />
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
                  value={compositionReason}
                  onChange={(event) => setCompositionReason(event.target.value)}
                />
              </div>
              <label className="flex items-start gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={compositionConfirmed}
                  onChange={(event) => setCompositionConfirmed(event.target.checked)}
                />
                {t('orders.diary.compositionConfirm')}
              </label>
            </>
          ) : null}

          <DialogFooter>
            <Button variant="outline" onClick={() => setAddOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button disabled={add.isPending} onClick={() => void handleAdd()}>
              {add.isPending ? <Spinner /> : null}
              {t('orders.diary.add')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={tutorOpen} onOpenChange={setTutorOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('orders.diary.changeTutorTitle')}</DialogTitle>
            <DialogDescription>
              {t('orders.diary.changeTutorDescription')}
            </DialogDescription>
          </DialogHeader>

          {tutorError ? <Alert variant="destructive">{tutorError}</Alert> : null}

          <RemoteSelect
            id="diary-tutor"
            label={t('orders.label.tutor')}
            value={tutorId}
            placeholder={t('orders.validation.chooseTutor')}
            queryKey="teachers"
            load={loadTeacherOptions}
            initialLabel={diary.assignment?.tutor?.full_name}
            onChange={setTutorId}
          />

          {published ? (
            <>
              <div className="space-y-2">
                <Label htmlFor="tutor-reason">{t('orders.diary.compositionReason')}</Label>
                <textarea
                  id="tutor-reason"
                  rows={2}
                  maxLength={500}
                  className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                  value={tutorReason}
                  onChange={(event) => setTutorReason(event.target.value)}
                />
              </div>
              <label className="flex items-start gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={tutorConfirmed}
                  onChange={(event) => setTutorConfirmed(event.target.checked)}
                />
                {t('orders.diary.compositionConfirm')}
              </label>
            </>
          ) : null}

          <DialogFooter>
            <Button variant="outline" onClick={() => setTutorOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button
              disabled={updateAssignment.isPending}
              onClick={() => void handleTutorChange()}
            >
              {updateAssignment.isPending ? <Spinner /> : null}
              {t('orders.diary.changeTutor')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('orders.diary.inviteDialogTitle')}</DialogTitle>
            <DialogDescription>
              {t('orders.diary.inviteDialogDescription')}
            </DialogDescription>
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
                  setIin(event.target.value)
                  setLookup(null)
                }}
              />
              <Button
                type="button"
                variant="outline"
                disabled={lookupMutation.isPending || iin.length !== 12}
                onClick={() => {
                  setInviteError(null)

                  lookupMutation
                    .mutateAsync({ diaryId: diary.id, iin })
                    .then(setLookup)
                    .catch((failure) => setInviteError(toApiError(failure).message))
                }}
              >
                {lookupMutation.isPending ? <Spinner /> : null}
                {t('orders.diary.find')}
              </Button>
            </div>
          </div>

          {lookup?.found ? (
            <div className="space-y-2 rounded-md border p-3 text-sm">
              <p className="font-medium">{lookup.user?.full_name}</p>
              <p className="text-muted-foreground">{lookup.user?.role_label}</p>

              {lookup.already_reviewer ? (
                <Alert>{t('orders.diary.alreadyReviewer')}</Alert>
              ) : lookup.can_add ? (
                <Button
                  disabled={inviteMutation.isPending}
                  onClick={() => {
                    setInviteError(null)

                    inviteMutation
                      .mutateAsync({ diaryId: diary.id, payload: { iin } })
                      .then(() => {
                        toast.success(t('orders.diary.reviewerAdded'))
                        setInviteOpen(false)
                      })
                      .catch((failure) => setInviteError(toApiError(failure).message))
                  }}
                >
                  {inviteMutation.isPending ? <Spinner /> : null}
                  {t('orders.diary.add')}
                </Button>
              ) : (
                <Alert>{t('orders.diary.cannotBeExternal')}</Alert>
              )}
            </div>
          ) : lookup !== null ? (
            <div className="space-y-3 rounded-md border p-3">
              <p className="text-sm text-muted-foreground">
                {t('orders.diary.userNotFound')}
              </p>

              <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                  <Label htmlFor="reviewer-last-name">{t('orders.diary.lastName')}</Label>
                  <Input
                    id="reviewer-last-name"
                    value={newUser.last_name}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, last_name: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="reviewer-first-name">{t('orders.diary.firstName')}</Label>
                  <Input
                    id="reviewer-first-name"
                    value={newUser.first_name}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, first_name: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="reviewer-middle-name">{t('orders.diary.middleName')}</Label>
                  <Input
                    id="reviewer-middle-name"
                    value={newUser.middle_name}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, middle_name: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="reviewer-email">{t('common.email')}</Label>
                  <Input
                    id="reviewer-email"
                    type="email"
                    value={newUser.email}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, email: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1 sm:col-span-2">
                  <Label htmlFor="reviewer-new-role">{t('orders.label.role')}</Label>
                  <p className="text-sm text-muted-foreground">
                    {t('orders.diary.externalReviewer')}
                  </p>
                </div>
              </div>

              <Button
                disabled={inviteMutation.isPending}
                onClick={() => {
                  setInviteError(null)

                  inviteMutation
                    .mutateAsync({
                      diaryId: diary.id,
                      payload: {
                        iin,
                        role: newUser.role,
                        email: newUser.email,
                        last_name: newUser.last_name,
                        first_name: newUser.first_name,
                        middle_name: newUser.middle_name,
                      },
                    })
                    .then((result) => {
                      toast.success(
                        result.delivery === 'email'
                          ? t('orders.diary.linkSent')
                          : t('orders.diary.reviewerAdded'),
                      )
                      setInviteOpen(false)
                    })
                    .catch((failure) => setInviteError(toApiError(failure).message))
                }}
              >
                {inviteMutation.isPending ? <Spinner /> : null}
                {t('orders.diary.createAndInvite')}
              </Button>
            </div>
          ) : null}

          <DialogFooter>
            <Button variant="outline" onClick={() => setInviteOpen(false)}>
              {t('orders.diary.close')}
            </Button>
          </DialogFooter>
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
  canChangeTutor?: boolean
  onChangeTutor?: () => void
  allWeeksChecked: boolean
  isPublished: boolean
}) {
  const { t } = useTranslation()
  const { user } = useUser()
  const [grade, setGrade] = useState(reviewer.grade === null ? '' : String(reviewer.grade))
  const [regradeOpen, setRegradeOpen] = useState(false)
  const [regradeValue, setRegradeValue] = useState(
    reviewer.grade === null ? '' : String(reviewer.grade),
  )
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [removeOpen, setRemoveOpen] = useState(false)
  const [removeError, setRemoveError] = useState<string | null>(null)
  const [removeReason, setRemoveReason] = useState('')
  const [removeConfirmed, setRemoveConfirmed] = useState(false)
  const update = useUpdateReviewerGrade()
  const regrade = useRegradeReviewer()
  const remove = useDeleteDiaryReviewer()

  const isOwnReviewer = user?.id === reviewer.user?.id
  const isTutor = reviewer.role === 'tutor'
  const showGateHint = !allWeeksChecked && isOwnReviewer && !isPublished

  const saveGrade = async () => {
    setError(null)

    const parsed = grade === '' ? null : Number(grade)

    if (parsed !== null && (!Number.isInteger(parsed) || parsed < 0 || parsed > 100)) {
      setError(t('orders.validation.gradeRange'))
      return
    }

    try {
      await update.mutateAsync({ reviewerId: reviewer.id, grade: parsed })
      toast.success(t('orders.diary.gradeSaved'))
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleRegrade = async () => {
    setError(null)

    const parsed = Number(regradeValue)

    if (!Number.isInteger(parsed) || parsed < 0 || parsed > 100) {
      setError(t('orders.validation.gradeRange'))
      return
    }

    if (reason.trim().length < 5) {
      setError(t('orders.validation.regradeReasonMin'))
      return
    }

    try {
      await regrade.mutateAsync({
        reviewerId: reviewer.id,
        payload: { grade: parsed, reason },
      })
      toast.success(t('orders.diary.gradeChanged'))
      setRegradeOpen(false)
      setReason('')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleRemove = async () => {
    setRemoveError(null)

    if (isPublished) {
      if (removeReason.trim().length < 5) {
        setRemoveError(t('orders.diary.compositionReasonMin'))
        return
      }

      if (!removeConfirmed) {
        setRemoveError(t('orders.diary.compositionConfirmRequired'))
        return
      }
    }

    try {
      await remove.mutateAsync({
        reviewerId: reviewer.id,
        ...(isPublished
          ? { payload: { reason: removeReason.trim(), confirm: true } }
          : {}),
      })
      toast.success(t('orders.diary.reviewerRemoved'))
      setRemoveOpen(false)
      setRemoveReason('')
      setRemoveConfirmed(false)
    } catch (failure) {
      setRemoveError(toApiError(failure).message)
    }
  }

  return (
    <>
      <tr className="border-t align-top">
        <td className="px-3 py-2">
          {reviewer.role_label || reviewerRoleLabels()[reviewer.role] || reviewer.role}
        </td>
        <td className="px-3 py-2">{reviewer.user?.full_name ?? '—'}</td>
        <td className="px-3 py-2">
          {reviewer.can_grade ? (
            <div className="flex items-center gap-2">
              <Input
                type="number"
                min={0}
                max={100}
                className="w-24"
                aria-label={t('orders.label.grade')}
                value={grade}
                onChange={(event) => setGrade(event.target.value)}
              />
              <Button size="sm" variant="outline" onClick={() => void saveGrade()}>
                {t('common.save')}
              </Button>
            </div>
          ) : showGateHint ? (
            <div className="space-y-1">
              <Input
                type="number"
                min={0}
                max={100}
                className="w-24"
                aria-label={t('orders.label.grade')}
                value={grade}
                disabled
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
              <Button
                size="sm"
                variant="outline"
                onClick={() => {
                  setError(null)
                  setRegradeValue(reviewer.grade === null ? '' : String(reviewer.grade))
                  setRegradeOpen(true)
                }}
              >
                {t('orders.diary.regrade')}
              </Button>
            ) : null}

            {canManage && !isTutor ? (
              <Button
                size="sm"
                variant="ghost"
                onClick={() => {
                  setRemoveError(null)
                  setRemoveReason('')
                  setRemoveConfirmed(false)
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
      {error ? (
        <tr>
          <td colSpan={4} className="px-3 pb-2">
            <Alert variant="destructive">{error}</Alert>
          </td>
        </tr>
      ) : null}

      <ConfirmDialog
        open={removeOpen}
        onOpenChange={(open) => {
          setRemoveOpen(open)

          if (!open) {
            setRemoveError(null)
            setRemoveReason('')
            setRemoveConfirmed(false)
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
                value={removeReason}
                onChange={(event) => setRemoveReason(event.target.value)}
              />
            </div>
            <label className="flex items-start gap-2 text-sm">
              <input
                type="checkbox"
                checked={removeConfirmed}
                onChange={(event) => setRemoveConfirmed(event.target.checked)}
              />
              {t('orders.diary.compositionConfirm')}
            </label>
          </>
        ) : null}
      </ConfirmDialog>

      <Dialog open={regradeOpen} onOpenChange={setRegradeOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('orders.diary.regradeTitle')}</DialogTitle>
            <DialogDescription>
              {t('orders.diary.regradeDescription')}
            </DialogDescription>
          </DialogHeader>

          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor={`regrade-${reviewer.id}`}>{t('orders.label.grade')}</Label>
            <Input
              id={`regrade-${reviewer.id}`}
              type="number"
              min={0}
              max={100}
              value={regradeValue}
              onChange={(event) => setRegradeValue(event.target.value)}
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor={`reason-${reviewer.id}`}>{t('orders.diary.reason')}</Label>
            <textarea
              id={`reason-${reviewer.id}`}
              rows={2}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setRegradeOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button disabled={regrade.isPending} onClick={() => void handleRegrade()}>
              {regrade.isPending ? <Spinner /> : null}
              {t('orders.diary.regrade')}
            </Button>
          </DialogFooter>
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
  const [comment, setComment] = useState(week.student_comment ?? '')
  const [error, setError] = useState<string | null>(null)
  const [removeOpen, setRemoveOpen] = useState(false)
  const [removeError, setRemoveError] = useState<string | null>(null)
  const fileInput = useRef<HTMLInputElement | null>(null)

  const upload = useUploadWeekReport()
  const remove = useDeleteWeekReport()
  const submit = useSubmitWeek()
  const commentMutation = useUpdateWeekComment()

  const hasReport = week.report !== null

  const handleUpload = async (file: File) => {
    setError(null)

    try {
      await upload.mutateAsync({ weekId: week.id, file })
      toast.success(hasReport ? t('orders.diary.reportReplaced') : t('orders.diary.reportUploaded'))
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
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

  const saveComment = async () => {
    setError(null)

    try {
      await commentMutation.mutateAsync({ weekId: week.id, comment })
      toast.success(t('orders.diary.commentSaved'))
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-3">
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

          <div className="space-y-1">
            <Label htmlFor={`week-comment-${week.id}`}>{t('orders.diary.studentComment')}</Label>
            <textarea
              id={`week-comment-${week.id}`}
              rows={2}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={comment}
              onChange={(event) => setComment(event.target.value)}
            />
            <Button
              variant="outline"
              size="sm"
              disabled={commentMutation.isPending || comment === (week.student_comment ?? '')}
              onClick={() => void saveComment()}
            >
              {commentMutation.isPending ? <Spinner /> : null}
              {t('orders.diary.saveComment')}
            </Button>
          </div>

          {!hasReport ? (
            <p className="text-xs text-muted-foreground">
              {t('orders.diary.reportNeeded')}
            </p>
          ) : null}
        </div>
      ) : null}

      {week.can_open_submission ? <OpenSubmissionControl week={week} /> : null}

      {(week.status === 'submitted' && week.can_review) || week.can_return ? (
        <ReviewControls week={week} />
      ) : null}

      <SchoolConfirmationControls week={week} />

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
  const [comment, setComment] = useState('')
  const returnMax = week.return_until_max ?? localIsoDate(7)
  const [until, setUntil] = useState(returnMax)
  const check = useCheckWeek()
  const returnMutation = useReturnWeek()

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
    setComment('')
    setUntil(returnMax)
    setReturnOpen(true)
  }

  const handleReturn = async () => {
    setReturnError(null)

    if (comment.trim().length < 5) {
      setReturnError(t('orders.validation.returnCommentMin'))
      return
    }

    try {
      await returnMutation.mutateAsync({
        weekId: week.id,
        payload: { reviewer_comment: comment, until },
      })
      toast.success(t('orders.diary.weekReturned'))
      setReturnOpen(false)
      setComment('')
    } catch (failure) {
      setReturnError(toApiError(failure).message)
    }
  }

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
          <DialogHeader>
            <DialogTitle>{t('orders.diary.returnDialogTitle')}</DialogTitle>
            <DialogDescription>
              {t('orders.diary.returnDialogDescription')}
            </DialogDescription>
          </DialogHeader>

          {returnError ? <Alert variant="destructive">{returnError}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor={`return-comment-${week.id}`}>{t('orders.diary.whatToFix')}</Label>
            <textarea
              id={`return-comment-${week.id}`}
              rows={3}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={comment}
              onChange={(event) => setComment(event.target.value)}
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor={`return-until-${week.id}`}>{t('orders.diary.returnDeadline')}</Label>
            <Input
              id={`return-until-${week.id}`}
              type="date"
              value={until}
              max={returnMax}
              onChange={(event) => setUntil(event.target.value)}
            />
            <p className="text-xs text-muted-foreground">
              {t('orders.diary.returnDeadlineHint')}
            </p>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setReturnOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button disabled={returnMutation.isPending} onClick={() => void handleReturn()}>
              {returnMutation.isPending ? <Spinner /> : null}
              {t('orders.diary.return')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}

export function SchoolConfirmationControls({ week }: { week: DiaryWeekItem }) {
  const { t } = useTranslation()
  const { user } = useUser()
  const [open, setOpen] = useState(false)
  const [comment, setComment] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [removeOpen, setRemoveOpen] = useState(false)
  const [removeError, setRemoveError] = useState<string | null>(null)
  const confirm = useConfirmSchoolWeek()
  const remove = useRemoveSchoolConfirmation()

  const own = week.school_confirmations.find((item) => item.user.id === user?.id)
  const canRemove = own !== undefined && week.can_remove_school_confirmation
  const actionLabel = own
    ? t('orders.diary.editConfirmation')
    : t('orders.diary.confirmSchool')

  if (week.school_confirmations.length === 0 && !week.can_confirm_school) {
    return null
  }

  const openDialog = () => {
    setError(null)
    setComment(own?.comment ?? '')
    setOpen(true)
  }

  const handleConfirm = async () => {
    setError(null)

    try {
      await confirm.mutateAsync({ weekId: week.id, comment })
      toast.success(t('orders.diary.confirmationSaved'))
      setOpen(false)
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleRemove = async () => {
    setRemoveError(null)

    try {
      await remove.mutateAsync(week.id)
      toast.success(t('orders.diary.confirmationRemoved'))
      setRemoveOpen(false)
    } catch (failure) {
      setRemoveError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-2 rounded-md border border-dashed p-3">
      {error && !open ? <Alert variant="destructive">{error}</Alert> : null}

      {week.school_confirmations.length > 0 ? (
        <div className="space-y-1">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">
            {t('orders.diary.confirmations')}
          </p>
          <ul className="space-y-1 text-sm">
            {week.school_confirmations.map((confirmation) => (
              <li key={confirmation.id}>
                <span className="font-medium">{confirmation.user.full_name}</span>
                {confirmation.comment ? ` — ${confirmation.comment}` : ''}
                {confirmation.created_at ? (
                  <span className="ml-2 text-xs text-muted-foreground">
                    {formatIsoDateTime(confirmation.created_at)}
                  </span>
                ) : null}
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      {week.can_confirm_school || canRemove ? (
        <div className="flex flex-wrap gap-2">
          {week.can_confirm_school ? (
            <Button size="sm" variant="outline" onClick={openDialog}>
              {actionLabel}
            </Button>
          ) : null}

          {canRemove ? (
            <Button
              size="sm"
              variant="ghost"
              disabled={remove.isPending}
              onClick={() => {
                setRemoveError(null)
                setRemoveOpen(true)
              }}
            >
              {t('orders.diary.removeConfirmation')}
            </Button>
          ) : null}
        </div>
      ) : null}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{actionLabel}</DialogTitle>
            <DialogDescription>{t('orders.diary.confirmationHint')}</DialogDescription>
          </DialogHeader>

          {error && open ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor={`school-confirmation-${week.id}`}>
              {t('orders.diary.confirmationComment')}
            </Label>
            <textarea
              id={`school-confirmation-${week.id}`}
              rows={3}
              maxLength={1000}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={comment}
              onChange={(event) => setComment(event.target.value)}
            />
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setOpen(false)}>
              {t('common.cancel')}
            </Button>
            <Button disabled={confirm.isPending} onClick={() => void handleConfirm()}>
              {confirm.isPending ? <Spinner /> : null}
              {actionLabel}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <ConfirmDialog
        open={removeOpen}
        onOpenChange={(next) => {
          setRemoveOpen(next)

          if (!next) {
            setRemoveError(null)
          }
        }}
        title={t('orders.diary.confirmRemoveConfirmationTitle')}
        description={t('orders.diary.confirmRemoveConfirmationDescription')}
        isPending={remove.isPending}
        errorMessage={removeError ?? undefined}
        onConfirm={() => {
          void handleRemove()
        }}
      />
    </div>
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

  const canManage = diary.can_manage_school_characteristic
  const file = diary.school_characteristic_file
  const hasFile = file !== null

  const handleUpload = async (selected: File) => {
    setError(null)

    try {
      await upload.mutateAsync({ diaryId: diary.id, file: selected })
      toast.success(
        hasFile
          ? t('orders.diary.characteristicReplaced')
          : t('orders.diary.characteristicUploaded'),
      )
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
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
          <span className="text-muted-foreground">{t('orders.diary.characteristicNotUploaded')}</span>
        )}

        {canManage ? (
          <>
            <input
              ref={fileInput}
              id={`school-characteristic-file-${diary.id}`}
              type="file"
              className="hidden"
              accept=".pdf,.jpg,.jpeg,.png"
              aria-label={hasFile ? t('orders.diary.replaceCharacteristic') : t('orders.diary.uploadCharacteristic')}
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

function localIsoDate(offsetDays: number): string {
  const date = new Date()
  date.setDate(date.getDate() + offsetDays)

  const pad = (value: number) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

export function OpenSubmissionControl({ week }: { week: DiaryWeekItem }) {
  const { t } = useTranslation()
  // The server owns "today + 7" in Asia/Almaty; the browser clock is only a
  // fallback for old payloads.
  const untilMax = week.submission_until_max ?? localIsoDate(7)
  const [until, setUntil] = useState(untilMax)
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const open = useOpenWeekSubmission()
  const close = useCloseWeekSubmission()

  const openUntil = week.submission_open_until
  const extend = openUntil !== null
  // An active window can be older than the one-week extension cap (legacy
  // data). It cannot be extended without shortening, so guide the actor to
  // the close + open flow instead of showing an impossible form.
  const beyondExtensionCap = openUntil !== null && openUntil > untilMax
  const reasonHintId = `open-reason-hint-${week.id}`
  const untilHintId = `open-until-hint-${week.id}`

  const handleOpen = async () => {
    setError(null)

    if (!until) {
      setError(t('orders.validation.submissionUntilRequired'))
      return
    }

    if (until < localIsoDate(0)) {
      setError(t('orders.validation.submissionUntilPast'))
      return
    }

    if (openUntil !== null && until < openUntil) {
      setError(t('orders.validation.submissionUntilShrink'))
      return
    }

    if (reason.trim().length < 5) {
      setError(t('orders.validation.submissionReasonMin'))
      return
    }

    try {
      await open.mutateAsync({ weekId: week.id, until, reason: reason.trim() })
      toast.success(
        extend
          ? t('orders.diary.submissionExtended')
          : t('orders.diary.submissionOpened'),
      )
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleClose = async () => {
    setError(null)

    try {
      await close.mutateAsync(week.id)
      toast.success(t('orders.diary.submissionClosed'))
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-2 rounded-md border border-dashed p-3">
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      {openUntil ? (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          {week.is_open_for_submission ? (
            <span>
              {t('orders.diary.submissionOpenShort', {
                date: formatIsoDate(openUntil),
              })}
            </span>
          ) : (
            <span className="text-muted-foreground">
              {t('orders.diary.extensionExpired', {
                date: formatIsoDate(openUntil),
              })}
            </span>
          )}
          {week.can_close_submission ? (
            <Button
              variant="ghost"
              size="sm"
              disabled={close.isPending}
              onClick={() => void handleClose()}
            >
              {close.isPending ? <Spinner /> : null}
              {t('orders.diary.closeSubmission')}
            </Button>
          ) : null}
        </div>
      ) : null}

      {beyondExtensionCap ? (
        <p className="text-xs text-muted-foreground">
          {t('orders.diary.extensionBeyondCap', { date: formatIsoDate(openUntil) })}
        </p>
      ) : null}

      {week.can_open_submission && !beyondExtensionCap ? (
        <div className="space-y-3">
          <div className="flex flex-wrap items-end gap-2">
            <div className="space-y-1">
              <Label htmlFor={`open-until-${week.id}`}>
                {extend
                  ? t('orders.diary.extendSubmissionUntil')
                  : t('orders.diary.openSubmissionUntil')}
              </Label>
              <Input
                id={`open-until-${week.id}`}
                type="date"
                value={until}
                min={localIsoDate(0)}
                max={untilMax}
                aria-required="true"
                aria-describedby={untilHintId}
                onChange={(event) => setUntil(event.target.value)}
              />
              <p id={untilHintId} className="text-xs text-muted-foreground">
                {t('orders.diary.maxDays')}
              </p>
            </div>
          </div>

          <div className="space-y-1">
            <Label htmlFor={`open-reason-${week.id}`}>
              {t('orders.diary.submissionReason')}
            </Label>
            <textarea
              id={`open-reason-${week.id}`}
              rows={2}
              maxLength={500}
              aria-required="true"
              aria-describedby={reasonHintId}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
            <p id={reasonHintId} className="text-xs text-muted-foreground">
              {t('orders.diary.submissionReasonHint')}
            </p>
          </div>

          <Button size="sm" disabled={open.isPending} onClick={() => void handleOpen()}>
            {open.isPending ? <Spinner /> : null}
            {extend
              ? t('orders.diary.extendSubmission')
              : t('orders.diary.openSubmission')}
          </Button>
        </div>
      ) : null}
    </div>
  )
}

function DiaryDatesForm({ diary }: { diary: DiaryItem }) {
  const { t } = useTranslation()
  const [startsOn, setStartsOn] = useState(diary.starts_on)
  const [endsOn, setEndsOn] = useState(diary.ends_on)
  const [error, setError] = useState<string | null>(null)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const mutation = useUpdateDiaryDates()
  const locked = diary.is_period_locked

  const changed = startsOn !== diary.starts_on || endsOn !== diary.ends_on

  const requestSave = () => {
    setError(null)

    if (!changed) {
      return
    }

    if (endsOn < startsOn) {
      setError(t('orders.validation.endBeforeStart'))
      return
    }

    setConfirmOpen(true)
  }

  const save = async () => {
    setError(null)

    try {
      await mutation.mutateAsync({ id: diary.id, payload: { starts_on: startsOn, ends_on: endsOn } })
      toast.success(t('orders.diary.periodUpdated'))
      setConfirmOpen(false)
    } catch (failure) {
      setError(toApiError(failure).message)
      setConfirmOpen(false)
    }
  }

  return (
    <section className="space-y-3 rounded-lg border p-4">
      <h2 className="text-lg font-semibold">{t('orders.diary.periodFormTitle')}</h2>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      {locked ? (
        <p className="text-sm text-muted-foreground">{t('orders.diary.periodLockedHint')}</p>
      ) : null}

      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <Label htmlFor="diary-starts">{t('orders.label.from')}</Label>
          <Input
            id="diary-starts"
            type="date"
            value={startsOn}
            onChange={(event) => setStartsOn(event.target.value)}
          />
        </div>
        <div className="space-y-1">
          <Label htmlFor="diary-ends">{t('orders.label.to')}</Label>
          <Input
            id="diary-ends"
            type="date"
            value={endsOn}
            onChange={(event) => setEndsOn(event.target.value)}
          />
        </div>
        <Button onClick={requestSave} disabled={mutation.isPending || !changed}>
          {mutation.isPending ? <Spinner /> : null}
          {t('orders.diary.savePeriod')}
        </Button>
      </div>

      <ConfirmDialog
        open={confirmOpen}
        onOpenChange={setConfirmOpen}
        title={t('orders.diary.periodConfirmTitle')}
        description={
          locked
            ? t('orders.diary.periodConfirmLockedDescription')
            : t('orders.diary.periodConfirmDescription')
        }
        confirmLabel={t('common.save')}
        isPending={mutation.isPending}
        onConfirm={() => {
          void save()
        }}
      />
    </section>
  )
}
