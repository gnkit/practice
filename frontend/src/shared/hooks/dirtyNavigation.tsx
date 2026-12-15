import { useCallback, useMemo, useState, type ReactNode } from 'react'
import { useBlocker } from 'react-router-dom'
import { UnsavedChangesDialog } from '../ui/UnsavedChangesDialog'
import { DirtyNavigationContext, type DirtyNavigationValue } from './dirtyNavigationContext'

interface DirtyState {
  dirty: boolean
  message: string
}

/**
 * Hosts the navigation blocker. Mounted once by the app root layout inside
 * the data router, so `useBlocker` is called unconditionally here; pages
 * only register their dirty state through `useRegisterDirty`.
 */
function DirtyNavigationHost({ state }: { state: DirtyState }) {
  const blocker = useBlocker(
    ({ currentLocation, nextLocation }) =>
      state.dirty && currentLocation.pathname !== nextLocation.pathname,
  )

  return <UnsavedChangesDialog blocker={blocker} message={state.message} />
}

export function DirtyNavigationProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<DirtyState>({ dirty: false, message: '' })

  const register = useCallback((dirty: boolean, message: string) => {
    setState((current) =>
      current.dirty === dirty && current.message === message ? current : { dirty, message },
    )
  }, [])

  const value = useMemo<DirtyNavigationValue>(() => ({ register }), [register])

  return (
    <DirtyNavigationContext.Provider value={value}>
      <DirtyNavigationHost state={state} />
      {children}
    </DirtyNavigationContext.Provider>
  )
}
