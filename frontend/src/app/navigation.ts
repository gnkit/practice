import {
  BarChart3,
  BookMarked,
  BookOpen,
  Building2,
  CalendarDays,
  ClipboardList,
  FileSpreadsheet,
  FileText,
  GraduationCap,
  LayoutDashboard,
  Layers,
  Network,
  School,
  ScrollText,
  ShieldCheck,
  TrendingUp,
  Upload,
  Users,
  UsersRound,
  type LucideIcon,
} from 'lucide-react'
import i18n from '@/i18n'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'

export interface NavItem {
  to: string
  label: string
  icon: LucideIcon
  end?: boolean | undefined
}

export interface NavGroup {
  label: string | null
  items: NavItem[]
}

type Translate = (key: string) => string

/**
 * Single source of truth for the sidebar. Driven by permissions, so custom
 * roles configured in the matrix get the right menu automatically. Groups
 * follow the work: practice workflow first, then reporting and reference
 * data, administration last.
 */
export function navigationFor(permissions: string[], t: Translate = i18n.t): NavGroup[] {
  const groups: NavGroup[] = [
    {
      label: null,
      items: [{ to: '/', label: t('nav.dashboard'), icon: LayoutDashboard, end: true }],
    },
  ]

  const practice: NavItem[] = []

  if (can(permissions, PERMISSIONS.ordersView)) {
    practice.push(
      { to: '/orders', label: t('nav.orders'), icon: FileText },
      { to: '/institutions', label: t('nav.institutions'), icon: Building2 },
      { to: '/assignments', label: t('nav.assignments'), icon: ClipboardList },
    )
  }

  if (can(permissions, PERMISSIONS.diariesView)) {
    practice.push({ to: '/diaries', label: t('nav.diaries'), icon: BookOpen })
  }

  if (practice.length > 0) {
    groups.push({ label: t('nav.practice'), items: practice })
  }

  if (can(permissions, PERMISSIONS.reportsView)) {
    groups.push({
      label: t('nav.reports'),
      items: [
        { to: '/reports/performance', label: t('nav.performance'), icon: BarChart3 },
        { to: '/reports/grade-sheet', label: t('nav.gradeSheet'), icon: FileSpreadsheet },
        { to: '/reports/faculty-progress', label: t('nav.facultyProgress'), icon: TrendingUp },
      ],
    })
  }

  if (can(permissions, PERMISSIONS.referenceView)) {
    groups.push({
      label: t('nav.reference'),
      items: [
        { to: '/reference/faculties', label: t('nav.faculties'), icon: School },
        { to: '/reference/departments', label: t('nav.departments'), icon: Network },
        { to: '/reference/programs', label: t('nav.programs'), icon: GraduationCap },
        { to: '/reference/program-groups', label: t('nav.programGroups'), icon: Layers },
        { to: '/reference/groups', label: t('nav.groups'), icon: UsersRound },
        { to: '/reference/academic-years', label: t('nav.academicYears'), icon: CalendarDays },
        { to: '/reference/practice-types', label: t('nav.practiceTypes'), icon: BookMarked },
      ],
    })
  }

  const admin: NavItem[] = []

  if (can(permissions, PERMISSIONS.usersView)) {
    admin.push({ to: '/users', label: t('nav.users'), icon: Users })
  }

  if (can(permissions, PERMISSIONS.usersImport)) {
    admin.push({ to: '/imports', label: t('nav.imports'), icon: Upload })
  }

  if (can(permissions, PERMISSIONS.rolesView)) {
    admin.push({ to: '/roles', label: t('nav.roles'), icon: ShieldCheck })
  }

  if (can(permissions, PERMISSIONS.auditView)) {
    admin.push({ to: '/audit-logs', label: t('nav.auditLog'), icon: ScrollText })
  }

  if (admin.length > 0) {
    groups.push({ label: t('nav.admin'), items: admin })
  }

  return groups
}
