import { useTranslation } from 'react-i18next'
import { roleLabel } from './roles'

export type RoleLabel = (role: string, labels?: Record<string, string>) => string

/**
 * Subscribes the component to i18next so role labels are recomputed on a
 * language switch. `roleLabel` reads the active locale from the shared i18n
 * instance; the subscription only forces the consumer to re-render.
 */
export function useRoleLabel(): RoleLabel {
  useTranslation()

  return roleLabel
}
