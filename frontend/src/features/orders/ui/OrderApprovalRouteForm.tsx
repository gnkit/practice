import { zodResolver } from '@hookform/resolvers/zod'
import { useEffect, useMemo, useState } from 'react'
import { Controller, useForm, useWatch } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Alert } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Spinner } from '@/components/ui/spinner'
import { UserSelect } from '@/features/users/ui/UserSelect'
import type { UsersQuery } from '@/features/users/api/usersApi'
import { toApiError } from '@/lib/api-error'
import { updateOrder, type ApprovalRouteStep } from '../api/ordersApi'
import { approvalRouteSchema, type ApprovalRouteValues } from '../model/schemas'

const APPROVAL_ROLE_ORDER = [
  'department_head',
  'dean',
  'vice_rector',
  'academic_office',
  'rector',
] as const

export interface OrderApprovalRouteFormProps {
  orderId: number
  route: ApprovalRouteStep[]
  dirty: boolean
  approverFilter: (role: string) => UsersQuery['filter'] | undefined
  onSaved: () => Promise<void> | void
  onChange?: (route: ApprovalRouteStep[]) => void
}

function buildValues(route: ApprovalRouteStep[]): ApprovalRouteValues {
  return {
    steps: APPROVAL_ROLE_ORDER.map((role) => {
      const saved = route.find((step) => step.role === role)

      return {
        role,
        enabled: saved !== undefined,
        user_id:
          saved?.user_id === null || saved?.user_id === undefined ? '' : String(saved.user_id),
      }
    }),
  }
}

/**
 * Fixed-template route editor with checkboxes and role-filtered approver
 * pickers. Drafts may keep an enabled step without a chosen user; submit
 * enforces concrete users server-side.
 */
export function OrderApprovalRouteForm({
  orderId,
  route,
  dirty,
  approverFilter,
  onSaved,
  onChange,
}: OrderApprovalRouteFormProps) {
  const { t } = useTranslation()
  const initialLabels = useMemo(() => {
    const labels: Record<string, string | null> = {}

    for (const step of route) {
      labels[step.role] = step.user_name ?? null
    }

    return labels
  }, [route])
  const [labels, setLabels] = useState<Record<string, string | null>>(initialLabels)

  const form = useForm<ApprovalRouteValues>({
    resolver: zodResolver(approvalRouteSchema),
    defaultValues: buildValues(route),
  })
  const steps = useWatch({ control: form.control, name: 'steps' })
  const { isSubmitting } = form.formState

  useEffect(() => {
    if (onChange === undefined) {
      return
    }

    onChange(
      steps
        .filter((step) => step.enabled)
        .map((step) => {
          const userId = step.user_id === '' ? null : Number(step.user_id)
          const saved = route.find((entry) => entry.role === step.role)
          const label = Object.prototype.hasOwnProperty.call(labels, step.role)
            ? labels[step.role]
            : saved !== undefined && saved.user_id === userId
              ? saved.user_name
              : null

          return {
            role: step.role,
            user_id: userId,
            user_name: label ?? null,
          }
        }),
    )
  }, [steps, route, labels, onChange])

  const onSubmit = form.handleSubmit(async (values) => {
    form.clearErrors()

    const enabled = values.steps
      .map((step, index) => ({ ...step, index }))
      .filter((step) => step.enabled)

    try {
      await updateOrder(orderId, {
        approval_route: enabled.map((step) => ({
          role: step.role,
          user_id: step.user_id === '' ? null : Number(step.user_id),
        })),
      })
      toast.success(t('orders.approval.routeSaved'))
      form.reset(values)
      await onSaved()
    } catch (failure) {
      const apiError = toApiError(failure)
      const errors = apiError.errors ?? {}

      for (const [field, messages] of Object.entries(errors)) {
        const message = messages[0]

        if (message === undefined) {
          continue
        }

        const match = /^approval_route\.(\d+)\.(?:role|user_id)$/.exec(field)

        if (match !== null) {
          const enabledIndex = Number(match[1])
          const target = enabled[enabledIndex]?.index

          if (target !== undefined) {
            form.setError(`steps.${target}.user_id`, { type: 'server', message })
            continue
          }
        }

        if (field === 'approval_route' || field.startsWith('approval_route.')) {
          form.setError('steps', { type: 'server', message })
          continue
        }
      }

      form.setError('root', { type: 'server', message: apiError.message })
    }
  })

  const rootError = form.formState.errors.root?.message
  const stepsError = form.formState.errors.steps?.message

  return (
    <form className="space-y-3" onSubmit={(event) => void onSubmit(event)} noValidate>
      {rootError !== undefined ? <Alert variant="destructive">{rootError}</Alert> : null}
      {stepsError !== undefined ? <Alert variant="destructive">{stepsError}</Alert> : null}
      <p className="text-xs text-muted-foreground">{t('orders.approval.routeHint')}</p>
      {APPROVAL_ROLE_ORDER.map((role, index) => {
        const checked = steps[index]?.enabled === true
        const userError = form.formState.errors.steps?.[index]?.user_id?.message

        return (
          <div key={role} className="rounded-md border p-3">
            <label className="flex min-h-9 items-center gap-2 text-sm font-medium">
              <input
                type="checkbox"
                className="size-4 accent-primary"
                aria-label={t(`orders.approval.roles.${role}`)}
                {...form.register(`steps.${index}.enabled` as const)}
              />
              {t(`orders.approval.roles.${role}`)}
            </label>
            {checked ? (
              <div className="mt-2">
                <Controller
                  control={form.control}
                  name={`steps.${index}.user_id` as const}
                  render={({ field }) => (
                    <UserSelect
                      id={`approval-user-${role}`}
                      label={t('orders.approval.approver')}
                      value={field.value}
                      placeholder={t('orders.approval.selectApprover')}
                      role={role}
                      filter={approverFilter(role)}
                      initialLabel={labels[role] ?? initialLabels[role] ?? undefined}
                      onChange={(value, label) => {
                        field.onChange(value)
                        setLabels((current) => ({ ...current, [role]: label ?? null }))
                      }}
                    />
                  )}
                />
                {userError !== undefined ? (
                  <p className="mt-1 text-xs text-destructive" role="alert">
                    {userError}
                  </p>
                ) : null}
              </div>
            ) : null}
          </div>
        )
      })}
      <div className="flex flex-wrap items-center gap-2 border-t pt-3">
        {dirty ? (
          <span className="text-xs text-muted-foreground">{t('orders.editor.unsavedChanges')}</span>
        ) : null}
        <Button type="submit" disabled={isSubmitting}>
          {isSubmitting ? <Spinner /> : t('orders.approval.saveRoute')}
        </Button>
      </div>
    </form>
  )
}
