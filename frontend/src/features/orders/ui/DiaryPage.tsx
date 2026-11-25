import { Fragment, useRef, useState } from 'react'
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
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { useUsers } from '@/features/users/model/useUsers'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { PageHeader } from '@/shared/ui/PageHeader'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import type {
  DiaryItem,
  DiaryReviewerItem,
  DiaryWeekItem,
  ReviewerLookup,
} from '../api/ordersApi'
import {
  DIARY_STATUS_LABELS,
  DIARY_STATUS_TONES,
  REVIEWER_ROLE_LABELS,
  WEEK_STATUS_LABELS,
  WEEK_STATUS_TONES,
} from '../model/labels'
import {
  useAddDiaryReviewer,
  useCheckWeek,
  useCloseWeekSubmission,
  useDeleteDiaryReviewer,
  useDeleteWeekExplanation,
  useDeleteWeekReport,
  useDiary,
  useInviteReviewerByIin,
  useLookupReviewer,
  useOpenWeekSubmission,
  usePublishDiary,
  useRegradeReviewer,
  useReturnWeek,
  useSubmitWeek,
  useUpdateDiaryDates,
  useUpdateReviewerGrade,
  useUpdateWeekComment,
  useUploadWeekExplanation,
  useUploadWeekReport,
} from '../model/useOrders'

export function DiaryPage() {
  const { id } = useParams()
  const diaryId = Number(id)
  const { diary, isLoading, error } = useDiary(diaryId)
  const { user } = useUser()
  const permissions = user?.permissions ?? []
  const canManage = can(permissions, PERMISSIONS.diariesManage)
  const canManagePast = can(permissions, PERMISSIONS.diariesManagePastSubmission)

  if (isLoading) {
    return (
      <p className="flex items-center gap-2 text-sm text-muted-foreground">
        <Spinner />
        Загрузка дневника…
      </p>
    )
  }

  if (error || !diary) {
    return <Alert variant="destructive">{error?.message ?? 'Дневник не найден.'}</Alert>
  }

  const hasSubmittedWeeks = diary.weeks.some((week) => week.status !== 'draft')
  const canEditDates = canManage && (!hasSubmittedWeeks || canManagePast)
  const isStudentOwner = user?.id === diary.assignment?.student.id

  return (
    <div className="space-y-6">
      <PageHeader
        title={diary.assignment?.student.full_name ?? 'Дневник'}
        description={`${diary.assignment?.order.number ?? ''} · ${
          diary.assignment?.institution.name ?? ''
        }`}
        actions={
          <Link className="text-sm underline" to="/diaries">
            К списку
          </Link>
        }
      />

      <div className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Период</p>
          <p className="text-sm font-medium">
            {formatIsoDate(diary.starts_on)} — {formatIsoDate(diary.ends_on)}
          </p>
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Статус</p>
          <StatusBadge
            label={DIARY_STATUS_LABELS[diary.status] ?? diary.status}
            tone={DIARY_STATUS_TONES[diary.status] ?? 'neutral'}
          />
        </div>
        <div className="rounded-lg border p-3">
          <p className="text-xs uppercase tracking-wide text-muted-foreground">Итог</p>
          <p className="text-sm font-medium">
            {diary.final_grade === null ? 'не выставлен' : diary.final_grade}
          </p>
        </div>
      </div>

      {canEditDates ? (
        <DiaryDatesForm
          key={`${diary.id}-${diary.starts_on}-${diary.ends_on}`}
          diary={diary}
        />
      ) : null}

      {canManage && !canEditDates ? (
        <p className="text-sm text-muted-foreground">
          После первой сдачи даты может менять только администратор.
        </p>
      ) : null}

      <section className="space-y-2">
        <h2 className="text-lg font-semibold">Недели</h2>

        <div className="overflow-x-auto rounded-lg border">
          <table className="w-full text-sm">
            <thead className="bg-muted/40 text-left">
              <tr>
                <th className="px-3 py-2">№</th>
                <th className="px-3 py-2">Период</th>
                <th className="px-3 py-2">Статус</th>
                <th className="px-3 py-2">Студент</th>
                <th className="px-3 py-2">Проверяющий</th>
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
                          label={WEEK_STATUS_LABELS[week.status] ?? week.status}
                          tone={WEEK_STATUS_TONES[week.status] ?? 'neutral'}
                        />
                        {week.is_overdue ? (
                          <StatusBadge label="Просрочена" tone="danger" />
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
                        canOpenSubmission={
                          canManage &&
                          week.status === 'draft' &&
                          (week.submission_state === 'closed' ||
                            week.submission_open_until !== null)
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

      <ReviewersSection diary={diary} />
    </div>
  )
}

function ReviewersSection({ diary }: { diary: DiaryItem }) {
  const [addOpen, setAddOpen] = useState(false)
  const [userId, setUserId] = useState('')
  const [error, setError] = useState<string | null>(null)
  const add = useAddDiaryReviewer()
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
    role: 'subject_teacher' as 'subject_teacher' | 'class_teacher',
  })
  const { rows: users } = useUsers({ perPage: 100 }, { enabled: diary.can_manage_reviewers })

  const candidates = users.filter((user) =>
    user.roles.some((item) => ['teacher', 'subject_teacher', 'class_teacher'].includes(item)),
  )

  const handleAdd = async () => {
    setError(null)

    if (!userId) {
      setError('Выберите пользователя.')
      return
    }

    try {
      await add.mutateAsync({
        diaryId: diary.id,
        payload: { user_id: Number(userId) },
      })
      toast.success('Оценивающий добавлен.')
      setAddOpen(false)
      setUserId('')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handlePublish = async () => {
    setError(null)

    try {
      await publish.mutateAsync(diary.id)
      toast.success('Итог опубликован.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <section className="space-y-2">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-semibold">Оценивающие</h2>

        <div className="flex flex-wrap gap-2">
          {diary.can_manage_reviewers ? (
            <Button
              variant="outline"
              size="sm"
              onClick={() => {
                setError(null)
                setAddOpen(true)
              }}
            >
              Добавить оценивающего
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
                  role: 'subject_teacher',
                })
                setInviteOpen(true)
              }}
            >
              Пригласить оценивающего
            </Button>
          ) : null}
        </div>
      </div>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="rounded-lg border">
        <table className="w-full text-sm">
          <thead className="bg-muted/40 text-left">
            <tr>
              <th className="px-3 py-2">Роль</th>
              <th className="px-3 py-2">Пользователь</th>
              <th className="px-3 py-2">Оценка</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {diary.reviewers.map((reviewer) => (
              <ReviewerRow
                key={reviewer.id}
                reviewer={reviewer}
                canManage={diary.can_manage_reviewers}
              />
            ))}
          </tbody>
        </table>
      </div>

      {diary.final_grade !== null ? (
        <p className="text-sm">
          Итог опубликован: <span className="font-medium">{diary.final_grade}</span>
        </p>
      ) : diary.can_manage_reviewers ? (
        <div className="space-y-2 rounded-lg border p-3">
          {diary.publish_blockers.length === 0 ? (
            <p className="text-sm text-muted-foreground">Всё готово к публикации.</p>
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
            Опубликовать итог
          </Button>
          <p className="text-xs text-muted-foreground">
            Итог — среднее по оценкам. После публикации состав и оценки блокируются.
          </p>
        </div>
      ) : null}

      <Dialog open={addOpen} onOpenChange={setAddOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Добавить оценивающего</DialogTitle>
            <DialogDescription>
              Тьютор добавляется автоматически. Здесь можно добавить предметника,
              класрука или другого проверяющего.
            </DialogDescription>
          </DialogHeader>

          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor="reviewer-user">Пользователь</Label>
            <Select
              id="reviewer-user"
              value={userId}
              onChange={(event) => setUserId(event.target.value)}
            >
              <option value="">Выберите</option>
              {candidates.map((user) => (
                <option key={user.id} value={user.id}>
                  {user.full_name} · {user.roles.join(', ')}
                </option>
              ))}
            </Select>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setAddOpen(false)}>
              Отмена
            </Button>
            <Button disabled={add.isPending} onClick={() => void handleAdd()}>
              {add.isPending ? <Spinner /> : null}
              Добавить
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={inviteOpen} onOpenChange={setInviteOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Пригласить оценивающего</DialogTitle>
            <DialogDescription>
              Введите ИИН. Если преподаватель уже есть в системе, он добавится сразу.
              Если нет — заполните данные и мы отправим ссылку на email.
            </DialogDescription>
          </DialogHeader>

          {inviteError ? <Alert variant="destructive">{inviteError}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor="reviewer-iin">ИИН</Label>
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
                Найти
              </Button>
            </div>
          </div>

          {lookup?.found ? (
            <div className="space-y-2 rounded-md border p-3 text-sm">
              <p className="font-medium">{lookup.user?.full_name}</p>
              <p className="text-muted-foreground">{lookup.user?.role_label}</p>

              {lookup.already_reviewer ? (
                <Alert>Пользователь уже добавлен в оценивающие.</Alert>
              ) : lookup.can_add ? (
                <Button
                  disabled={inviteMutation.isPending}
                  onClick={() => {
                    setInviteError(null)

                    inviteMutation
                      .mutateAsync({ diaryId: diary.id, payload: { iin } })
                      .then(() => {
                        toast.success('Оценивающий добавлен.')
                        setInviteOpen(false)
                      })
                      .catch((failure) => setInviteError(toApiError(failure).message))
                  }}
                >
                  {inviteMutation.isPending ? <Spinner /> : null}
                  Добавить
                </Button>
              ) : (
                <Alert>Пользователь не может быть внешним оценивающим.</Alert>
              )}
            </div>
          ) : lookup !== null ? (
            <div className="space-y-3 rounded-md border p-3">
              <p className="text-sm text-muted-foreground">
                Пользователь не найден. Заполните данные преподавателя.
              </p>

              <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                  <Label htmlFor="reviewer-last-name">Фамилия</Label>
                  <Input
                    id="reviewer-last-name"
                    value={newUser.last_name}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, last_name: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="reviewer-first-name">Имя</Label>
                  <Input
                    id="reviewer-first-name"
                    value={newUser.first_name}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, first_name: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="reviewer-middle-name">Отчество</Label>
                  <Input
                    id="reviewer-middle-name"
                    value={newUser.middle_name}
                    onChange={(event) =>
                      setNewUser((current) => ({ ...current, middle_name: event.target.value }))
                    }
                  />
                </div>
                <div className="space-y-1">
                  <Label htmlFor="reviewer-email">Email</Label>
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
                  <Label htmlFor="reviewer-new-role">Роль</Label>
                  <Select
                    id="reviewer-new-role"
                    value={newUser.role}
                    onChange={(event) =>
                      setNewUser((current) => ({
                        ...current,
                        role: event.target.value as 'subject_teacher' | 'class_teacher',
                      }))
                    }
                  >
                    <option value="subject_teacher">Предметник</option>
                    <option value="class_teacher">Классрук</option>
                  </Select>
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
                          ? 'Ссылка для установки пароля отправлена на email.'
                          : 'Оценивающий добавлен.',
                      )
                      setInviteOpen(false)
                    })
                    .catch((failure) => setInviteError(toApiError(failure).message))
                }}
              >
                {inviteMutation.isPending ? <Spinner /> : null}
                Создать и пригласить
              </Button>
            </div>
          ) : null}

          <DialogFooter>
            <Button variant="outline" onClick={() => setInviteOpen(false)}>
              Закрыть
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </section>
  )
}

function ReviewerRow({
  reviewer,
  canManage,
}: {
  reviewer: DiaryReviewerItem
  canManage: boolean
}) {
  const [grade, setGrade] = useState(reviewer.grade === null ? '' : String(reviewer.grade))
  const [regradeOpen, setRegradeOpen] = useState(false)
  const [regradeValue, setRegradeValue] = useState(
    reviewer.grade === null ? '' : String(reviewer.grade),
  )
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)
  const update = useUpdateReviewerGrade()
  const regrade = useRegradeReviewer()
  const remove = useDeleteDiaryReviewer()

  const saveGrade = async () => {
    setError(null)

    const parsed = grade === '' ? null : Number(grade)

    if (parsed !== null && (!Number.isInteger(parsed) || parsed < 0 || parsed > 100)) {
      setError('Оценка — целое число от 0 до 100.')
      return
    }

    try {
      await update.mutateAsync({ reviewerId: reviewer.id, grade: parsed })
      toast.success('Оценка сохранена.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleRegrade = async () => {
    setError(null)

    const parsed = Number(regradeValue)

    if (!Number.isInteger(parsed) || parsed < 0 || parsed > 100) {
      setError('Оценка — целое число от 0 до 100.')
      return
    }

    if (reason.trim().length < 5) {
      setError('Укажите причину переоценки (минимум 5 символов).')
      return
    }

    try {
      await regrade.mutateAsync({
        reviewerId: reviewer.id,
        payload: { grade: parsed, reason },
      })
      toast.success('Оценка изменена, итог пересчитан.')
      setRegradeOpen(false)
      setReason('')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleRemove = async () => {
    setError(null)

    try {
      await remove.mutateAsync(reviewer.id)
      toast.success('Оценивающий удалён.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <>
      <tr className="border-t align-top">
        <td className="px-3 py-2">
          {reviewer.role_label || REVIEWER_ROLE_LABELS[reviewer.role] || reviewer.role}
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
                value={grade}
                onChange={(event) => setGrade(event.target.value)}
              />
              <Button size="sm" variant="outline" onClick={() => void saveGrade()}>
                Сохранить
              </Button>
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
                Переоценить
              </Button>
            ) : null}

            {canManage ? (
              <Button size="sm" variant="ghost" onClick={() => void handleRemove()}>
                Удалить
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

      <Dialog open={regradeOpen} onOpenChange={setRegradeOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Переоценить после публикации</DialogTitle>
            <DialogDescription>
              Действие доступно администратору: оценка и итог пересчитываются, причина
              попадает в аудит.
            </DialogDescription>
          </DialogHeader>

          {error ? <Alert variant="destructive">{error}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor={`regrade-${reviewer.id}`}>Оценка</Label>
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
            <Label htmlFor={`reason-${reviewer.id}`}>Причина</Label>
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
              Отмена
            </Button>
            <Button disabled={regrade.isPending} onClick={() => void handleRegrade()}>
              {regrade.isPending ? <Spinner /> : null}
              Переоценить
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  )
}

function WeekFiles({
  week,
  isStudentOwner,
  canManage,
  canOpenSubmission,
}: {
  week: DiaryWeekItem
  isStudentOwner: boolean
  canManage: boolean
  canOpenSubmission: boolean
}) {
  const [comment, setComment] = useState(week.student_comment ?? '')
  const [error, setError] = useState<string | null>(null)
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
      toast.success(hasReport ? 'Отчёт заменён.' : 'Отчёт загружен.')
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      if (fileInput.current) {
        fileInput.current.value = ''
      }
    }
  }

  const handleRemove = async () => {
    setError(null)

    try {
      await remove.mutateAsync(week.id)
      toast.success('Отчёт удалён.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleSubmit = async () => {
    setError(null)

    if (!hasReport) {
      setError('Приложите отчёт перед отправкой недели.')
      return
    }

    try {
      await submit.mutateAsync(week.id)
      toast.success('Неделя отправлена.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const saveComment = async () => {
    setError(null)

    try {
      await commentMutation.mutateAsync({ weekId: week.id, comment })
      toast.success('Комментарий сохранён.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-3">
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="flex flex-wrap items-center gap-2 text-sm">
        <span className="text-muted-foreground">Отчёт:</span>
        {week.report ? (
          <a className="underline" href={week.report.download_url}>
            {week.report.file_name}
          </a>
        ) : (
          <span className="text-muted-foreground">не загружен</span>
        )}

        {week.explanation ? (
          <>
            <span className="ml-3 text-muted-foreground">Объяснительная:</span>
            <a className="underline" href={week.explanation.download_url}>
              {week.explanation.file_name}
            </a>
          </>
        ) : week.can_review ? (
          <span className="ml-3 text-muted-foreground">Объяснительная: не загружена</span>
        ) : null}
      </div>

      {isStudentOwner &&
      week.status === 'draft' &&
      week.is_open_for_submission &&
      week.submission_open_until ? (
        <p className="text-sm text-muted-foreground">
          Сдача открыта до {formatIsoDate(week.submission_open_until)}.
        </p>
      ) : null}

      {isStudentOwner && week.status === 'draft' && !week.is_open_for_submission ? (
        <p className="text-sm text-muted-foreground">
          {week.submission_state === 'not_started'
            ? 'Неделя ещё не началась.'
            : week.submission_open_until
              ? 'Срок сдачи по продлению истёк. Обратитесь в учебную часть.'
              : 'Срок сдачи недели истёк. Обратитесь в учебную часть.'}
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
              {hasReport ? 'Заменить отчёт' : 'Загрузить отчёт'}
            </Button>

            {hasReport ? (
              <Button
                variant="ghost"
                size="sm"
                disabled={remove.isPending}
                onClick={() => void handleRemove()}
              >
                Удалить отчёт
              </Button>
            ) : null}

            <Button
              size="sm"
              disabled={submit.isPending || !hasReport}
              onClick={() => void handleSubmit()}
            >
              {submit.isPending ? <Spinner /> : null}
              Отправить неделю
            </Button>
          </div>

          <div className="space-y-1">
            <Label htmlFor={`week-comment-${week.id}`}>Комментарий студента</Label>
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
              Сохранить комментарий
            </Button>
          </div>

          {!hasReport ? (
            <p className="text-xs text-muted-foreground">
              Для отправки нужен загруженный отчёт.
            </p>
          ) : null}
        </div>
      ) : null}

      {canOpenSubmission ? <OpenSubmissionControl week={week} /> : null}

      {week.can_review ? <ExplanationControls week={week} /> : null}

      {(week.status === 'submitted' && week.can_review) || week.can_return ? (
        <ReviewControls week={week} />
      ) : null}
    </div>
  )
}

function ExplanationControls({ week }: { week: DiaryWeekItem }) {
  const [error, setError] = useState<string | null>(null)
  const fileInput = useRef<HTMLInputElement | null>(null)
  const upload = useUploadWeekExplanation()
  const remove = useDeleteWeekExplanation()

  const hasExplanation = week.explanation !== null

  const handleUpload = async (file: File) => {
    setError(null)

    try {
      await upload.mutateAsync({ weekId: week.id, file })
      toast.success(hasExplanation ? 'Объяснительная заменена.' : 'Объяснительная загружена.')
    } catch (failure) {
      setError(toApiError(failure).message)
    } finally {
      if (fileInput.current) {
        fileInput.current.value = ''
      }
    }
  }

  const handleRemove = async () => {
    setError(null)

    try {
      await remove.mutateAsync(week.id)
      toast.success('Объяснительная удалена.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-2">
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="flex flex-wrap items-center gap-2">
        <input
          ref={fileInput}
          id={`week-explanation-${week.id}`}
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
          {hasExplanation ? 'Заменить объяснительную' : 'Загрузить объяснительную'}
        </Button>

        {hasExplanation ? (
          <Button
            variant="ghost"
            size="sm"
            disabled={remove.isPending}
            onClick={() => void handleRemove()}
          >
            Удалить объяснительную
          </Button>
        ) : null}
      </div>
    </div>
  )
}

function ReviewControls({ week }: { week: DiaryWeekItem }) {
  const [checkOpen, setCheckOpen] = useState(false)
  const [checkError, setCheckError] = useState<string | null>(null)
  const [returnOpen, setReturnOpen] = useState(false)
  const [returnError, setReturnError] = useState<string | null>(null)
  const [comment, setComment] = useState('')
  const [until, setUntil] = useState(defaultOpenUntil())
  const check = useCheckWeek()
  const returnMutation = useReturnWeek()

  const showCheck = week.status === 'submitted' && week.can_review
  const showReturn = week.can_return

  const handleCheck = async () => {
    setCheckError(null)

    try {
      await check.mutateAsync({ weekId: week.id })
      toast.success('Неделя проверена.')
      setCheckOpen(false)
    } catch (failure) {
      setCheckError(toApiError(failure).message)
    }
  }

  const openReturn = () => {
    setReturnError(null)
    setComment('')
    setUntil(defaultOpenUntil())
    setReturnOpen(true)
  }

  const handleReturn = async () => {
    setReturnError(null)

    if (comment.trim().length < 5) {
      setReturnError('Опишите, что нужно исправить (минимум 5 символов).')
      return
    }

    try {
      await returnMutation.mutateAsync({
        weekId: week.id,
        payload: { reviewer_comment: comment, until },
      })
      toast.success('Неделя возвращена на доработку.')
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
            Проверить
          </Button>
        ) : null}

        {showReturn ? (
          <Button size="sm" variant="outline" onClick={openReturn}>
            {week.status === 'checked' ? 'Вернуть проверенную' : 'Вернуть на доработку'}
          </Button>
        ) : null}
      </div>

      <ConfirmDialog
        open={checkOpen}
        onOpenChange={setCheckOpen}
        title="Проверить неделю?"
        description="Неделя станет проверенной и будет закрыта для студента."
        confirmLabel="Проверить"
        isPending={check.isPending}
        errorMessage={checkError ?? undefined}
        onConfirm={() => {
          void handleCheck()
        }}
      />

      <Dialog open={returnOpen} onOpenChange={setReturnOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Вернуть неделю на доработку</DialogTitle>
            <DialogDescription>
              Студент получит комментарий и сможет отправить неделю заново до указанной даты.
            </DialogDescription>
          </DialogHeader>

          {returnError ? <Alert variant="destructive">{returnError}</Alert> : null}

          <div className="space-y-2">
            <Label htmlFor={`return-comment-${week.id}`}>Что исправить</Label>
            <textarea
              id={`return-comment-${week.id}`}
              rows={3}
              className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              value={comment}
              onChange={(event) => setComment(event.target.value)}
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor={`return-until-${week.id}`}>Дедлайн возврата</Label>
            <Input
              id={`return-until-${week.id}`}
              type="date"
              value={until}
              max={localIsoDate(30)}
              onChange={(event) => setUntil(event.target.value)}
            />
            <p className="text-xs text-muted-foreground">Не больше 30 дней.</p>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setReturnOpen(false)}>
              Отмена
            </Button>
            <Button disabled={returnMutation.isPending} onClick={() => void handleReturn()}>
              {returnMutation.isPending ? <Spinner /> : null}
              Вернуть
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}

function localIsoDate(offsetDays: number): string {
  const date = new Date()
  date.setDate(date.getDate() + offsetDays)

  const pad = (value: number) => String(value).padStart(2, '0')

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

function defaultOpenUntil(): string {
  return localIsoDate(7)
}

function OpenSubmissionControl({ week }: { week: DiaryWeekItem }) {
  const [until, setUntil] = useState(defaultOpenUntil())
  const [error, setError] = useState<string | null>(null)
  const open = useOpenWeekSubmission()
  const close = useCloseWeekSubmission()

  const handleOpen = async () => {
    setError(null)

    try {
      await open.mutateAsync({ weekId: week.id, until })
      toast.success('Сдача открыта.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  const handleClose = async () => {
    setError(null)

    try {
      await close.mutateAsync(week.id)
      toast.success('Сдача закрыта.')
    } catch (failure) {
      setError(toApiError(failure).message)
    }
  }

  return (
    <div className="space-y-2 rounded-md border border-dashed p-3">
      {error ? <Alert variant="destructive">{error}</Alert> : null}

      {week.submission_open_until ? (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <span>Сдача открыта до {formatIsoDate(week.submission_open_until)}</span>
          <Button
            variant="ghost"
            size="sm"
            disabled={close.isPending}
            onClick={() => void handleClose()}
          >
            {close.isPending ? <Spinner /> : null}
            Закрыть сдачу
          </Button>
        </div>
      ) : (
        <div className="flex flex-wrap items-end gap-2">
          <div className="space-y-1">
            <Label htmlFor={`open-until-${week.id}`}>Открыть сдачу до</Label>
            <Input
              id={`open-until-${week.id}`}
              type="date"
              value={until}
              max={localIsoDate(30)}
              onChange={(event) => setUntil(event.target.value)}
            />
            <p className="text-xs text-muted-foreground">Не больше 30 дней.</p>
          </div>
          <Button size="sm" disabled={open.isPending} onClick={() => void handleOpen()}>
            {open.isPending ? <Spinner /> : null}
            Открыть сдачу
          </Button>
        </div>
      )}
    </div>
  )
}

function DiaryDatesForm({ diary }: { diary: DiaryItem }) {
  const [startsOn, setStartsOn] = useState(diary.starts_on)
  const [endsOn, setEndsOn] = useState(diary.ends_on)
  const [error, setError] = useState<string | null>(null)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const mutation = useUpdateDiaryDates()

  const changed = startsOn !== diary.starts_on || endsOn !== diary.ends_on

  const requestSave = () => {
    setError(null)

    if (!changed) {
      return
    }

    if (endsOn < startsOn) {
      setError('Дата окончания раньше даты начала.')
      return
    }

    setConfirmOpen(true)
  }

  const save = async () => {
    setError(null)

    try {
      await mutation.mutateAsync({ id: diary.id, payload: { starts_on: startsOn, ends_on: endsOn } })
      toast.success('Период обновлён, недели пересчитаны.')
      setConfirmOpen(false)
    } catch (failure) {
      setError(toApiError(failure).message)
      setConfirmOpen(false)
    }
  }

  return (
    <section className="space-y-3 rounded-lg border p-4">
      <h2 className="text-lg font-semibold">Период практики</h2>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <Label htmlFor="diary-starts">С</Label>
          <Input
            id="diary-starts"
            type="date"
            value={startsOn}
            onChange={(event) => setStartsOn(event.target.value)}
          />
        </div>
        <div className="space-y-1">
          <Label htmlFor="diary-ends">По</Label>
          <Input
            id="diary-ends"
            type="date"
            value={endsOn}
            onChange={(event) => setEndsOn(event.target.value)}
          />
        </div>
        <Button onClick={requestSave} disabled={mutation.isPending || !changed}>
          {mutation.isPending ? <Spinner /> : null}
          Сохранить период
        </Button>
      </div>

      <ConfirmDialog
        open={confirmOpen}
        onOpenChange={setConfirmOpen}
        title="Изменить период практики?"
        description="Границы недель будут пересчитаны, комментарии и статусы недель сохранятся. Отправленные недели нельзя отрезать."
        confirmLabel="Сохранить"
        isPending={mutation.isPending}
        onConfirm={() => {
          void save()
        }}
      />
    </section>
  )
}
