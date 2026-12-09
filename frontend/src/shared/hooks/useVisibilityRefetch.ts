import { useEffect, useRef } from 'react'

/**
 * Minimum gap between two visibility/focus refetches. Returning to a tab
 * usually fires `visibilitychange` and `focus` back to back; without this the
 * same query would be refetched twice (and a quick focus/blur/focus would
 * hammer the endpoint).
 */
export const VISIBILITY_REFETCH_THROTTLE_MS = 250

/**
 * Call `onRefetch` when the tab becomes visible or the window regains focus.
 * Polling stops while the tab is hidden (`refetchInterval` returns false), so
 * without this the bell/dashboard would show stale data after a long pause.
 * The callback is kept in a ref so inline lambdas do not re-register listeners
 * on every render.
 */
export function useVisibilityRefetch(onRefetch: () => unknown, enabled = true): void {
  const callback = useRef(onRefetch)

  useEffect(() => {
    callback.current = onRefetch
  }, [onRefetch])

  useEffect(() => {
    if (!enabled || typeof document === 'undefined') {
      return
    }

    let lastRun = 0

    const handle = (): void => {
      if (document.hidden) {
        return
      }

      const now = Date.now()

      if (now - lastRun < VISIBILITY_REFETCH_THROTTLE_MS) {
        return
      }

      lastRun = now
      void callback.current()
    }

    document.addEventListener('visibilitychange', handle)
    window.addEventListener('focus', handle)

    return () => {
      document.removeEventListener('visibilitychange', handle)
      window.removeEventListener('focus', handle)
    }
  }, [enabled])
}
