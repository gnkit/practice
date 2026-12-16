import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { useUser } from '@/features/auth/model/useUser'
import { UserSelect } from '@/features/users/ui/UserSelect'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import { Select } from '@/components/ui/select'
import { useListUrlState } from '@/shared/hooks/useListUrlState'
import { FiltersBar } from '@/shared/ui/FiltersBar'
import { DataTable, type DataColumn } from '@/shared/ui/DataTable'
import { PageHeader } from '@/shared/ui/PageHeader'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import { StatusBadge } from '@/shared/ui/StatusBadge'
import type { DiaryItem } from '../api/ordersApi'
import { DIARY_STATUS_TONES, diaryStatusLabels } from '../model/labels'
import { loadInstitutionOptions, loadOrderOptions } from '../model/remoteOptions'
import { useResourceList } from '../model/useOrders'
import { OpenSubmissionBulkDialog } from './OpenSubmissionBulkDialog'

/** Server limit for one group extension (BulkOpenSubmissionRequest). */
const MAX_BULK_DIARIES = 100

const EMPTY_SELECTION = new Map<number, DiaryItem>()

/**
 * A diary the server will actually extend: the actor may manage its window
 * and it has at least one closed draft week. A previously extended week is
 * selectable again after its window expires (repeat 7-day extension).
 */
function isSelectable(diary: DiaryItem): boolean {
  if (!diary.can_extend_submission) {
    return false
  }

  return diary.weeks.some((week) => week.status === 'draft' && week.submission_state === 'closed')
}

function PageSelectAll({
  checked,
  indeterminate,
  onChange,
  label,
  disabled = false,
}: {
  checked: boolean
  indeterminate: boolean
  onChange: () => void
  label: string
  disabled?: boolean | undefined
}) {
  const ref = useRef<HTMLInputElement | null>(null)

  useEffect(() => {
    if (ref.current !== null) {
      ref.current.indeterminate = indeterminate
    }
  }, [indeterminate])

  return (
    <input
      ref={ref}
      type="checkbox"
      className="size-5 accent-primary sm:size-4"
      aria-label={label}
      checked={checked}
      disabled={disabled}
      onChange={onChange}
    />
  )
}

export function DiariesPage() {
  const { user } = useUser()
  const { t } = useTranslation()
  const permissions = user?.permissions ?? []
  const canSeeOrders = can(permissions, PERMISSIONS.ordersView)
  // 093: staff with the narrow window permission get the bulk extension even
  // when they only have diaries.view (department_staff also has diaries.manage
  // since 094, so the narrow flag remains for custom roles).
  const canExtendSubmission =
    can(permissions, PERMISSIONS.diariesView) &&
    (can(permissions, PERMISSIONS.diariesManage) ||
      can(permissions, PERMISSIONS.diariesExtendSubmission))
  const { page, setPage, perPage, setPerPage, sort, setSort, filters, setFilter, reset } =
    useListUrlState({
      filterKeys: ['order_id', 'student_id', 'institution_id', 'tutor_id', 'status'],
    })
  const orderFilter = filters.order_id ?? ''
  const studentFilter = filters.student_id ?? ''
  const institutionFilter = filters.institution_id ?? ''
  const tutorFilter = filters.tutor_id ?? ''
  const statusFilter = filters.status ?? ''
  const filterFingerprint = [
    orderFilter,
    studentFilter,
    institutionFilter,
    tutorFilter,
    statusFilter,
  ].join('|')
  /**
   * Snapshot of the ticked rows, so selection survives pagination. It is
   * scoped to the filter context: when URL filters change without an onChange
   * (navigation/history), the old selection is no longer current and hidden
   * rows must not leak into the bulk dialog.
   */
  const [selection, setSelectionState] = useState(() => ({
    fingerprint: filterFingerprint,
    selected: new Map<number, DiaryItem>(),
  }))
  const selected =
    selection.fingerprint === filterFingerprint ? selection.selected : EMPTY_SELECTION
  const setSelected = useCallback(
    (
      next: Map<number, DiaryItem> | ((current: Map<number, DiaryItem>) => Map<number, DiaryItem>),
    ) => {
      setSelectionState((current) => {
        const base =
          current.fingerprint === filterFingerprint
            ? current.selected
            : new Map<number, DiaryItem>()

        return {
          fingerprint: filterFingerprint,
          selected: typeof next === 'function' ? next(base) : next,
        }
      })
    },
    [filterFingerprint],
  )

  const { rows, meta, isLoading, error, refetch } = useResourceList<DiaryItem>('diaries', {
    page,
    perPage,
    sort: sort || undefined,
    filter: {
      order_id: orderFilter || undefined,
      student_id: studentFilter || undefined,
      institution_id: institutionFilter || undefined,
      tutor_id: tutorFilter || undefined,
      status: statusFilter || undefined,
    },
  })

  const resetFilters = () => {
    reset()
    // A new filter context must not leak hidden rows into the selection.
    setSelected(new Map())
  }

  const selectableRows = useMemo(() => rows.filter(isSelectable), [rows])
  const onPage = useMemo(() => new Map(rows.map((row) => [row.id, row])), [rows])

  // A row can stop being selectable after a background refetch (window
  // opened, diary published, scope changed). Such on-page ids are excluded
  // from the effective selection and rendered unchecked without mutating the
  // snapshot; off-page snapshots stay for pagination.
  const selectedDiaries = useMemo(
    () =>
      [...selected.values()].filter((diary) => {
        const row = onPage.get(diary.id)

        return row === undefined || isSelectable(row)
      }),
    [selected, onPage],
  )

  const toggle = (diary: DiaryItem, checked: boolean) => {
    const capped = checked && !selected.has(diary.id) && selected.size >= MAX_BULK_DIARIES

    setSelected((current) => {
      const next = new Map(current)

      if (!checked) {
        next.delete(diary.id)

        return next
      }

      if (next.has(diary.id) || next.size >= MAX_BULK_DIARIES) {
        return next
      }

      next.set(diary.id, diary)

      return next
    })

    if (capped) {
      toast.warning(t('orders.diaryList.selectionLimit', { max: MAX_BULK_DIARIES }))
    }
  }

  const allOnPageSelected =
    selectableRows.length > 0 && selectableRows.every((row) => selected.has(row.id))
  const someOnPageSelected = selectableRows.some((row) => selected.has(row.id))

  const toggleAllOnPage = () => {
    const removing = allOnPageSelected

    setSelected((current) => {
      const next = new Map(current)

      if (removing) {
        for (const row of selectableRows) {
          next.delete(row.id)
        }

        return next
      }

      for (const row of selectableRows) {
        if (next.size >= MAX_BULK_DIARIES) {
          break
        }

        next.set(row.id, row)
      }

      return next
    })

    if (!removing && selected.size + selectableRows.length > MAX_BULK_DIARIES) {
      toast.warning(t('orders.diaryList.selectionLimit', { max: MAX_BULK_DIARIES }))
    }
  }

  const columns: DataColumn<DiaryItem>[] = []

  if (canExtendSubmission) {
    columns.push({
      key: 'select',
      header: (
        <PageSelectAll
          label={t('orders.diaryList.selectAllOnPage')}
          checked={allOnPageSelected}
          disabled={selectableRows.length === 0}
          indeterminate={someOnPageSelected && !allOnPageSelected}
          onChange={toggleAllOnPage}
        />
      ),
      render: (row) => (
        <input
          type="checkbox"
          className="size-5 accent-primary sm:size-4"
          aria-label={t('orders.diaryList.selectDiary', {
            student: row.assignment?.student.full_name ?? row.id,
          })}
          checked={selected.has(row.id) && isSelectable(row)}
          disabled={!isSelectable(row)}
          title={isSelectable(row) ? undefined : t('orders.diaryList.notExtendable')}
          onChange={(event) => toggle(row, event.target.checked)}
        />
      ),
    })
  }

  columns.push(
    {
      key: 'student',
      header: t('orders.label.student'),
      render: (row) => (
        <div>
          <p className="font-medium">{row.assignment?.student.full_name ?? '—'}</p>
          <p className="text-xs text-muted-foreground">{row.assignment?.student.iin ?? ''}</p>
        </div>
      ),
    },
    {
      key: 'order',
      header: t('orders.label.order'),
      className: 'hidden md:table-cell',
      render: (row) => row.assignment?.order.number ?? '—',
    },
    {
      key: 'period',
      header: t('orders.label.period'),
      sortKey: 'ends_on',
      render: (row) => `${formatIsoDate(row.starts_on)} — ${formatIsoDate(row.ends_on)}`,
    },
    {
      key: 'weeks',
      header: t('orders.label.weeks'),
      className: 'hidden md:table-cell',
      render: (row) => row.weeks.length,
    },
    {
      key: 'status',
      header: t('orders.label.status'),
      render: (row) => (
        <StatusBadge
          label={diaryStatusLabels()[row.status] ?? row.status}
          tone={DIARY_STATUS_TONES[row.status] ?? 'neutral'}
        />
      ),
    },
    {
      key: 'actions',
      header: '',
      className: 'text-right',
      render: (row) => (
        <Link
          className="inline-flex min-h-10 items-center text-sm underline"
          to={`/diaries/${row.id}`}
        >
          {t('orders.diaryList.open')}
        </Link>
      ),
    },
  )

  return (
    <div className="space-y-6">
      <PageHeader
        title={t('nav.diaries')}
        description={t('orders.diaryList.description')}
        actions={
          canExtendSubmission ? (
            <div className="flex flex-wrap items-center gap-2">
              {selectedDiaries.length > 0 ? (
                <Button variant="ghost" size="sm" onClick={() => setSelected(new Map())}>
                  {t('orders.diaryList.clearSelection')}
                </Button>
              ) : rows.length > 0 && selectableRows.length === 0 ? (
                <span className="text-xs text-muted-foreground">
                  {t('orders.diaryList.noneExtendable')}
                </span>
              ) : rows.length > 0 ? (
                <span className="text-xs text-muted-foreground">
                  {t('orders.diaryList.extendSelectHint')}
                </span>
              ) : null}
              <OpenSubmissionBulkDialog
                diaries={selectedDiaries}
                onDone={() => setSelected(new Map())}
              />
            </div>
          ) : undefined
        }
      />

      {canSeeOrders ? (
        <FiltersBar
          onReset={resetFilters}
          resetActive={
            orderFilter !== '' ||
            studentFilter !== '' ||
            institutionFilter !== '' ||
            tutorFilter !== '' ||
            statusFilter !== ''
          }
          columnsClassName="sm:grid-cols-2 lg:grid-cols-5"
        >
          <RemoteSelect
            id="diaries-order"
            label={t('orders.label.order')}
            value={orderFilter}
            placeholder={t('orders.label.allOrders')}
            queryKey="orders"
            load={loadOrderOptions}
            onChange={(value) => {
              setFilter('order_id', value)
            }}
          />

          <UserSelect
            id="diaries-student"
            label={t('orders.label.student')}
            value={studentFilter}
            role="student"
            placeholder={t('orders.filters.allStudents')}
            onChange={(value) => {
              setFilter('student_id', value)
            }}
          />

          <RemoteSelect
            id="diaries-institution"
            label={t('orders.label.institution')}
            value={institutionFilter}
            placeholder={t('orders.filters.allInstitutions')}
            queryKey="institutions"
            load={loadInstitutionOptions}
            onChange={(value) => {
              setFilter('institution_id', value)
            }}
          />

          <UserSelect
            id="diaries-tutor"
            label={t('orders.label.tutor')}
            value={tutorFilter}
            role="teacher"
            placeholder={t('orders.filters.allTutors')}
            onChange={(value) => {
              setFilter('tutor_id', value)
            }}
          />

          <div className="space-y-2">
            <Label htmlFor="diaries-status">{t('orders.label.status')}</Label>
            <Select
              id="diaries-status"
              value={statusFilter}
              onChange={(event) => {
                setFilter('status', event.target.value)
              }}
            >
              <option value="">{t('orders.filters.allStatuses')}</option>
              {Object.entries(diaryStatusLabels()).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </Select>
          </div>
        </FiltersBar>
      ) : null}

      <DataTable<DiaryItem>
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        isLoading={isLoading}
        error={error?.message ?? null}
        meta={meta}
        onPageChange={setPage}
        onRetry={() => {
          void refetch()
        }}
        emptyTitle={t('orders.diaryList.emptyTitle')}
        emptyDescription={t('orders.diaryList.emptyDescription')}
        perPage={perPage}
        onPerPageChange={setPerPage}
        sort={sort}
        onSortChange={setSort}
        emptyAction={
          canSeeOrders ? (
            <Button variant="outline" size="sm" onClick={resetFilters}>
              {t('orders.filters.reset')}
            </Button>
          ) : undefined
        }
      />
    </div>
  )
}
