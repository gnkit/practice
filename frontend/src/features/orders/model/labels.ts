export const DIARY_STATUS_LABELS: Record<string, string> = {
  draft: 'Черновик',
  in_progress: 'В работе',
  submitted: 'Сдан',
  checked: 'Проверен',
  graded: 'Оценён',
}

export const WEEK_STATUS_LABELS: Record<string, string> = {
  draft: 'Черновик',
  submitted: 'Сдан',
  checked: 'Проверен',
}

export const REVIEWER_ROLE_LABELS: Record<string, string> = {
  tutor: 'Тьютор',
  predm: 'Предметник',
  klruk: 'Класрук',
  other: 'Другое',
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

export const ATTACHMENT_TYPE_LABELS: Record<string, string> = {
  task: 'Задание',
  report: 'Отчёт',
  explanation: 'Пояснение',
}
