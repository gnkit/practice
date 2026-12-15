import { createContext, useContext, useLayoutEffect } from 'react'
import { useUnsavedChangesGuard } from './useUnsavedChangesGuard'

export interface DirtyNavigationValue {
  register: (dirty: boolean, message: string) => void
}

export const DirtyNavigationContext = createContext<DirtyNavigationValue | null>(null)

/**
 * Registers the current page's unsaved-changes state with the navigation
 * host. Outside the provider (unit tests under a declarative router) it
 * falls back to the link-interception guard.
 */
export function useRegisterDirty(dirty: boolean, message: string): void {
  const navigation = useContext(DirtyNavigationContext)

  // Layout effect: registration lands before paint/input handling, so a
  // click right after editing cannot slip past the blocker.
  useLayoutEffect(() => {
    if (navigation === null) {
      return
    }

    navigation.register(dirty, message)

    return () => navigation.register(false, message)
  }, [navigation, dirty, message])

  // With a provider, useBlocker owns navigation but tab close/refresh still
  // needs the unload warning; without one, the guard covers both.
  useUnsavedChangesGuard(dirty, message, navigation !== null)
}
