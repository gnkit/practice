import type { StatusToneName } from '@/features/orders/model/labels'

export const REPORT_STATUS_LABELS: Record<string, string> = {
  draft: 'Черновик',
  in_progress: 'В работе',
  submitted: 'Сдан',
  checked: 'Проверен',
  graded: 'Оценён',
}

export const REPORT_STATUS_TONES: Record<string, StatusToneName> = {
  draft: 'neutral',
  in_progress: 'info',
  submitted: 'info',
  checked: 'success',
  graded: 'success',
}

export function reviewersText(
  reviewers: { full_name: string; role_label: string; grade: number | null }[],
): string {
  if (reviewers.length === 0) {
    return '—'
  }

  return reviewers
    .map(
      (reviewer) =>
        `${reviewer.full_name} (${reviewer.role_label})` +
        (reviewer.grade === null ? '' : ` — ${reviewer.grade}`),
    )
    .join('; ')
}

export function numberOrDash(value: number | null): string {
  return value === null ? '—' : String(value)
}
