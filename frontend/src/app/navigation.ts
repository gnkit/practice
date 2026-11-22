import {
  Building2,
  GraduationCap,
  LayoutDashboard,
  School,
  Upload,
  Users,
  type LucideIcon,
} from 'lucide-react'
import { canReadReference } from '@/features/reference-data/model/roles'
import { canImport } from '@/features/imports/api/importsApi'
import { canReadUsers } from '@/features/users/model/schemas'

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
 * Single source of truth for the sidebar. Pure function so the visibility
 * rules can be tested without rendering anything.
 */
export function navigationFor(roles: string[]): NavGroup[] {
  const primary: NavItem[] = [
    { to: '/', label: 'Рабочий стол', icon: LayoutDashboard, end: true },
  ]

  if (canReadUsers(roles)) {
    primary.push({ to: '/users', label: 'Пользователи', icon: Users })
  }

  if (canImport(roles)) {
    primary.push({ to: '/imports', label: 'Импорт', icon: Upload })
  }

  const groups: NavGroup[] = [{ label: null, items: primary }]

  if (canReadReference(roles)) {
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

  return groups
}
