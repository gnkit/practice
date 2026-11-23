import {
  Building2,
  GraduationCap,
  LayoutDashboard,
  School,
  Settings,
  ShieldCheck,
  Upload,
  Users,
  type LucideIcon,
} from 'lucide-react'
import { can } from '@/lib/access'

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

  if (can(permissions, 'users.view')) {
    primary.push({ to: '/users', label: 'Пользователи', icon: Users })
  }

  if (can(permissions, 'users.import')) {
    primary.push({ to: '/imports', label: 'Импорт', icon: Upload })
  }

  if (can(permissions, 'roles.view')) {
    primary.push({ to: '/roles', label: 'Роли и права', icon: ShieldCheck })
  }

  if (can(permissions, 'settings.view')) {
    primary.push({ to: '/settings', label: 'Настройки', icon: Settings })
  }

  const groups: NavGroup[] = [{ label: null, items: primary }]

  if (can(permissions, 'reference.view')) {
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
