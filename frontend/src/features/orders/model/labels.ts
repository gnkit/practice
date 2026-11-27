import i18n from '@/i18n'

export function diaryStatusLabels(): Record<string, string> {
  return {
    draft: i18n.t('orders.status.diary.draft'),
    in_progress: i18n.t('orders.status.diary.in_progress'),
    submitted: i18n.t('orders.status.diary.submitted'),
    checked: i18n.t('orders.status.diary.checked'),
    graded: i18n.t('orders.status.diary.graded'),
  }
}

export function weekStatusLabels(): Record<string, string> {
  return {
    draft: i18n.t('orders.status.week.draft'),
    submitted: i18n.t('orders.status.week.submitted'),
    checked: i18n.t('orders.status.week.checked'),
  }
}

export function reviewerRoleLabels(): Record<string, string> {
  return {
    tutor: i18n.t('orders.status.reviewer.tutor'),
    predm: i18n.t('orders.status.reviewer.predm'),
    klruk: i18n.t('orders.status.reviewer.klruk'),
    other: i18n.t('orders.status.reviewer.other'),
  }
}

export type StatusToneName = 'neutral' | 'info' | 'success' | 'warning' | 'danger'

export const DIARY_STATUS_TONES: Record<string, StatusToneName> = {
  draft: 'neutral',
  in_progress: 'info',
  submitted: 'info',
  checked: 'success',
  graded: 'success',
}

export const WEEK_STATUS_TONES: Record<string, StatusToneName> = {
  draft: 'neutral',
  submitted: 'info',
  checked: 'success',
}
