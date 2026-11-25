import {
  BarChart3,
  BookOpen,
  Building2,
  ClipboardList,
  FileText,
  GraduationCap,
  LayoutDashboard,
  School,
  ShieldCheck,
  TrendingUp,
  Upload,
  Users,
  type LucideIcon,
} from 'lucide-react'
import { can } from '@/lib/access'
import { PERMISSIONS } from '@/lib/permissions'

export interface NavItem {
  to: string
  label: string
  icon: LucideIcon
  end?: boolean
}

export interface NavGroup {
  label: string | null
  items: NavItem[]
}

/**
 * Single source of truth for the sidebar. Driven by permissions, so custom
 * roles configured in the matrix get the right menu automatically.
 */
export function navigationFor(permissions: string[]): NavGroup[] {
  const primary: NavItem[] = [
    { to: '/', label: 'Рабочий стол', icon: LayoutDashboard, end: true },
  ]

  if (can(permissions, PERMISSIONS.usersView)) {
    primary.push({ to: '/users', label: 'Пользователи', icon: Users })
  }

  if (can(permissions, PERMISSIONS.usersImport)) {
    primary.push({ to: '/imports', label: 'Импорт', icon: Upload })
  }

  if (can(permissions, PERMISSIONS.ordersView)) {
    primary.push({ to: '/orders', label: 'Приказы', icon: FileText })
    primary.push({ to: '/assignments', label: 'Назначения', icon: ClipboardList })
    primary.push({ to: '/institutions', label: 'Организации', icon: Building2 })
  }

  if (can(permissions, PERMISSIONS.diariesView)) {
    primary.push({ to: '/diaries', label: 'Дневники', icon: BookOpen })
  }

  if (can(permissions, PERMISSIONS.rolesView)) {
    primary.push({ to: '/roles', label: 'Роли и права', icon: ShieldCheck })
  }

  const groups: NavGroup[] = [{ label: null, items: primary }]

  if (can(permissions, PERMISSIONS.referenceView)) {
    groups.push({
      label: 'Справочники',
      items: [
        { to: '/reference/faculties', label: 'Факультеты', icon: School },
        { to: '/reference/departments', label: 'Кафедры', icon: Building2 },
        { to: '/reference/programs', label: 'Программы', icon: GraduationCap },
        { to: '/reference/groups', label: 'Группы', icon: Users },
      ],
    })
  }

  if (can(permissions, PERMISSIONS.reportsView)) {
    groups.push({
      label: 'Отчёты',
      items: [
        { to: '/reports/performance', label: 'Успеваемость', icon: BarChart3 },
        { to: '/reports/grade-sheet', label: 'Ведомость', icon: ClipboardList },
        { to: '/reports/faculty-progress', label: 'Прогресс факультетов', icon: TrendingUp },
      ],
    })
  }

  return groups
}
