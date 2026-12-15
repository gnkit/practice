import { useEffect } from 'react'

/**
 * Warns before losing unsaved edits: blocks tab close/refresh via
 * `beforeunload` and asks for confirmation before an in-app link navigation.
 * With `beforeUnloadOnly` (data-router pages, where `useBlocker` owns
 * navigation) only the unload warning is registered.
 */
export function useUnsavedChangesGuard(
  dirty: boolean,
  message: string,
  beforeUnloadOnly = false,
): void {
  useEffect(() => {
    if (!dirty) {
      return
    }

    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault()
    }

    const onNavigate = (event: MouseEvent) => {
      if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey
      ) {
        return
      }

      const target = event.target instanceof Element ? event.target.closest('a[href]') : null

      if (target === null) {
        return
      }

      const href = target.getAttribute('href')
      const opensNewTab = (target as HTMLAnchorElement).target !== ''

      if (!href || !href.startsWith('/') || opensNewTab || target.hasAttribute('download')) {
        return
      }

      if (!window.confirm(message)) {
        event.preventDefault()
        event.stopPropagation()
      }
    }

    window.addEventListener('beforeunload', onBeforeUnload)

    if (!beforeUnloadOnly) {
      document.addEventListener('click', onNavigate, true)
    }

    return () => {
      window.removeEventListener('beforeunload', onBeforeUnload)
      document.removeEventListener('click', onNavigate, true)
    }
  }, [dirty, message, beforeUnloadOnly])
}
