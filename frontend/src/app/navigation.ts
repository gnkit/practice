import {
  BarChart3,
  BookMarked,
  BookOpen,
  Building2,
  CalendarDays,
  ClipboardList,
  FileText,
  GraduationCap,
  LayoutDashboard,
  Layers,
  School,
  ShieldCheck,
  TrendingUp,
  Upload,
  Users,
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
 * roles configured in the matrix get the right menu automatically.
 */
export function navigationFor(permissions: string[], t: Translate = i18n.t): NavGroup[] {
  const primary: NavItem[] = [
    { to: '/', label: t('nav.dashboard'), icon: LayoutDashboard, end: true },
  ]

  if (can(permissions, PERMISSIONS.usersView)) {
    primary.push({ to: '/users', label: t('nav.users'), icon: Users })
  }

  if (can(permissions, PERMISSIONS.usersImport)) {
    primary.push({ to: '/imports', label: t('nav.imports'), icon: Upload })
  }

  if (can(permissions, PERMISSIONS.ordersView)) {
    primary.push({ to: '/orders', label: t('nav.orders'), icon: FileText })
    primary.push({ to: '/assignments', label: t('nav.assignments'), icon: ClipboardList })
    primary.push({ to: '/institutions', label: t('nav.institutions'), icon: Building2 })
  }

  if (can(permissions, PERMISSIONS.diariesView)) {
    primary.push({ to: '/diaries', label: t('nav.diaries'), icon: BookOpen })
  }

  if (can(permissions, PERMISSIONS.rolesView)) {
    primary.push({ to: '/roles', label: t('nav.roles'), icon: ShieldCheck })
  }

  const groups: NavGroup[] = [{ label: null, items: primary }]

  if (can(permissions, PERMISSIONS.referenceView)) {
    groups.push({
      label: t('nav.reference'),
      items: [
        { to: '/reference/faculties', label: t('nav.faculties'), icon: School },
        { to: '/reference/departments', label: t('nav.departments'), icon: Building2 },
        { to: '/reference/programs', label: t('nav.programs'), icon: GraduationCap },
        { to: '/reference/program-groups', label: t('nav.programGroups'), icon: Layers },
        { to: '/reference/groups', label: t('nav.groups'), icon: Users },
        { to: '/reference/academic-years', label: t('nav.academicYears'), icon: CalendarDays },
        { to: '/reference/practice-types', label: t('nav.practiceTypes'), icon: BookMarked },
      ],
    })
  }

  if (can(permissions, PERMISSIONS.reportsView)) {
    groups.push({
      label: t('nav.reports'),
      items: [
        { to: '/reports/performance', label: t('nav.performance'), icon: BarChart3 },
        { to: '/reports/grade-sheet', label: t('nav.gradeSheet'), icon: ClipboardList },
        { to: '/reports/faculty-progress', label: t('nav.facultyProgress'), icon: TrendingUp },
      ],
    })
  }

  return groups
}
