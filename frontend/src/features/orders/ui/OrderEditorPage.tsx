import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useCallback, useEffect, type KeyboardEvent } from 'react'
import { ChevronRight, Pencil } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useState } from 'react'
import { flushSync } from 'react-dom'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button, buttonVariants } from '@/components/ui/button'
import { DateField } from '@/components/ui/date-field'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import { useUser } from '@/features/auth/model/useUser'
import { ReferenceSelect } from '@/features/reference-data/ui/ReferenceSelect'
import { can } from '@/lib/access'
import { toApiError } from '@/lib/api-error'
import { PERMISSIONS } from '@/lib/permissions'
import { useRegisterDirty } from '@/shared/hooks/dirtyNavigationContext'
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog'
import { PageHeader } from '@/shared/ui/PageHeader'
import { SearchSelect } from '@/shared/ui/SearchSelect'
import {
  bulkAddOrderStudents,
  createOrder,
  createOrderGroup,
  createOrderSection,
  deleteOrderGroup,
  deleteOrderSection,
  deleteOrderStudent,
  generateOrderDocument,
  getOrderDetail,
  getOrderWarnings,
  listGroupStudents,
  orderDocumentPreviewUrl,
  orderGeneratedDocumentUrl,
  updateOrder,
  updateOrderGroup,
  updateOrderSection,
  updateOrderStudent,
  type ApprovalRouteStep,
  type OrderDetailItem,
  type OrderGroupItem,
  type OrderGroupStudentItem,
  type OrderSectionItem,
  type OrderWarning,
} from '../api/ordersApi'
import {
  loadAcademicYears,
  loadGroupOptions,
  loadPracticeTypeOptions,
  loadTeacherOptions,
} from '../model/remoteOptions'
import { currentAcademicYear } from '../model/academicYear'
import { buildChecklist, hasChecklistErrors } from '../model/checklist'
import { composeSupervisorLabel } from '../model/supervisor'
import { InstitutionMultiSelect, type SelectedInstitution } from './InstitutionMultiSelect'
import { OrderApprovalPanel } from './OrderApprovalPanel'
import { OrderApprovalRouteForm } from './OrderApprovalRouteForm'
import { OrderAssignmentsDialog } from './OrderAssignmentsDialog'
import { getUser, type UsersQuery } from '@/features/users/api/usersApi'

const emptyHeader = {
  type: 'direction' as OrderDetailItem['type'],
  number: '',
  registered_at: '',
  faculty_id: '',
  department_id: '',
  academic_year: '',
  semester: '1',
  practice_type_id: '',
  locale: 'kk' as 'kk' | 'ru',
  title: '',
  preamble: 'БҰЙЫРАМЫН:',
  basis: '',
  signatory_label: '',
}

function headerFromOrder(order: OrderDetailItem) {
  return {
    type: order.type,
    number: order.number ?? '',
    registered_at: order.registered_at ?? '',
    faculty_id: order.faculty_id === null ? '' : String(order.faculty_id),
    department_id: order.department_id === null ? '' : String(order.department_id),
    academic_year: order.academic_year ?? '',
    semester: order.semester === null ? '' : String(order.semester),
    practice_type_id: order.practice_type_id === null ? '' : String(order.practice_type_id),
    locale: order.locale,
    title: order.title ?? '',
    preamble: order.preamble ?? '',
    basis: order.basis ?? '',
    signatory_label: order.signatory_label ?? '',
  }
}

function routeFingerprint(route: ApprovalRouteStep[]): string {
  return JSON.stringify(route.map((step) => ({ role: step.role, user_id: step.user_id })))
}

export function OrderEditorPage() {
  const { id } = useParams()
  const orderId = id ? Number(id) : 0
  const navigate = useNavigate()
  const [searchParams, setSearchParams] = useSearchParams()
  const queryClient = useQueryClient()
  const { t } = useTranslation()
  const { user } = useUser()
  const canManage = can(user?.permissions ?? [], PERMISSIONS.ordersManage)
  const canAssign = can(user?.permissions ?? [], PERMISSIONS.assignmentsManage)

  const [assignTarget, setAssignTarget] = useState<{
    sectionId?: number | undefined
    groupId?: number | undefined
  } | null>(null)

  const [headerDraft, setHeaderDraft] = useState<ReturnType<typeof headerFromOrder> | null>(null)
  const [section, setSection] = useState({ number_label: '', body: '', starts_on: '', ends_on: '' })
  const [approvalRouteDraft, setApprovalRouteDraft] = useState<ApprovalRouteStep[] | null>(null)
  const [error, setError] = useState<string | null>(null)
  const headerDirty = headerDraft !== null
  const [dirtySectionIds, setDirtySectionIds] = useState<Set<number>>(new Set())
  const handleSectionDirty = useCallback((sectionId: number, dirty: boolean) => {
    setDirtySectionIds((current) => {
      if (current.has(sectionId) === dirty) {
        return current
      }

      const next = new Set(current)

      if (dirty) {
        next.add(sectionId)
      } else {
        next.delete(sectionId)
      }

      return next
    })
  }, [])
  const orderQuery = useQuery({
    queryKey: ['order-editor', orderId],
    queryFn: () => getOrderDetail(orderId),
    enabled: orderId > 0,
    retry: false,
    refetchInterval: (query) => {
      const status = query.state.data?.document_status
      return status === 'queued' || status === 'processing' ? 2000 : false
    },
  })

  const warningsQuery = useQuery({
    queryKey: ['order-warnings', orderId],
    queryFn: () => getOrderWarnings(orderId),
    enabled: orderId > 0,
    retry: false,
  })

  const yearsQuery = useQuery({
    queryKey: ['academic-years'],
    queryFn: loadAcademicYears,
    staleTime: 300_000,
  })

  const practiceTypesQuery = useQuery({
    queryKey: ['practice-types-list'],
    queryFn: () => loadPracticeTypeOptions(''),
    staleTime: 300_000,
  })

  const warningGroups = (() => {
    interface InstitutionWarnings {
      key: string
      name: string
      items: OrderWarning[]
      codes: Map<string, { message: string; count: number }>
    }

    const groups = new Map<string, InstitutionWarnings>()

    for (const warning of warningsQuery.data ?? []) {
      const key =
        warning.institution_id !== undefined && warning.institution_id !== null
          ? `institution-${warning.institution_id}`
          : 'no-institution'
      const name =
        warning.institution_name ??
        (warning.institution_id != null
          ? `#${warning.institution_id}`
          : t('orders.editor.warningsNoInstitution'))

      const current: InstitutionWarnings = groups.get(key) ?? {
        key,
        name,
        items: [],
        codes: new Map(),
      }
      current.items.push(warning)

      const codeEntry = current.codes.get(warning.code)

      if (codeEntry) {
        codeEntry.count += 1
      } else {
        current.codes.set(warning.code, { message: warning.message, count: 1 })
      }

      groups.set(key, current)
    }

    return [...groups.values()]
  })()

  const placementQuery = useQuery({
    queryKey: ['order-placement', user?.id],
    queryFn: () => getUser(user!.id),
    enabled: Boolean(user?.id),
    retry: false,
  })
  const placement = placementQuery.data
  const isGlobalRole = user?.active_role_scope === 'global'
  const placementFailed = !isGlobalRole && placementQuery.isError
  const placementUnavailable =
    !isGlobalRole && Boolean(user?.id) && (placementQuery.isPending || placementQuery.isError)
  const scopedFacultyId = isGlobalRole ? undefined : placement?.faculty?.id
  const scopedDepartmentId = isGlobalRole ? undefined : placement?.department?.id

  const order = orderQuery.data
  const openSectionParam = searchParams.get('section')

  type EditorTab = 'header' | 'content' | 'approval' | 'review'
  const tabParam = searchParams.get('tab')
  const requestedTab: EditorTab | null =
    tabParam === 'header' ||
    tabParam === 'content' ||
    tabParam === 'approval' ||
    tabParam === 'review'
      ? tabParam
      : null
  const activeTab: EditorTab = orderId === 0 ? 'header' : (requestedTab ?? 'content')

  const switchTab = (tab: EditorTab) => {
    const next = new URLSearchParams(searchParams)
    next.set('tab', tab)
    setSearchParams(next, { replace: true })
  }

  const gotoSection = (sectionId: number) => {
    const next = new URLSearchParams(searchParams)
    next.set('tab', 'content')
    next.set('section', String(sectionId))
    setSearchParams(next, { replace: true })
  }

  useEffect(() => {
    if (activeTab !== 'content' || !openSectionParam) {
      return
    }

    document
      .getElementById(`order-section-${openSectionParam}`)
      ?.scrollIntoView?.({ block: 'start' })
  }, [activeTab, openSectionParam])

  // Every student already present anywhere in this order; the group card
  // filters the roster against it so bulk-add never hits a 422.
  const studentsAlready = new Set<number>(
    (order?.sections ?? []).flatMap((section) =>
      section.groups.flatMap((group) => group.students.map((student) => student.student_id)),
    ),
  )

  const defaultYear = currentAcademicYear(yearsQuery.data ?? [])
  const header =
    headerDraft ??
    (order
      ? headerFromOrder(order)
      : { ...emptyHeader, academic_year: defaultYear ?? emptyHeader.academic_year })
  const serverApprovalRoute = order?.approval_route ?? []
  const approvalRoute: ApprovalRouteStep[] = approvalRouteDraft ?? serverApprovalRoute
  const routeDirty =
    approvalRouteDraft !== null &&
    routeFingerprint(approvalRouteDraft) !== routeFingerprint(serverApprovalRoute)
  const handleRouteChange = useCallback((next: ApprovalRouteStep[]) => {
    setApprovalRouteDraft((current) =>
      current !== null && JSON.stringify(current) === JSON.stringify(next) ? current : next,
    )
  }, [])
  const checklist = buildChecklist(order, approvalRoute)
  const checklistHasErrors = hasChecklistErrors(checklist)
  useRegisterDirty(
    headerDirty || routeDirty || dirtySectionIds.size > 0,
    t('orders.editor.unsavedLeaveWarning'),
  )
  const setHeader = setHeaderDraft

  // A new order inherits the editor's own placement; existing orders keep
  // the values stored on the order itself.
  const effectiveFacultyId =
    header.faculty_id ||
    (orderId === 0 && scopedFacultyId ? String(scopedFacultyId) : header.faculty_id)
  const effectiveDepartmentId =
    header.department_id ||
    (orderId === 0 && scopedDepartmentId ? String(scopedDepartmentId) : header.department_id)

  // Approver pickers for the head/dean steps are limited to the order's own
  // department/faculty. The server re-checks the selected user's scope on
  // save/submit; this only narrows the list for convenience.
  const storedDepartmentId = order?.department_id ?? null
  const storedFacultyId = order?.faculty_id ?? null
  const approverFilter = useCallback(
    (role: string): UsersQuery['filter'] | undefined => {
      if (role === 'department_head' && storedDepartmentId !== null) {
        return { department_id: storedDepartmentId }
      }

      if (role === 'dean' && storedFacultyId !== null) {
        return { faculty_id: storedFacultyId }
      }

      return undefined
    },
    [storedDepartmentId, storedFacultyId],
  )

  const invalidate = async () => {
    await queryClient.invalidateQueries({ queryKey: ['order-editor', orderId] })
    await queryClient.invalidateQueries({ queryKey: ['order-warnings', orderId] })
    await queryClient.invalidateQueries({ queryKey: ['orders-data'] })
  }

  const saveHeader = useMutation({
    mutationFn: async () => {
      const payload = {
        type: header.type,
        faculty_id: effectiveFacultyId === '' ? null : Number(effectiveFacultyId),
        department_id: effectiveDepartmentId === '' ? null : Number(effectiveDepartmentId),
        academic_year: header.academic_year,
        semester: header.semester === '' ? null : Number(header.semester),
        practice_type_id: header.practice_type_id === '' ? null : Number(header.practice_type_id),
        locale: header.locale,
        title: header.title,
        preamble: header.preamble,
        basis: header.basis === '' ? null : header.basis,
        signatory_label: header.signatory_label,
      }

      return orderId > 0 ? updateOrder(orderId, payload) : createOrder(payload)
    },
    onSuccess: async (saved) => {
      setError(null)
      // Clear the draft before navigating, or the dirty blocker would
      // intercept the redirect to the editor page. flushSync commits the
      // cleared state so useBlocker sees dirty=false synchronously.
      flushSync(() => {
        setHeaderDraft(null)
      })
      toast.success(orderId > 0 ? t('orders.editor.saved') : t('orders.editor.created'))
      await queryClient.invalidateQueries({ queryKey: ['orders-data'] })
      if (orderId === 0) {
        navigate(`/orders/${saved.id}/edit`)
      } else {
        await invalidate()
      }
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  const addSection = useMutation({
    mutationFn: () =>
      createOrderSection(orderId, {
        number_label: section.number_label.trim() === '' ? null : section.number_label.trim(),
        body: section.body,
        starts_on: section.starts_on === '' ? null : section.starts_on,
        ends_on: section.ends_on === '' ? null : section.ends_on,
      }),
    onSuccess: async () => {
      setSection({ number_label: '', body: '', starts_on: '', ends_on: '' })
      await invalidate()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  const generate = useMutation({
    mutationFn: () => generateOrderDocument(orderId),
    onSuccess: async () => {
      toast.success(t('orders.editor.queued'))
      await invalidate()
    },
    onError: (failure) => {
      const message = toApiError(failure).message
      setError(message)
      toast.error(message)
    },
  })

  if (orderId > 0 && orderQuery.isLoading) {
    return <Spinner />
  }

  if (orderId > 0 && orderQuery.isError) {
    return (
      <div className="space-y-4">
        <Alert variant="destructive">{toApiError(orderQuery.error).message}</Alert>
        <Link className={buttonVariants({ variant: 'outline' })} to="/orders">
          {t('orders.editor.toList')}
        </Link>
      </div>
    )
  }

  if (!canManage) {
    return <Alert>{t('orders.editor.noPermission')}</Alert>
  }

  const readOnly = order !== undefined && order.status !== 'draft'

  return (
    <div className="space-y-6">
      <PageHeader
        title={
          orderId > 0
            ? t('orders.editor.title', { number: order?.number ?? '' })
            : t('orders.editor.newTitle')
        }
        description={t('orders.editor.description')}
        actions={
          orderId > 0 ? (
            <Link className={buttonVariants({ variant: 'outline' })} to="/orders">
              {t('orders.editor.toList')}
            </Link>
          ) : null
        }
      />

      {error ? <Alert variant="destructive">{error}</Alert> : null}
      {placementFailed ? (
        <Alert variant="destructive">{t('orders.editor.placementLoadFailed')}</Alert>
      ) : null}
      {order?.status === 'signed' ? <Alert>{t('orders.editor.signedLocked')}</Alert> : null}
      {order?.status === 'on_approval' ? (
        <Alert>{t('orders.approval.onApprovalLocked')}</Alert>
      ) : null}
      {order?.status === 'approved' ? <Alert>{t('orders.approval.approvedLocked')}</Alert> : null}
      {order && order.sections.length === 0 ? (
        <Alert>{t('orders.editor.legacyNotice')}</Alert>
      ) : null}

      {(() => {
        const tabs = [
          {
            id: 'header' as const,
            label: t('orders.editor.navHeader'),
            done: orderId > 0,
            disabled: false,
          },
          {
            id: 'content' as const,
            label: t('orders.editor.navSections'),
            done: (order?.sections.length ?? 0) > 0,
            disabled: orderId === 0,
          },
          {
            id: 'approval' as const,
            label: t('orders.approval.title'),
            done: approvalRoute.length > 0 && approvalRoute.every((step) => step.user_id !== null),
            disabled: orderId === 0,
          },
          {
            id: 'review' as const,
            label: t('orders.editor.navReview'),
            alert: checklistHasErrors,
            disabled: orderId === 0,
          },
        ]
        const enabledIds = tabs.filter((tab) => !tab.disabled).map((tab) => tab.id)
        const handleTabKeyDown = (
          event: KeyboardEvent<HTMLButtonElement>,
          currentId: EditorTab,
        ) => {
          const keys = ['ArrowRight', 'ArrowLeft', 'Home', 'End']
          if (!keys.includes(event.key)) {
            return
          }
          event.preventDefault()
          const currentIndex = enabledIds.indexOf(currentId)
          let nextIndex = currentIndex
          if (event.key === 'Home') {
            nextIndex = 0
          } else if (event.key === 'End') {
            nextIndex = enabledIds.length - 1
          } else if (event.key === 'ArrowRight') {
            nextIndex = (currentIndex + 1) % enabledIds.length
          } else if (event.key === 'ArrowLeft') {
            nextIndex = (currentIndex - 1 + enabledIds.length) % enabledIds.length
          }
          const nextId = enabledIds[nextIndex]
          if (nextId !== undefined) {
            switchTab(nextId)
            document.getElementById(`editor-tab-${nextId}`)?.focus()
          }
        }
        return (
          <div
            role="tablist"
            aria-label={t('orders.editor.navSections')}
            aria-orientation="horizontal"
            className="sticky top-16 z-30 flex gap-1 overflow-x-auto rounded-md border bg-background/95 p-2 backdrop-blur"
          >
            {tabs.map((tab) => (
              <button
                key={tab.id}
                type="button"
                role="tab"
                id={`editor-tab-${tab.id}`}
                aria-selected={activeTab === tab.id}
                aria-controls={activeTab === tab.id ? `editor-panel-${tab.id}` : undefined}
                tabIndex={activeTab === tab.id ? 0 : -1}
                disabled={tab.disabled}
                onClick={() => switchTab(tab.id)}
                onKeyDown={(event) => handleTabKeyDown(event, tab.id)}
                className={`flex shrink-0 items-center gap-1.5 rounded-md px-3 py-1.5 text-sm ${
                  activeTab === tab.id ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'
                } disabled:cursor-not-allowed disabled:opacity-40`}
              >
                {'done' in tab && tab.done ? <span aria-hidden>✓</span> : null}
                {'alert' in tab && tab.alert ? (
                  <span className="h-1.5 w-1.5 rounded-full bg-amber-600" aria-hidden />
                ) : null}
                {tab.label}
              </button>
            ))}
          </div>
        )
      })()}

      {activeTab === 'header' ? (
        <section
          id="editor-panel-header"
          role="tabpanel"
          aria-labelledby="editor-tab-header"
          className="space-y-4 rounded-lg border p-4"
        >
          <h2 className="text-lg font-semibold">{t('orders.editor.header')}</h2>

          <fieldset className="space-y-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">
              {t('orders.editor.groupRequisites')}
            </legend>
            <div>
              <Label htmlFor="order-type">{t('orders.editor.type')}</Label>
              <Select
                id="order-type"
                value={header.type}
                disabled={readOnly}
                onChange={(e) =>
                  setHeader({ ...header, type: e.target.value as typeof header.type })
                }
              >
                <option value="direction">{t('orders.editor.types.direction')}</option>
                <option value="base_change">{t('orders.editor.types.base_change')}</option>
                <option value="extension">{t('orders.editor.types.extension')}</option>
                <option value="dismissal">{t('orders.editor.types.dismissal')}</option>
              </Select>
            </div>
            {header.number ? (
              <p className="text-sm text-muted-foreground">
                {t('orders.editor.requisitesSigned', {
                  number: header.number,
                  date: header.registered_at || '—',
                })}
              </p>
            ) : (
              <p className="text-xs text-muted-foreground">{t('orders.editor.requisitesHint')}</p>
            )}
          </fieldset>

          <fieldset className="space-y-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">
              {t('orders.editor.groupPracticeParams')}
            </legend>
            <div className="grid gap-4 md:grid-cols-3">
              <div>
                <Label htmlFor="order-year">{t('orders.editor.academicYear')}</Label>
                <Select
                  id="order-year"
                  value={header.academic_year}
                  disabled={readOnly}
                  onChange={(e) => setHeader({ ...header, academic_year: e.target.value })}
                >
                  <option value="">—</option>
                  {(yearsQuery.data ?? []).map((option) => (
                    <option key={option.year} value={option.year}>
                      {option.year}
                    </option>
                  ))}
                  {header.academic_year !== '' &&
                  !(yearsQuery.data ?? []).some(
                    (option) => option.year === header.academic_year,
                  ) ? (
                    <option value={header.academic_year}>{header.academic_year}</option>
                  ) : null}
                </Select>
              </div>
              <div>
                <Label htmlFor="order-semester">{t('orders.editor.semester')}</Label>
                <Select
                  id="order-semester"
                  value={header.semester}
                  disabled={readOnly}
                  onChange={(e) => setHeader({ ...header, semester: e.target.value })}
                >
                  <option value="">—</option>
                  <option value="1">1</option>
                  <option value="2">2</option>
                </Select>
              </div>
              <div>
                <Label htmlFor="order-practice-type">{t('orders.editor.practiceType')}</Label>
                <Select
                  id="order-practice-type"
                  value={header.practice_type_id}
                  disabled={readOnly || practiceTypesQuery.isLoading}
                  onChange={(e) => {
                    setHeader({ ...header, practice_type_id: e.target.value })
                  }}
                >
                  <option value="">—</option>
                  {(practiceTypesQuery.data ?? []).map((option) => (
                    <option key={option.id} value={option.id}>
                      {option.label}
                    </option>
                  ))}
                </Select>
              </div>
            </div>
            <div className="grid gap-4 md:grid-cols-2">
              {scopedFacultyId ? (
                <div>
                  <Label htmlFor="order-faculty">{t('orders.editor.faculty')}</Label>
                  <Input
                    id="order-faculty"
                    value={
                      orderId > 0 ? (order?.faculty?.name ?? '') : (placement?.faculty?.name ?? '')
                    }
                    disabled
                  />
                </div>
              ) : (
                <ReferenceSelect
                  id="order-faculty"
                  label={t('orders.editor.faculty')}
                  resource="faculties"
                  value={header.faculty_id}
                  onChange={(value) => {
                    setHeader({ ...header, faculty_id: value })
                  }}
                  placeholder={t('orders.editor.faculty')}
                  enabled={!readOnly && !placementUnavailable}
                />
              )}
              {scopedDepartmentId ? (
                <div>
                  <Label htmlFor="order-department">{t('orders.editor.department')}</Label>
                  <Input
                    id="order-department"
                    value={
                      orderId > 0
                        ? (order?.department?.name ?? '')
                        : (placement?.department?.name ?? '')
                    }
                    disabled
                  />
                </div>
              ) : (
                <ReferenceSelect
                  id="order-department"
                  label={t('orders.editor.department')}
                  resource="departments"
                  value={header.department_id}
                  onChange={(value) => {
                    setHeader({ ...header, department_id: value })
                  }}
                  placeholder={t('orders.editor.department')}
                  enabled={!readOnly && !placementUnavailable}
                  filter={
                    scopedFacultyId
                      ? { faculty_id: scopedFacultyId }
                      : header.faculty_id === ''
                        ? undefined
                        : { faculty_id: Number(header.faculty_id) }
                  }
                />
              )}
            </div>
          </fieldset>

          <fieldset className="space-y-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">{t('orders.editor.groupText')}</legend>
            <div>
              <Label htmlFor="order-title">{t('orders.editor.titleField')}</Label>
              <textarea
                id="order-title"
                className="min-h-24 w-full rounded-md border p-2"
                placeholder={t('orders.editor.titlePlaceholder')}
                value={header.title}
                disabled={readOnly}
                onChange={(e) => setHeader({ ...header, title: e.target.value })}
              />
            </div>
            <div>
              <Label htmlFor="order-preamble">{t('orders.editor.preamble')}</Label>
              <textarea
                id="order-preamble"
                className="min-h-24 w-full rounded-md border p-2"
                value={header.preamble}
                disabled={readOnly}
                onChange={(e) => setHeader({ ...header, preamble: e.target.value })}
              />
              <p className="mt-1 text-xs text-muted-foreground">
                {t('orders.editor.preambleHint')}
              </p>
            </div>
            <div>
              <Label htmlFor="order-basis">{t('orders.editor.basis')}</Label>
              <textarea
                id="order-basis"
                className="min-h-20 w-full rounded-md border p-2"
                placeholder={t('orders.editor.basisPlaceholder')}
                value={header.basis}
                disabled={readOnly}
                onChange={(e) => setHeader({ ...header, basis: e.target.value })}
              />
            </div>
          </fieldset>

          <fieldset className="space-y-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">
              {t('orders.editor.groupSignatures')}
            </legend>
            <div>
              <Label htmlFor="order-signatory">{t('orders.editor.signatory')}</Label>
              <Input
                id="order-signatory"
                placeholder={t('orders.editor.signatoryPlaceholder')}
                value={header.signatory_label}
                disabled={readOnly}
                onChange={(e) => setHeader({ ...header, signatory_label: e.target.value })}
              />
            </div>
          </fieldset>

          <details className="rounded-md border p-3">
            <summary className="cursor-pointer text-sm font-medium">
              {t('orders.editor.moreFields')}
            </summary>
            <div className="mt-3 grid gap-4 md:grid-cols-2">
              <div>
                <Label htmlFor="order-locale">{t('orders.editor.locale')}</Label>
                <Select
                  id="order-locale"
                  value={header.locale}
                  disabled={readOnly}
                  onChange={(e) =>
                    setHeader({
                      ...header,
                      locale: e.target.value as 'kk' | 'ru',
                    })
                  }
                >
                  <option value="kk">{t('orders.editor.localeKk')}</option>
                  <option value="ru">{t('orders.editor.localeRu')}</option>
                </Select>
              </div>
            </div>
          </details>

          {!readOnly ? (
            <>
              {headerDirty ? (
                <span className="text-xs text-muted-foreground">
                  {t('orders.editor.unsavedChanges')}
                </span>
              ) : null}
              <Button
                onClick={() => saveHeader.mutate()}
                disabled={saveHeader.isPending || placementUnavailable}
              >
                {saveHeader.isPending ? <Spinner /> : t('orders.editor.saveHeader')}
              </Button>
            </>
          ) : null}
        </section>
      ) : null}

      {orderId > 0 && activeTab === 'content' ? (
        <>
          <section
            id="editor-panel-content"
            role="tabpanel"
            aria-labelledby="editor-tab-content"
            className="space-y-4 rounded-lg border p-4"
          >
            <h2 className="text-lg font-semibold">{t('orders.editor.sections')}</h2>
            {!readOnly ? (
              <div className="space-y-3 rounded-md border p-3">
                <div className="grid gap-3 md:grid-cols-4">
                  <Input
                    placeholder={t('orders.editor.sectionNumber')}
                    value={section.number_label}
                    onChange={(e) => setSection({ ...section, number_label: e.target.value })}
                  />
                  <DateField
                    aria-label={t('orders.editor.sectionStartDate')}
                    value={section.starts_on}
                    clearable
                    onChange={(value) => setSection({ ...section, starts_on: value })}
                  />
                  <DateField
                    aria-label={t('orders.editor.sectionEndDate')}
                    value={section.ends_on}
                    min={section.starts_on || undefined}
                    clearable
                    onChange={(value) => setSection({ ...section, ends_on: value })}
                  />
                  <Button onClick={() => addSection.mutate()} disabled={addSection.isPending}>
                    {t('orders.editor.addSection')}
                  </Button>
                </div>
                <p className="text-xs text-muted-foreground">
                  {t('orders.editor.sectionDatesHint')}
                </p>
                <textarea
                  aria-label={t('orders.editor.sectionBodyLabel')}
                  className="min-h-20 w-full rounded-md border p-2"
                  placeholder={t('orders.editor.sectionBodyPlaceholder')}
                  value={section.body}
                  onChange={(e) => setSection({ ...section, body: e.target.value })}
                />
                <p className="text-xs text-muted-foreground">
                  {t('orders.editor.sectionBodyHint')}
                </p>
              </div>
            ) : null}

            {order?.sections.map((item, index) => (
              <SectionBlock
                key={item.id}
                orderId={orderId}
                defaultOpen={openSectionParam ? openSectionParam === String(item.id) : index === 0}
                section={item}
                facultyId={header.faculty_id}
                departmentId={header.department_id}
                readOnly={readOnly}
                canAssign={canAssign}
                onAssign={(sectionId, groupId) => setAssignTarget({ sectionId, groupId })}
                onChanged={invalidate}
                studentsAlready={studentsAlready}
                onDirtyChange={(dirty) => handleSectionDirty(item.id, dirty)}
                onToggle={(open) => {
                  if (open) {
                    setSearchParams({ section: String(item.id) }, { replace: true })
                  }
                }}
              />
            ))}
          </section>
        </>
      ) : null}

      {activeTab === 'approval' ? (
        <section
          id="editor-panel-approval"
          role="tabpanel"
          aria-labelledby="editor-tab-approval"
          className="space-y-4 rounded-lg border p-4"
        >
          <h2 className="text-lg font-semibold">{t('orders.approval.title')}</h2>
          <fieldset className="space-y-3 rounded-md border p-3">
            <legend className="px-1 text-sm font-medium">{t('orders.approval.routeTitle')}</legend>
            {readOnly ? (
              approvalRoute.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                  {t('orders.approval.routeUnavailable')}
                </p>
              ) : (
                <ol className="space-y-2 text-sm">
                  {approvalRoute.map((step, index) => (
                    <li key={`${step.role}-${index}`} className="flex flex-wrap gap-2">
                      <span className="font-medium">
                        {t('orders.approval.routeStep', { step: index + 1 })}
                      </span>
                      <span>{t(`orders.approval.roles.${step.role}`)}</span>
                      <span className="text-muted-foreground">
                        {step.user_name ?? (step.user_id === null ? '—' : `#${step.user_id}`)}
                      </span>
                    </li>
                  ))}
                </ol>
              )
            ) : order !== undefined ? (
              <OrderApprovalRouteForm
                key={`${order.id}-${routeFingerprint(serverApprovalRoute)}`}
                orderId={order.id}
                route={approvalRoute}
                dirty={routeDirty}
                approverFilter={approverFilter}
                onChange={handleRouteChange}
                onSaved={async () => {
                  setApprovalRouteDraft(null)
                  await invalidate()
                }}
              />
            ) : null}
          </fieldset>
          {orderId > 0 && order !== undefined ? (
            <OrderApprovalPanel
              order={order}
              routeDirty={routeDirty}
              viewerId={user?.id}
              showHeading={false}
              onChanged={invalidate}
            />
          ) : null}
        </section>
      ) : null}

      {orderId > 0 && activeTab === 'review' ? (
        <>
          <section
            id="order-check"
            aria-label={t('orders.editor.checklistTitle')}
            className="scroll-mt-32 space-y-3 rounded-lg border p-4"
          >
            <h2 className="text-lg font-semibold">{t('orders.editor.checklistTitle')}</h2>
            <ul className="space-y-1 text-sm">
              {checklist.map((item, index) => {
                const count = checklist.filter((entry) => entry.id === item.id).length
                const label =
                  item.id === 'header' || item.id === 'sections'
                    ? t(`orders.editor.checklist.${item.id}`)
                    : t(`orders.editor.checklist.${item.id}`, { count })

                return (
                  <li key={`${item.id}-${index}`} className="flex items-center gap-2">
                    <span aria-hidden>{item.status === 'ok' ? '✓' : '✗'}</span>
                    {item.sectionId ? (
                      <button
                        type="button"
                        className="text-left hover:underline"
                        onClick={() => gotoSection(item.sectionId!)}
                      >
                        {label}
                      </button>
                    ) : (
                      <span>{label}</span>
                    )}
                  </li>
                )
              })}
            </ul>
            <p className="text-sm text-muted-foreground">
              {checklistHasErrors
                ? t('orders.editor.checklistBlocked')
                : t('orders.editor.checklistReady')}
            </p>
          </section>

          <section
            id="editor-panel-review"
            role="tabpanel"
            aria-labelledby="editor-tab-review"
            className="space-y-3 rounded-lg border p-4"
          >
            <h2 className="text-lg font-semibold">{t('orders.editor.document')}</h2>
            {order?.document_status === 'failed' ? (
              <Alert variant="destructive">
                <div className="flex flex-wrap items-center gap-2">
                  <span>{t('orders.editor.documentFailed')}</span>
                  <Button size="sm" variant="outline" onClick={() => generate.mutate()}>
                    {t('orders.editor.retry')}
                  </Button>
                </div>
              </Alert>
            ) : null}
            <div className="flex flex-wrap items-center gap-2">
              <Button
                onClick={() => generate.mutate()}
                disabled={generate.isPending || !order?.sections.length}
              >
                {generate.isPending ? <Spinner /> : t('orders.editor.generate')}
              </Button>
              {order?.has_docx ? (
                <a
                  className={buttonVariants({ variant: 'outline' })}
                  href={orderGeneratedDocumentUrl(orderId, 'docx')}
                >
                  {t('orders.editor.downloadDocx')}
                </a>
              ) : null}
              {order?.has_pdf ? (
                <a
                  className={buttonVariants({ variant: 'outline' })}
                  href={orderGeneratedDocumentUrl(orderId, 'pdf')}
                >
                  {t('orders.editor.downloadPdf')}
                </a>
              ) : null}
              {order?.has_document ? (
                <a
                  className={buttonVariants({ variant: 'outline' })}
                  href={orderGeneratedDocumentUrl(orderId, 'scan')}
                >
                  {t('orders.editor.downloadScan')}
                </a>
              ) : null}
              <span className="text-sm text-muted-foreground">
                {t('orders.editor.status', { status: order?.document_status })}
                {order?.document_error ? ` — ${order.document_error}` : ''}
              </span>
            </div>
            {order?.has_pdf ? (
              <div className="space-y-2">
                {order.document_stale ? (
                  <Alert variant="default" className="border-amber-300 bg-amber-50 text-amber-900">
                    {t('orders.editor.previewStale')}
                  </Alert>
                ) : null}
                <div className="flex items-center justify-between">
                  <h3 className="text-sm font-medium">{t('orders.editor.previewTitle')}</h3>
                  <a
                    className="text-sm text-primary underline"
                    href={orderDocumentPreviewUrl(orderId)}
                    target="_blank"
                    rel="noopener"
                  >
                    {t('orders.editor.previewOpen')}
                  </a>
                </div>
                <iframe
                  key={order.document_generated_at ?? 'none'}
                  title={t('orders.editor.previewTitle')}
                  src={orderDocumentPreviewUrl(orderId)}
                  className="h-[70vh] w-full rounded-md border"
                />
              </div>
            ) : null}
            {warningGroups.length > 0 ? (
              <div className="space-y-2">
                <h3 className="text-sm font-medium text-amber-800">
                  {t('orders.editor.warningsTitle')}
                </h3>
                <div className="max-h-64 space-y-2 overflow-auto">
                  {warningGroups.map((group) => (
                    <details
                      key={group.key}
                      className="group rounded-md border border-amber-200 bg-amber-50/60 px-3 py-2"
                    >
                      <summary className="flex cursor-pointer list-none flex-wrap items-center gap-2 text-sm [&::-webkit-details-marker]:hidden">
                        <ChevronRight
                          aria-hidden
                          className="h-4 w-4 shrink-0 text-amber-700 transition-transform group-open:rotate-90"
                        />
                        <span className="font-medium text-amber-900">{group.name}</span>
                        {[...group.codes.entries()].map(([code, entry]) => (
                          <span
                            key={code}
                            className="rounded bg-amber-100 px-1.5 text-xs text-amber-800"
                          >
                            {entry.message}: {entry.count}
                          </span>
                        ))}
                      </summary>
                      <ul className="mt-2 space-y-1 pl-6 text-sm text-amber-800">
                        {group.items.map((warning, index) => (
                          <li key={`${warning.code}-${warning.student_id ?? index}`}>
                            {warning.section_id ? (
                              <button
                                type="button"
                                className="text-left hover:underline"
                                onClick={() => gotoSection(warning.section_id!)}
                              >
                                {warning.student_name ?? warning.student_id ?? ''} —{' '}
                                {warning.message}
                              </button>
                            ) : (
                              <span>
                                {warning.student_name ?? warning.student_id ?? ''} —{' '}
                                {warning.message}
                              </span>
                            )}
                          </li>
                        ))}
                      </ul>
                    </details>
                  ))}
                </div>
              </div>
            ) : null}
          </section>
        </>
      ) : null}

      {assignTarget !== null ? (
        <OrderAssignmentsDialog
          open
          orderId={orderId}
          sectionId={assignTarget.sectionId}
          groupId={assignTarget.groupId}
          onOpenChange={(next) => {
            if (!next) {
              setAssignTarget(null)
            }
          }}
          onDone={invalidate}
        />
      ) : null}
    </div>
  )
}

interface SectionBlockProps {
  orderId: number
  defaultOpen: boolean
  facultyId: string
  departmentId: string
  section: OrderSectionItem
  onToggle?: ((open: boolean) => void) | undefined
  readOnly: boolean
  canAssign: boolean
  onAssign: (sectionId: number, groupId?: number) => void
  onChanged: () => void
  studentsAlready: Set<number>
  onDirtyChange?: ((dirty: boolean) => void) | undefined
}

function SectionBlock({
  orderId,
  defaultOpen,
  facultyId,
  departmentId,
  section,
  onToggle,
  readOnly,
  canAssign,
  onAssign,
  onChanged,
  studentsAlready,
  onDirtyChange,
}: SectionBlockProps) {
  const { t } = useTranslation()
  const [isOpen, setIsOpen] = useState(defaultOpen)
  const [editing, setEditing] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [draft, setDraft] = useState({
    number_label: section.number_label ?? '',
    body: section.body ?? '',
    starts_on: section.starts_on ?? '',
    ends_on: section.ends_on ?? '',
  })
  const [sectionError, setSectionError] = useState<string | null>(null)
  const [groupDirty, setGroupDirty] = useState(false)
  const sectionDraftDirty =
    editing &&
    (draft.number_label !== (section.number_label ?? '') ||
      draft.body !== (section.body ?? '') ||
      draft.starts_on !== (section.starts_on ?? '') ||
      draft.ends_on !== (section.ends_on ?? ''))

  useEffect(() => {
    onDirtyChange?.(sectionDraftDirty || groupDirty)
  }, [sectionDraftDirty, groupDirty, onDirtyChange])

  const saveSection = useMutation({
    mutationFn: () =>
      updateOrderSection(orderId, section.id, {
        number_label: draft.number_label.trim() === '' ? null : draft.number_label.trim(),
        body: draft.body === '' ? null : draft.body,
        starts_on: draft.starts_on === '' ? null : draft.starts_on,
        ends_on: draft.ends_on === '' ? null : draft.ends_on,
      }),
    onSuccess: () => {
      setEditing(false)
      setSectionError(null)
      onChanged()
    },
    onError: (failure) => setSectionError(toApiError(failure).message),
  })

  const deleteSection = useMutation({
    mutationFn: () => deleteOrderSection(orderId, section.id),
    onSuccess: () => {
      setConfirmDelete(false)
      setSectionError(null)
      onChanged()
    },
    onError: (failure) => setSectionError(toApiError(failure).message),
  })

  const startEditing = (event: React.MouseEvent) => {
    event.preventDefault()
    const details = (event.currentTarget as HTMLElement).closest('details')

    if (details) {
      details.open = true
    }

    setIsOpen(true)
    setDraft({
      number_label: section.number_label ?? '',
      body: section.body ?? '',
      starts_on: section.starts_on ?? '',
      ends_on: section.ends_on ?? '',
    })
    setEditing(true)
  }

  return (
    <details
      id={`order-section-${section.id}`}
      open={defaultOpen}
      className="scroll-mt-32 rounded-md border p-3"
      onToggle={(event) => {
        setIsOpen(event.currentTarget.open)
        onToggle?.(event.currentTarget.open)
      }}
    >
      <summary className="flex cursor-pointer list-none items-start justify-between gap-3 [&::-webkit-details-marker]:hidden">
        <div className="flex items-start gap-2">
          <ChevronRight
            aria-hidden
            data-testid={`section-chevron-${section.id}`}
            className={`mt-1 h-4 w-4 shrink-0 transition-transform ${isOpen ? 'rotate-90' : ''}`}
          />
          <div>
            <div className="font-medium">
              {section.number_label !== null ? `${section.number_label}. ` : ''}
              {section.body}
            </div>
            <div className="text-xs text-muted-foreground">
              {section.starts_on ?? '—'} — {section.ends_on ?? '—'} · {section.groups.length}{' '}
              {t('orders.editor.summaryGroups')} ·{' '}
              {section.groups.reduce((total, group) => total + group.students.length, 0)}{' '}
              {t('orders.editor.summaryStudents')}
            </div>
          </div>
          {!readOnly ? (
            <span className="flex shrink-0 gap-1">
              <Button size="sm" variant="ghost" onClick={startEditing}>
                <Pencil aria-hidden className="h-3.5 w-3.5" />
                {t('orders.editor.edit')}
              </Button>
              <Button
                size="sm"
                variant="outline"
                onClick={(event) => {
                  event.preventDefault()
                  setConfirmDelete(true)
                }}
              >
                {t('orders.editor.deleteSection')}
              </Button>
            </span>
          ) : null}
          {canAssign ? (
            <span className="flex shrink-0 items-center gap-2">
              <Button
                size="sm"
                variant="outline"
                disabled={!readOnly}
                title={
                  readOnly
                    ? t('orders.assignment.fromOrder.action')
                    : t('orders.assignment.fromOrder.draftDisabled')
                }
                onClick={(event) => {
                  event.preventDefault()
                  onAssign(section.id)
                }}
              >
                {t('orders.assignment.fromOrder.action')}
              </Button>
              {!readOnly ? (
                <span className="text-xs text-muted-foreground">
                  {t('orders.assignment.fromOrder.draftDisabled')}
                </span>
              ) : null}
            </span>
          ) : null}
        </div>
      </summary>

      {editing && !readOnly ? (
        <div className="mt-3 space-y-2 rounded-md border bg-muted/40 p-3">
          <div className="grid gap-2 md:grid-cols-4">
            <Input
              aria-label={t('orders.editor.sectionNumber')}
              value={draft.number_label}
              onChange={(e) => setDraft({ ...draft, number_label: e.target.value })}
            />
            <DateField
              aria-label={t('orders.editor.sectionStartDate')}
              value={draft.starts_on}
              clearable
              onChange={(value) => setDraft({ ...draft, starts_on: value })}
            />
            <DateField
              aria-label={t('orders.editor.sectionEndDate')}
              value={draft.ends_on}
              min={draft.starts_on || undefined}
              clearable
              onChange={(value) => setDraft({ ...draft, ends_on: value })}
            />
            <span className="flex gap-1">
              <Button
                size="sm"
                onClick={() => saveSection.mutate()}
                disabled={saveSection.isPending}
              >
                {saveSection.isPending ? <Spinner /> : t('orders.editor.save')}
              </Button>
              <Button size="sm" variant="outline" onClick={() => setEditing(false)}>
                {t('orders.editor.cancel')}
              </Button>
            </span>
          </div>
          <p className="text-xs text-muted-foreground">{t('orders.editor.sectionDatesHint')}</p>
          <textarea
            aria-label={t('orders.editor.sectionBodyLabel')}
            className="min-h-20 w-full rounded-md border p-2"
            value={draft.body}
            onChange={(e) => setDraft({ ...draft, body: e.target.value })}
          />
          {sectionError ? <Alert variant="destructive">{sectionError}</Alert> : null}
        </div>
      ) : null}

      <div className="mt-3 space-y-3">
        {section.groups.map((group) => (
          <GroupBlock
            key={group.id}
            orderId={orderId}
            sectionId={section.id}
            group={group}
            readOnly={readOnly}
            canAssign={canAssign}
            onAssign={(groupId) => onAssign(section.id, groupId)}
            onChanged={onChanged}
          />
        ))}

        {!readOnly ? (
          section.starts_on !== null && section.ends_on !== null ? (
            <GroupCard
              orderId={orderId}
              sectionId={section.id}
              facultyId={facultyId}
              departmentId={departmentId}
              groups={section.groups}
              studentsAlready={studentsAlready}
              onAdded={onChanged}
              onDirtyChange={setGroupDirty}
            />
          ) : (
            <p className="text-xs text-muted-foreground">
              {t('orders.editor.groupCardNeedsDates')}
            </p>
          )
        ) : null}
      </div>

      <ConfirmDialog
        open={confirmDelete}
        onOpenChange={setConfirmDelete}
        title={t('orders.editor.deleteSectionTitle')}
        description={t('orders.editor.deleteSectionDescription', {
          number: section.number_label ?? '—',
        })}
        isPending={deleteSection.isPending}
        errorMessage={sectionError ?? undefined}
        onConfirm={() => deleteSection.mutate()}
      />
    </details>
  )
}

interface GroupCardProps {
  orderId: number
  sectionId: number
  facultyId: string
  departmentId: string
  groups: OrderGroupItem[]
  studentsAlready: Set<number>
  onAdded: () => void
  onDirtyChange?: ((dirty: boolean) => void) | undefined
}

interface GroupBlockDraft {
  studentIds: number[]
  institutionId: number
  extraInstitutionIds: number[]
  placeLabel: string
  tutorId: number
  supervisorLabel: string
}

/**
 * Group card (spec 123): pick a group, tick the students who are needed,
 * then distribute them into blocks — each block has one tutor (ППС) and
 * one main place (FK into placements) plus optional extra places that
 * only enter the printed label. One submit creates the group table and
 * every block row atomically. Students already in the order are shown
 * disabled; students left unticked are simply not added.
 */
function GroupCard({
  orderId,
  sectionId,
  facultyId,
  departmentId,
  groups,
  studentsAlready,
  onAdded,
  onDirtyChange,
}: GroupCardProps) {
  const [groupId, setGroupId] = useState('')
  const [groupLabel, setGroupLabel] = useState('')
  const [checkedIds, setCheckedIds] = useState<number[] | null>(null)
  const [blocks, setBlocks] = useState<GroupBlockDraft[]>([])
  const [mainPlaces, setMainPlaces] = useState<SelectedInstitution[]>([])
  const [extraPlaces, setExtraPlaces] = useState<SelectedInstitution[]>([])
  const [placeLabel, setPlaceLabel] = useState('')
  const [tutorId, setTutorId] = useState('')
  const [supervisorLabel, setSupervisorLabel] = useState('')
  const [error, setError] = useState<string | null>(null)
  const { t } = useTranslation()

  const loadGroups = useCallback(
    (search: string) =>
      loadGroupOptions(
        search,
        facultyId === '' ? undefined : facultyId,
        departmentId === '' ? undefined : departmentId,
      ),
    [facultyId, departmentId],
  )

  const rosterQuery = useQuery({
    queryKey: ['order-group-roster', groupId],
    queryFn: () => listGroupStudents(Number(groupId)),
    enabled: groupId !== '',
    retry: false,
  })

  const roster = rosterQuery.data ?? []
  const skipped = roster.filter((student) => studentsAlready.has(student.id))
  const fresh = roster.filter((student) => !studentsAlready.has(student.id))
  const existingGroup =
    groupId === '' ? undefined : groups.find((group) => group.group_id === Number(groupId))
  const duplicateGroup = existingGroup !== undefined

  const blockedIds = new Set(blocks.flatMap((block) => block.studentIds))
  const pool = fresh.filter((student) => !blockedIds.has(student.id))
  const checkedEffective = (checkedIds ?? fresh.map((student) => student.id)).filter((id) =>
    pool.some((student) => student.id === id),
  )

  const resetBuilder = () => {
    setMainPlaces([])
    setExtraPlaces([])
    setPlaceLabel('')
    setTutorId('')
    setSupervisorLabel('')
    setCheckedIds(null)
  }

  const chooseGroup = (value: string) => {
    setGroupId(value)
    setGroupLabel('')
    setBlocks([])
    resetBuilder()
  }

  const composePlaceLabel = (main: SelectedInstitution[], extras: SelectedInstitution[]) => {
    const unique = new Map<number, SelectedInstitution>()

    for (const place of [...main, ...extras]) {
      unique.set(place.id, place)
    }

    return [...unique.values()].map((place) => place.name).join(', ')
  }

  const chooseMainPlaces = (next: SelectedInstitution[]) => {
    // Spec 123: exactly one main place per block; picking another one
    // replaces the previous (extras are planned separately).
    const capped = next.slice(-1)
    const mainId = capped[0]?.id
    const filteredExtras =
      mainId === undefined ? extraPlaces : extraPlaces.filter((place) => place.id !== mainId)

    setMainPlaces(capped)
    setExtraPlaces(filteredExtras)
    setPlaceLabel(composePlaceLabel(capped, filteredExtras))
  }

  const chooseExtraPlaces = (next: SelectedInstitution[]) => {
    const mainIds = new Set(mainPlaces.map((place) => place.id))
    const filtered = next.filter((place) => !mainIds.has(place.id))

    setExtraPlaces(filtered)
    setPlaceLabel(composePlaceLabel(mainPlaces, filtered))
  }

  const chooseTutor = async (value: string) => {
    setTutorId(value)

    if (value === '') {
      setSupervisorLabel('')
      return
    }

    try {
      const user = await getUser(Number(value))
      setSupervisorLabel(composeSupervisorLabel(user))
    } catch {
      // keep the manual label
    }
  }

  const canBuildBlock =
    checkedEffective.length > 0 &&
    mainPlaces.length === 1 &&
    tutorId !== '' &&
    placeLabel.trim() !== '' &&
    supervisorLabel.trim() !== ''

  const addBlock = () => {
    const main = mainPlaces[0]

    if (!canBuildBlock || main === undefined) {
      return
    }

    setBlocks((current) => [
      ...current,
      {
        studentIds: checkedEffective,
        institutionId: main.id,
        extraInstitutionIds: extraPlaces.map((place) => place.id).filter((id) => id !== main.id),
        placeLabel: placeLabel.trim(),
        tutorId: Number(tutorId),
        supervisorLabel: supervisorLabel.trim(),
      },
    ])
    resetBuilder()
  }

  const removeBlock = (index: number) => {
    setBlocks((current) => current.filter((_, blockIndex) => blockIndex !== index))
    setCheckedIds(null)
  }

  const totalBlocked = blocks.reduce((sum, block) => sum + block.studentIds.length, 0)

  const add = useMutation({
    mutationFn: async () => {
      // An existing group cannot be created twice; append the selected
      // blocks to it instead. One request keeps the append atomic.
      if (existingGroup !== undefined) {
        await bulkAddOrderStudents(orderId, existingGroup.id, {
          blocks: blocks.map((block) => ({
            student_ids: block.studentIds,
            institution_id: block.institutionId,
            extra_institution_ids: block.extraInstitutionIds,
            place_label: block.placeLabel,
            tutor_id: block.tutorId,
            supervisor_label: block.supervisorLabel,
          })),
        })

        return { added: totalBlocked, skipped: skipped.length, appended: true }
      }

      await createOrderGroup(orderId, sectionId, {
        group_id: Number(groupId),
        group_label: groupLabel.trim() === '' ? null : groupLabel.trim(),
        blocks: blocks.map((block) => ({
          student_ids: block.studentIds,
          institution_id: block.institutionId,
          extra_institution_ids: block.extraInstitutionIds,
          place_label: block.placeLabel,
          tutor_id: block.tutorId,
          supervisor_label: block.supervisorLabel,
        })),
      })

      return { added: totalBlocked, skipped: skipped.length, appended: false }
    },
    onSuccess: ({ added, skipped: skippedCount, appended }) => {
      if (appended) {
        toast.success(t('orders.editor.groupAppended', { count: added }))
      } else {
        toast.success(
          skippedCount > 0
            ? t('orders.editor.groupAddedSkipped', { added, skipped: skippedCount })
            : t('orders.editor.groupAdded', { count: added }),
        )
        setGroupId('')
        setGroupLabel('')
      }

      setBlocks([])
      resetBuilder()
      setError(null)
      onAdded()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  // A half-filled block would be silently lost when creating/appending:
  // require the user to add it (or clear the fields) first.
  const hasDraftBlock =
    mainPlaces.length > 0 ||
    extraPlaces.length > 0 ||
    tutorId !== '' ||
    supervisorLabel.trim() !== ''

  const canAdd = groupId !== '' && blocks.length > 0 && !hasDraftBlock
  const groupCardDirty = hasDraftBlock || blocks.length > 0 || checkedIds !== null

  useEffect(() => {
    onDirtyChange?.(groupCardDirty)
  }, [groupCardDirty, onDirtyChange])

  return (
    <div className="space-y-3 rounded-md border border-dashed p-3">
      <div className="space-y-2">
        <h3 className="text-sm font-medium">{t('orders.editor.groupComposition')}</h3>
        <div className="grid gap-3 md:grid-cols-2">
          <div>
            <SearchSelect
              id={`group-${sectionId}`}
              label={t('orders.editor.group')}
              value={groupId}
              onChange={chooseGroup}
              load={loadGroups}
              queryKey={`order-groups-${facultyId}-${departmentId}`}
              placeholder={t('orders.editor.groupPlaceholder')}
            />
            <div className="mt-1 text-xs text-muted-foreground">
              {groupId === ''
                ? t('orders.editor.groupHint')
                : rosterQuery.isLoading
                  ? t('orders.editor.loadingStudents')
                  : t('orders.editor.rosterSummary', {
                      total: roster.length,
                      fresh: fresh.length,
                    }) +
                    (skipped.length > 0
                      ? t('orders.editor.rosterSkipped', { skipped: skipped.length })
                      : '')}
            </div>
          </div>
          <div>
            {existingGroup !== undefined ? (
              <>
                <p className="text-sm font-medium">{t('orders.editor.groupLabel')}</p>
                <p className="py-2 text-sm">{existingGroup.group_label}</p>
                <p className="mt-1 text-xs text-muted-foreground">
                  {t('orders.editor.groupExistsAppend')}
                </p>
              </>
            ) : (
              <>
                <Label htmlFor={`group-label-${sectionId}`}>{t('orders.editor.groupLabel')}</Label>
                <Input
                  id={`group-label-${sectionId}`}
                  value={groupLabel}
                  placeholder={t('orders.editor.groupLabelPlaceholder')}
                  onChange={(event) => setGroupLabel(event.target.value)}
                />
                <p className="mt-1 text-xs text-muted-foreground">
                  {t('orders.editor.groupLabelHint')}
                </p>
              </>
            )}
          </div>
        </div>
      </div>

      {groupId !== '' && roster.length > 0 ? (
        <div className="space-y-2">
          <h3 className="text-sm font-medium">{t('orders.editor.blockStudents')}</h3>
          <div className="max-h-56 overflow-auto rounded-md border p-2 text-sm">
            <ul className="space-y-1">
              {roster.map((student) => {
                const alreadyInOrder = studentsAlready.has(student.id)
                const inBlock = blockedIds.has(student.id)
                const disabled = alreadyInOrder || inBlock

                return (
                  <li key={student.id} className="flex items-center gap-2">
                    <input
                      type="checkbox"
                      aria-label={student.full_name}
                      checked={!disabled && checkedEffective.includes(student.id)}
                      disabled={disabled}
                      onChange={(event) => {
                        setCheckedIds((current) => {
                          const base = current ?? fresh.map((entry) => entry.id)

                          return event.target.checked
                            ? [...base, student.id]
                            : base.filter((id) => id !== student.id)
                        })
                      }}
                    />
                    <span>{student.full_name}</span>
                    {alreadyInOrder ? (
                      <span className="text-muted-foreground">
                        {t('orders.editor.alreadyInOrder')}
                      </span>
                    ) : inBlock ? (
                      <span className="text-muted-foreground">{t('orders.editor.inBlock')}</span>
                    ) : null}
                  </li>
                )
              })}
            </ul>
          </div>
        </div>
      ) : null}

      {blocks.length > 0 ? (
        <div className="space-y-2">
          <h3 className="text-sm font-medium">{t('orders.editor.blocksTitle')}</h3>
          <ul className="space-y-1 text-sm">
            {blocks.map((block, index) => (
              <li
                key={`${block.institutionId}-${block.tutorId}-${index}`}
                className="flex items-center justify-between gap-2 rounded-md border px-2 py-1"
              >
                <span>
                  {block.placeLabel} — {block.supervisorLabel.split('\n')[0]} (
                  {t('orders.editor.blockStudentsCount', { count: block.studentIds.length })})
                </span>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => removeBlock(index)}
                  disabled={add.isPending}
                >
                  {t('orders.editor.removeBlock')}
                </Button>
              </li>
            ))}
          </ul>
        </div>
      ) : null}

      <div className="space-y-2">
        <h3 className="text-sm font-medium">{t('orders.editor.groupPlaces')}</h3>
        <div className="grid gap-3 md:grid-cols-2">
          <InstitutionMultiSelect
            id={`group-place-${sectionId}`}
            label={t('orders.editor.place')}
            selected={mainPlaces}
            onChange={chooseMainPlaces}
            placeholder={t('orders.editor.placePlaceholder')}
          />
          <InstitutionMultiSelect
            id={`group-extra-places-${sectionId}`}
            label={t('orders.editor.extraPlaces')}
            selected={extraPlaces}
            onChange={chooseExtraPlaces}
            placeholder={t('orders.editor.placePlaceholder')}
          />
          <div>
            <Label htmlFor={`group-place-label-${sectionId}`}>{t('orders.editor.placeText')}</Label>
            <Input
              id={`group-place-label-${sectionId}`}
              value={placeLabel}
              placeholder={t('orders.editor.placeTextPlaceholder')}
              onChange={(event) => setPlaceLabel(event.target.value)}
            />
            <p className="mt-1 text-xs text-muted-foreground">
              {t('orders.editor.extraPlacesHint')}
            </p>
          </div>
        </div>
      </div>

      <div className="space-y-2">
        <h3 className="text-sm font-medium">{t('orders.editor.groupSupervisor')}</h3>
        <div className="grid gap-3 md:grid-cols-2">
          <div>
            <SearchSelect
              id={`group-tutor-${sectionId}`}
              label={t('orders.editor.supervisor')}
              value={tutorId}
              onChange={(value) => void chooseTutor(value)}
              load={loadTeacherOptions}
              queryKey="order-teachers"
              placeholder={t('orders.editor.supervisorPlaceholder')}
            />
            <p className="mt-1 text-xs text-muted-foreground">
              {t('orders.editor.supervisorHint')}
            </p>
          </div>
          <div>
            <Label htmlFor={`group-supervisor-${sectionId}`}>
              {t('orders.editor.supervisorLabel')}
            </Label>
            <textarea
              id={`group-supervisor-${sectionId}`}
              className="min-h-16 w-full rounded-md border p-2 text-sm"
              value={supervisorLabel}
              placeholder={t('orders.editor.supervisorLabelPlaceholder')}
              onChange={(event) => setSupervisorLabel(event.target.value)}
            />
            <p className="mt-1 text-xs text-muted-foreground">
              {t('orders.editor.supervisorLabelHint')}
            </p>
          </div>
        </div>
      </div>

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      {hasDraftBlock ? (
        <p className="text-xs text-muted-foreground">{t('orders.editor.addBlockFirst')}</p>
      ) : null}

      <div className="flex flex-wrap items-center gap-2">
        <Button
          data-testid="add-block"
          size="sm"
          variant="outline"
          onClick={addBlock}
          disabled={add.isPending || !canBuildBlock}
        >
          {t('orders.editor.addBlock', { count: checkedEffective.length })}
        </Button>
        <Button
          data-testid="add-group"
          size="sm"
          onClick={() => add.mutate()}
          disabled={add.isPending || !canAdd}
        >
          {add.isPending ? (
            <Spinner />
          ) : duplicateGroup ? (
            t('orders.editor.appendGroup', { count: totalBlocked })
          ) : (
            t('orders.editor.addGroup', { count: totalBlocked })
          )}
        </Button>
      </div>
    </div>
  )
}

interface GroupBlockProps {
  orderId: number
  sectionId: number
  group: OrderGroupItem
  readOnly: boolean
  canAssign: boolean
  onAssign: (groupId: number) => void
  onChanged: () => void
}

function GroupBlock({
  orderId,
  sectionId,
  group,
  readOnly,
  canAssign,
  onAssign,
  onChanged,
}: GroupBlockProps) {
  const [selected, setSelected] = useState<number[]>([])
  const [bulkPlaces, setBulkPlaces] = useState<SelectedInstitution[]>([])
  const [bulkPlaceLabel, setBulkPlaceLabel] = useState('')
  const [bulkTutorId, setBulkTutorId] = useState('')
  const [bulkSupervisorLabel, setBulkSupervisorLabel] = useState('')
  const [editing, setEditing] = useState<number | null>(null)
  const [editingLabel, setEditingLabel] = useState(false)
  const [labelDraft, setLabelDraft] = useState(group.group_label)
  const [editPlace, setEditPlace] = useState('')
  const [editSupervisor, setEditSupervisor] = useState('')
  const [confirmGroupDelete, setConfirmGroupDelete] = useState(false)
  const [rowToDelete, setRowToDelete] = useState<OrderGroupStudentItem | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [page, setPage] = useState(1)
  const { t } = useTranslation()

  const pageSize = 10
  const pageCount = Math.max(1, Math.ceil(group.students.length / pageSize))
  const currentPage = Math.min(page, pageCount)
  const visibleStudents = group.students.slice((currentPage - 1) * pageSize, currentPage * pageSize)

  const toggle = (id: number) => {
    setSelected((current) =>
      current.includes(id) ? current.filter((value) => value !== id) : [...current, id],
    )
  }

  const pageSelected =
    visibleStudents.length > 0 && visibleStudents.every((student) => selected.includes(student.id))

  const togglePage = () => {
    setSelected((current) => {
      const pageIds = visibleStudents.map((student) => student.id)

      return pageSelected
        ? current.filter((id) => !pageIds.includes(id))
        : [...new Set([...current, ...pageIds])]
    })
  }

  const selectWholeGroup = () => {
    setSelected(group.students.map((student) => student.id))
  }

  const chooseBulkPlaces = (next: SelectedInstitution[]) => {
    // Spec 123: one main place per row set; extra places live only in
    // the editable text label.
    const capped = next.slice(-1)
    setBulkPlaces(capped)
    setBulkPlaceLabel(capped.map((place) => place.name).join(', '))
  }

  const bulkTutor = async (value: string) => {
    setBulkTutorId(value)

    if (value === '') {
      setBulkSupervisorLabel('')
      return
    }

    try {
      const user = await getUser(Number(value))
      setBulkSupervisorLabel(composeSupervisorLabel(user))
    } catch {
      // keep the manual label
    }
  }

  const bulkApply = useMutation({
    mutationFn: async () => {
      for (const rowId of selected) {
        await updateOrderStudent(orderId, group.id, rowId, {
          institution_id: bulkPlaces[0]!.id,
          place_label: bulkPlaceLabel.trim(),
          tutor_id: Number(bulkTutorId),
          supervisor_label: bulkSupervisorLabel.trim(),
        })
      }

      return selected.length
    },
    onSuccess: (count) => {
      toast.success(t('orders.editor.rowsUpdated', { count }))
      setSelected([])
      setError(null)
      onChanged()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  const saveRow = useMutation({
    mutationFn: (rowId: number) =>
      updateOrderStudent(orderId, group.id, rowId, {
        place_label: editPlace.trim(),
        supervisor_label: editSupervisor.trim(),
      }),
    onSuccess: () => {
      setEditing(null)
      setError(null)
      onChanged()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  const startEditing = (studentId: number, place: string, supervisor: string) => {
    setEditing(studentId)
    setEditPlace(place)
    setEditSupervisor(supervisor)
  }

  const bulkReady =
    bulkPlaces.length === 1 &&
    bulkTutorId !== '' &&
    bulkPlaceLabel.trim() !== '' &&
    bulkSupervisorLabel.trim() !== ''

  const deleteGroup = useMutation({
    mutationFn: () => deleteOrderGroup(orderId, sectionId, group.id),
    onSuccess: () => {
      setConfirmGroupDelete(false)
      setError(null)
      onChanged()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  const deleteRow = useMutation({
    mutationFn: (rowId: number) => deleteOrderStudent(orderId, group.id, rowId),
    onSuccess: () => {
      setRowToDelete(null)
      setError(null)
      onChanged()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  const saveGroupLabel = useMutation({
    mutationFn: () =>
      updateOrderGroup(orderId, sectionId, group.id, {
        group_label: labelDraft.trim(),
      }),
    onSuccess: () => {
      setEditingLabel(false)
      setError(null)
      onChanged()
    },
    onError: (failure) => setError(toApiError(failure).message),
  })

  return (
    <div className="ml-4 space-y-2 border-l pl-3">
      <div className="flex items-center justify-between gap-2">
        {editingLabel && !readOnly ? (
          <span className="flex flex-1 items-center gap-1">
            <Input
              aria-label={t('orders.editor.groupLabel')}
              className="max-w-md"
              value={labelDraft}
              onChange={(event) => setLabelDraft(event.target.value)}
            />
            <Button
              size="sm"
              onClick={() => saveGroupLabel.mutate()}
              disabled={saveGroupLabel.isPending || labelDraft.trim() === ''}
            >
              {saveGroupLabel.isPending ? <Spinner /> : t('orders.editor.save')}
            </Button>
            <Button size="sm" variant="outline" onClick={() => setEditingLabel(false)}>
              {t('orders.editor.cancel')}
            </Button>
          </span>
        ) : (
          <>
            <div className="font-medium">{group.group_label}</div>
            {canAssign ? (
              <span className="flex items-center gap-2">
                <Button
                  size="sm"
                  variant="outline"
                  disabled={!readOnly}
                  title={
                    readOnly
                      ? t('orders.assignment.fromOrder.action')
                      : t('orders.assignment.fromOrder.draftDisabled')
                  }
                  onClick={() => onAssign(group.id)}
                >
                  {t('orders.assignment.fromOrder.action')}
                </Button>
                {!readOnly ? (
                  <span className="text-xs text-muted-foreground">
                    {t('orders.assignment.fromOrder.draftDisabled')}
                  </span>
                ) : null}
              </span>
            ) : null}
            {!readOnly ? (
              <span className="flex gap-1">
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() => {
                    setLabelDraft(group.group_label)
                    setEditingLabel(true)
                  }}
                >
                  <Pencil aria-hidden className="h-3.5 w-3.5" />
                  {t('orders.editor.edit')}
                </Button>
                <Button size="sm" variant="outline" onClick={() => setConfirmGroupDelete(true)}>
                  {t('orders.editor.deleteGroup')}
                </Button>
              </span>
            ) : null}
          </>
        )}
      </div>

      {!readOnly && selected.length > 0 ? (
        <div className="space-y-2 rounded-md border bg-muted/40 p-2">
          <div className="text-sm">
            {t('orders.editor.applyToSelected', { count: selected.length })}
          </div>
          <div className="space-y-2">
            <div className="text-xs font-medium text-muted-foreground">
              {t('orders.editor.groupPlaces')}
            </div>
            <div className="grid gap-2 md:grid-cols-2">
              <InstitutionMultiSelect
                id={`bulk-place-${group.id}`}
                label={t('orders.editor.placeShort')}
                selected={bulkPlaces}
                onChange={chooseBulkPlaces}
                placeholder={t('orders.editor.institution')}
              />
              <Input
                placeholder={t('orders.editor.placeShortText')}
                value={bulkPlaceLabel}
                onChange={(event) => setBulkPlaceLabel(event.target.value)}
              />
            </div>
            <div className="text-xs font-medium text-muted-foreground">
              {t('orders.editor.groupSupervisor')}
            </div>
            <div className="grid gap-2 md:grid-cols-2">
              <SearchSelect
                id={`bulk-tutor-${group.id}`}
                label={t('orders.editor.supervisor')}
                value={bulkTutorId}
                onChange={(value) => void bulkTutor(value)}
                load={loadTeacherOptions}
                queryKey="order-teachers"
                placeholder={t('orders.editor.teacherPlaceholder')}
              />
              <Input
                placeholder={t('orders.editor.supervisorLabel')}
                value={bulkSupervisorLabel}
                onChange={(event) => setBulkSupervisorLabel(event.target.value)}
              />
            </div>
          </div>
          <div className="flex gap-2">
            <Button
              data-testid="bulk-apply"
              size="sm"
              onClick={() => bulkApply.mutate()}
              disabled={bulkApply.isPending || !bulkReady}
            >
              {bulkApply.isPending ? <Spinner /> : t('orders.editor.apply')}
            </Button>
            <Button size="sm" variant="outline" onClick={() => setSelected([])}>
              {t('orders.editor.reset')}
            </Button>
          </div>
        </div>
      ) : null}

      {error ? <Alert variant="destructive">{error}</Alert> : null}

      <table className="w-full border-collapse text-sm">
        <thead>
          <tr className="border-b">
            {!readOnly ? (
              <th className="w-8 p-1">
                <input
                  type="checkbox"
                  aria-label={t('orders.editor.selectAll')}
                  checked={pageSelected}
                  onChange={togglePage}
                />
              </th>
            ) : null}
            <th className="p-1 text-left">{t('orders.editor.colNo')}</th>
            <th className="p-1 text-left">{t('orders.editor.colStudent')}</th>
            <th className="p-1 text-left">{t('orders.editor.colPlace')}</th>
            <th className="p-1 text-left">{t('orders.editor.colSupervisor')}</th>
            <th />
          </tr>
        </thead>
        <tbody>
          {visibleStudents.map((student) => {
            const isEditing = editing === student.id

            return (
              <tr key={student.id} className="border-b align-top">
                {!readOnly ? (
                  <td className="p-1">
                    <input
                      type="checkbox"
                      aria-label={t('orders.editor.selectStudent', {
                        name: student.student_name ?? student.student_id,
                      })}
                      checked={selected.includes(student.id)}
                      onChange={() => toggle(student.id)}
                    />
                  </td>
                ) : null}
                <td className="p-1">{student.row_no}</td>
                <td className="p-1">{student.student_name ?? student.student_id}</td>
                <td className="p-1">
                  {isEditing ? (
                    <textarea
                      className="min-h-16 w-full rounded-md border p-1 whitespace-pre-line"
                      value={editPlace}
                      onChange={(event) => setEditPlace(event.target.value)}
                    />
                  ) : (
                    <>
                      {student.place_label.split('\n')[0]}
                      {student.place_label.split('\n').length > 1 ? (
                        <span className="text-muted-foreground">
                          {' '}
                          +{student.place_label.split('\n').length - 1}
                        </span>
                      ) : null}
                    </>
                  )}
                </td>
                <td className="max-w-56 p-1">
                  {isEditing ? (
                    <textarea
                      className="min-h-16 w-full rounded-md border p-1 whitespace-pre-line"
                      value={editSupervisor}
                      onChange={(event) => setEditSupervisor(event.target.value)}
                    />
                  ) : (
                    <span className="block truncate" title={student.supervisor_label}>
                      {student.supervisor_label}
                    </span>
                  )}
                </td>
                <td className="p-1 text-right">
                  {!readOnly ? (
                    isEditing ? (
                      <div className="flex justify-end gap-1">
                        <Button
                          size="sm"
                          onClick={() => saveRow.mutate(student.id)}
                          disabled={saveRow.isPending}
                        >
                          {t('orders.editor.save')}
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => setEditing(null)}>
                          {t('orders.editor.cancel')}
                        </Button>
                      </div>
                    ) : (
                      <div className="flex justify-end gap-1">
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() =>
                            startEditing(student.id, student.place_label, student.supervisor_label)
                          }
                        >
                          {t('orders.editor.edit')}
                        </Button>
                        <Button
                          aria-label={t('orders.editor.remove')}
                          size="sm"
                          variant="outline"
                          onClick={() => setRowToDelete(student)}
                        >
                          ×
                        </Button>
                      </div>
                    )
                  ) : null}
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>

      {group.students.length > pageSize ? (
        <div className="flex flex-wrap items-center gap-2 pt-2 text-sm">
          <Button
            size="sm"
            variant="outline"
            disabled={currentPage <= 1}
            onClick={() => setPage(currentPage - 1)}
          >
            {t('orders.editor.pagePrev')}
          </Button>
          {Array.from({ length: pageCount }, (_, index) => index + 1).map((number) => (
            <Button
              key={number}
              size="sm"
              variant={number === currentPage ? 'default' : 'outline'}
              onClick={() => setPage(number)}
            >
              {number}
            </Button>
          ))}
          <Button
            size="sm"
            variant="outline"
            disabled={currentPage >= pageCount}
            onClick={() => setPage(currentPage + 1)}
          >
            {t('orders.editor.pageNext')}
          </Button>
          <span className="text-muted-foreground">
            {t('orders.editor.pageOf', {
              page: currentPage,
              pages: pageCount,
              total: group.students.length,
            })}
          </span>
          {!readOnly ? (
            <Button size="sm" variant="ghost" onClick={selectWholeGroup}>
              {t('orders.editor.selectWholeGroup', { count: group.students.length })}
            </Button>
          ) : null}
        </div>
      ) : null}

      <ConfirmDialog
        open={confirmGroupDelete}
        onOpenChange={setConfirmGroupDelete}
        title={t('orders.editor.deleteGroupTitle')}
        description={t('orders.editor.deleteGroupDescription', { name: group.group_label })}
        isPending={deleteGroup.isPending}
        errorMessage={error ?? undefined}
        onConfirm={() => deleteGroup.mutate()}
      />

      <ConfirmDialog
        open={rowToDelete !== null}
        onOpenChange={(open) => {
          if (!open) {
            setRowToDelete(null)
          }
        }}
        title={t('orders.editor.deleteRowTitle')}
        description={t('orders.editor.deleteRowDescription', {
          name: rowToDelete?.student_name ?? rowToDelete?.student_id ?? '',
        })}
        isPending={deleteRow.isPending}
        errorMessage={error ?? undefined}
        onConfirm={() => {
          if (rowToDelete !== null) {
            deleteRow.mutate(rowToDelete.id)
          }
        }}
      />
    </div>
  )
}
