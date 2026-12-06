import type { TFunction } from 'i18next'
import {
  AlertTriangle,
  Award,
  BarChart3,
  BookOpen,
  CalendarClock,
  ClipboardCheck,
  FileText,
  Inbox,
  MessageSquareText,
  Percent,
  Star,
  Users,
  UserX,
  type LucideIcon,
} from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { buttonVariants } from '@/components/ui/button'
import { can } from '@/lib/access'
import { formatIsoDate } from '@/lib/dates'
import { PERMISSIONS } from '@/lib/permissions'
import type {
  AdminDashboardCard,
  DashboardCard,
  DashboardData,
  ExternalDashboardCard,
  StaffDashboardCard,
  StudentDashboardCard,
  TeacherDashboardCard,
} from '../api/dashboardApi'

type CardKind = 'student' | 'teacher' | 'staff' | 'external' | 'admin'
type MetricTone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger'

interface DashboardLink {
  to: string
  label: string
  icon: LucideIcon
}

const toneClasses: Record<MetricTone, string> = {
  neutral: 'border-border bg-card',
  accent: 'border-primary/30 bg-primary/5',
  success: 'border-emerald-500/30 bg-emerald-500/5',
  warning: 'border-amber-500/40 bg-amber-500/10',
  danger: 'border-destructive/40 bg-destructive/10',
}

const iconClasses: Record<MetricTone, string> = {
  neutral: 'bg-muted text-muted-foreground',
  accent: 'bg-primary/10 text-primary',
  success: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
  warning: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
  danger: 'bg-destructive/10 text-destructive',
}

function cardKind(data: DashboardData): CardKind {
  switch (data.role) {
    case 'student':
      return 'student'
    case 'teacher':
      return 'teacher'
    case 'external_reviewer':
      return 'external'
    case 'admin':
      return 'admin'
    default:
      return 'staff'
  }
}

function MetricTile({
  icon: Icon,
  label,
  value,
  hint,
  tone = 'neutral',
}: {
  icon: LucideIcon
  label: string
  value: ReactNode
  hint?: string
  tone?: MetricTone
}) {
  return (
    <div className={`rounded-xl border p-4 shadow-sm ${toneClasses[tone]}`}>
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="text-sm text-muted-foreground">{label}</p>
          <p className="mt-2 text-3xl font-semibold tracking-tight">{value}</p>
          {hint ? <p className="mt-1 text-xs text-muted-foreground">{hint}</p> : null}
        </div>
        <span className={`shrink-0 rounded-lg p-2 ${iconClasses[tone]}`}>
          <Icon className="size-5" />
        </span>
      </div>
    </div>
  )
}

function ProgressSummary({
  checked,
  total,
  percent,
}: {
  checked: number
  total: number
  percent: number
}) {
  const { t } = useTranslation()
  const label = checked > 0 && percent === 0
    ? t('dashboard.lessThanOnePercent')
    : `${percent}%`
  const width = checked > 0 ? Math.max(percent, 2) : 0

  return (
    <div className="rounded-xl border border-primary/30 bg-primary/5 p-5 shadow-sm">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="rounded-lg bg-primary/10 p-2 text-primary">
            <Percent className="size-5" />
          </span>
          <div>
            <p className="text-sm text-muted-foreground">{t('dashboard.metric.progress')}</p>
            <p className="mt-1 text-3xl font-semibold tracking-tight">{label}</p>
          </div>
        </div>
        <p className="text-sm font-medium text-muted-foreground">
          {t('dashboard.progressFraction', { checked, total })}
        </p>
      </div>
      <div
        className="mt-4 h-2 overflow-hidden rounded-full bg-muted"
        role="progressbar"
        aria-label={t('dashboard.metric.progress')}
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={percent}
      >
        <div
          className="h-full rounded-full bg-primary transition-all"
          style={{ width: `${width}%` }}
        />
      </div>
      <p className="mt-2 text-xs text-muted-foreground">{t('dashboard.hint.progress')}</p>
    </div>
  )
}

function deadlineInfo(
  date: string,
  t: TFunction,
): { hint: string; tone: MetricTone } {
  const now = new Date()
  const pad = (value: number) => String(value).padStart(2, '0')
  const today = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
  const days = Math.round(
    (Date.parse(`${date}T00:00:00`) - Date.parse(`${today}T00:00:00`)) / 86_400_000,
  )

  if (days < 0) {
    return { hint: t('dashboard.deadline.overdue'), tone: 'danger' }
  }

  if (days === 0) {
    return { hint: t('dashboard.deadline.today'), tone: 'warning' }
  }

  return {
    hint: t('dashboard.deadline.soon', { days }),
    tone: days <= 3 ? 'warning' : 'neutral',
  }
}

function FinalGradeBadge({ grade }: { grade: number | null }) {
  const { t } = useTranslation()

  return (
    <div
      className={`inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm ${
        grade === null
          ? 'border-border bg-card'
          : 'border-emerald-500/30 bg-emerald-500/10'
      }`}
    >
      <Award className="size-4 text-muted-foreground" />
      <span className="text-muted-foreground">{t('dashboard.metric.finalGrade')}</span>
      <span className="font-semibold">{grade ?? t('dashboard.notSet')}</span>
    </div>
  )
}

function EmptyNote() {
  const { t } = useTranslation()

  return (
    <div className="flex items-center gap-3 rounded-lg border border-dashed bg-muted/30 p-4 text-sm text-muted-foreground">
      <Inbox className="size-5 shrink-0" />
      <span>{t('dashboard.empty')}</span>
    </div>
  )
}

function ConfirmationWarning({ weeks }: { weeks: number }) {
  const { t } = useTranslation()

  return (
    <div className="flex items-center gap-3 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4 text-sm text-amber-900 dark:text-amber-200">
      <AlertTriangle className="size-5 shrink-0" />
      <span>{t('dashboard.external.confirmationWarning', { weeks })}</span>
    </div>
  )
}

function QuickActions({ links }: { links: DashboardLink[] }) {
  const { t } = useTranslation()

  if (links.length === 0) {
    return null
  }

  return (
    <div className="flex flex-wrap items-center gap-2 border-t pt-4">
      <span className="text-sm font-medium">{t('dashboard.links.title')}</span>
      {links.map((link) => {
        const Icon = link.icon

        return (
          <Link
            key={link.to}
            to={link.to}
            className={buttonVariants({ variant: 'outline', size: 'sm' })}
          >
            <Icon className="size-4" />
            {t(link.label)}
          </Link>
        )
      })}
    </div>
  )
}

function linksFor(kind: CardKind, permissions: string[]): DashboardLink[] {
  if (kind === 'admin') {
    const links: DashboardLink[] = []

    if (can(permissions, PERMISSIONS.usersView)) {
      links.push({ to: '/users', label: 'dashboard.links.users', icon: Users })
    }
    if (can(permissions, PERMISSIONS.ordersView)) {
      links.push({ to: '/orders', label: 'dashboard.links.orders', icon: FileText })
    }
    if (can(permissions, PERMISSIONS.reportsView)) {
      links.push({
        to: '/reports/performance',
        label: 'dashboard.links.reports',
        icon: BarChart3,
      })
    }

    return links
  }

  if (kind === 'student' || kind === 'teacher' || kind === 'external') {
    return can(permissions, PERMISSIONS.diariesView)
      ? [{ to: '/diaries', label: 'dashboard.links.diaries', icon: BookOpen }]
      : []
  }

  const links: DashboardLink[] = []

  if (can(permissions, PERMISSIONS.diariesView)) {
    links.push({ to: '/diaries', label: 'dashboard.links.diaries', icon: BookOpen })
  }
  if (can(permissions, PERMISSIONS.ordersView)) {
    links.push({ to: '/orders', label: 'dashboard.links.orders', icon: FileText })
  }
  if (can(permissions, PERMISSIONS.usersView)) {
    links.push({ to: '/users', label: 'dashboard.links.users', icon: Users })
  }
  if (can(permissions, PERMISSIONS.reportsView)) {
    links.push({
      to: '/reports/performance',
      label: 'dashboard.links.reports',
      icon: BarChart3,
    })
  }

  return links
}

function hasActivity(kind: CardKind, card: DashboardCard): boolean {
  switch (kind) {
    case 'student': {
      const student = card as StudentDashboardCard

      return student.diaries > 0 || student.weeks_total > 0
    }
    case 'teacher': {
      const teacher = card as TeacherDashboardCard

      // A teacher can have own reviewer grades without tutoring a diary.
      return teacher.diaries > 0 || teacher.average_grade !== null
    }
    case 'staff': {
      const staff = card as StaffDashboardCard

      return staff.students > 0 || staff.orders > 0 || staff.diaries > 0
    }
    case 'external': {
      const external = card as ExternalDashboardCard

      return external.diaries > 0
    }
    case 'admin':
      return true
  }
}

export interface DashboardCardsProps {
  data: DashboardData
  permissions: string[]
}

export function DashboardCards({ data, permissions }: DashboardCardsProps) {
  const { t } = useTranslation()
  const kind = cardKind(data)
  const links = linksFor(kind, permissions)
  const empty = !hasActivity(kind, data.card)
  let content: ReactNode
  let headerBadge: ReactNode = null

  if (kind === 'student') {
    const card = data.card as StudentDashboardCard
    const deadline = card.next_deadline ? deadlineInfo(card.next_deadline, t) : null

    headerBadge = <FinalGradeBadge grade={card.final_grade} />

    content = (
      <div className="grid gap-3 md:grid-cols-2">
        <div className="md:col-span-2">
          <ProgressSummary
            checked={card.weeks_checked}
            total={card.weeks_total}
            percent={card.progress_percent}
          />
        </div>
        <MetricTile
          icon={CalendarClock}
          label={t('dashboard.metric.nextDeadline')}
          value={card.next_deadline ? formatIsoDate(card.next_deadline) : t('dashboard.notSet')}
          hint={deadline?.hint}
          tone={deadline?.tone ?? 'neutral'}
        />
        <MetricTile
          icon={MessageSquareText}
          label={t('dashboard.metric.comments')}
          value={card.comments}
        />
      </div>
    )
  } else if (kind === 'teacher') {
    const card = data.card as TeacherDashboardCard

    content = (
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <MetricTile
          icon={ClipboardCheck}
          label={t('dashboard.metric.weeksToCheck')}
          value={card.weeks_to_check}
          hint={t('dashboard.hint.weeksToCheck')}
          tone={card.weeks_to_check > 0 ? 'accent' : 'neutral'}
        />
        <MetricTile
          icon={UserX}
          label={t('dashboard.metric.studentsWithoutReports')}
          value={card.students_without_reports}
          hint={t('dashboard.hint.studentsWithoutReports')}
          tone={card.students_without_reports > 0 ? 'warning' : 'neutral'}
        />
        <MetricTile
          icon={Star}
          label={t('dashboard.metric.averageGrade')}
          value={card.average_grade ?? t('dashboard.notSet')}
          hint={t('dashboard.hint.averageGrade')}
        />
      </div>
    )
  } else if (kind === 'staff') {
    const card = data.card as StaffDashboardCard

    content = (
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <MetricTile
          icon={Users}
          label={t('dashboard.metric.students')}
          value={card.students}
        />
        <MetricTile
          icon={FileText}
          label={t('dashboard.metric.orders')}
          value={card.orders}
        />
        <MetricTile
          icon={AlertTriangle}
          label={t('dashboard.metric.overdueWeeks')}
          value={card.overdue_weeks}
          hint={t('dashboard.hint.overdue')}
          tone={card.overdue_weeks > 0 ? 'danger' : 'neutral'}
        />
        <div className="sm:col-span-2 xl:col-span-4">
          <ProgressSummary
            checked={card.weeks_checked}
            total={card.weeks_total}
            percent={card.progress_percent}
          />
        </div>
      </div>
    )
  } else if (kind === 'external') {
    const card = data.card as ExternalDashboardCard

    content = (
      <div className="space-y-3">
        <div className="grid gap-3 sm:grid-cols-2">
          <MetricTile
            icon={Users}
            label={t('dashboard.metric.students')}
            value={card.students}
          />
          <MetricTile
            icon={ClipboardCheck}
            label={t('dashboard.metric.weeksWithoutGrade')}
            value={card.weeks_without_grade}
            hint={t('dashboard.hint.weeksWithoutGrade')}
            tone={card.weeks_without_grade > 0 ? 'warning' : 'neutral'}
          />
        </div>
        {card.weeks_without_confirmation > 0 ? (
          <ConfirmationWarning weeks={card.weeks_without_confirmation} />
        ) : null}
      </div>
    )
  } else {
    const card = data.card as AdminDashboardCard

    content = (
      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <MetricTile
          icon={Users}
          label={t('dashboard.metric.users')}
          value={card.users}
        />
        <MetricTile
          icon={FileText}
          label={t('dashboard.metric.orders')}
          value={card.orders}
        />
        <MetricTile
          icon={BookOpen}
          label={t('dashboard.metric.diaries')}
          value={card.diaries}
        />
        <MetricTile
          icon={AlertTriangle}
          label={t('dashboard.metric.overdueWeeks')}
          value={card.overdue_weeks}
          tone={card.overdue_weeks > 0 ? 'danger' : 'neutral'}
        />
      </div>
    )
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">{t(`dashboard.cardTitle.${kind}`)}</h2>
          <p className="text-sm text-muted-foreground">
            {t(`dashboard.cardDescription.${kind}`)}
          </p>
        </div>
        {headerBadge}
      </div>

      {content}

      {empty ? <EmptyNote /> : null}

      <QuickActions links={links} />
    </div>
  )
}
