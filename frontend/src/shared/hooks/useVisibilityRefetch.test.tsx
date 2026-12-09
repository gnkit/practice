import { fireEvent, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  useVisibilityRefetch,
  VISIBILITY_REFETCH_THROTTLE_MS,
} from './useVisibilityRefetch'

const originalHidden = Object.getOwnPropertyDescriptor(document, 'hidden')

function setHidden(hidden: boolean): void {
  Object.defineProperty(document, 'hidden', {
    configurable: true,
    get: () => hidden,
  })
}

describe('useVisibilityRefetch', () => {
  beforeEach(() => {
    setHidden(false)
  })

  afterEach(() => {
    if (originalHidden) {
      Object.defineProperty(document, 'hidden', originalHidden)
    } else {
      delete (document as unknown as { hidden?: boolean }).hidden
    }
  })

  it('refetches once when the visible tab regains focus', async () => {
    const refetch = vi.fn()
    renderHook(() => useVisibilityRefetch(refetch))

    window.dispatchEvent(new Event('focus'))
    document.dispatchEvent(new Event('visibilitychange'))

    expect(refetch).toHaveBeenCalledTimes(1)

    await new Promise((resolve) =>
      setTimeout(resolve, VISIBILITY_REFETCH_THROTTLE_MS + 20),
    )
    window.dispatchEvent(new Event('focus'))

    expect(refetch).toHaveBeenCalledTimes(2)
  })

  it('does not refetch while the tab is hidden', () => {
    const refetch = vi.fn()
    setHidden(true)
    renderHook(() => useVisibilityRefetch(refetch))

    document.dispatchEvent(new Event('visibilitychange'))
    window.dispatchEvent(new Event('focus'))

    expect(refetch).not.toHaveBeenCalled()
  })

  it('can be disabled and unregisters its listeners', () => {
    const refetch = vi.fn()
    const { unmount } = renderHook(() => useVisibilityRefetch(refetch))

    unmount()
    document.dispatchEvent(new Event('visibilitychange'))
    window.dispatchEvent(new Event('focus'))

    expect(refetch).not.toHaveBeenCalled()
  })

  it('does nothing when disabled', () => {
    const refetch = vi.fn()
    renderHook(() => useVisibilityRefetch(refetch, false))

    document.dispatchEvent(new Event('visibilitychange'))
    window.dispatchEvent(new Event('focus'))

    expect(refetch).not.toHaveBeenCalled()
  })

  it('uses the latest callback without re-registering listeners', () => {
    const first = vi.fn()
    const second = vi.fn()
    const { rerender } = renderHook(
      ({ callback }: { callback: () => void }) => useVisibilityRefetch(callback),
      { initialProps: { callback: first } },
    )

    rerender({ callback: second })
    fireEvent.focus(window)

    expect(first).not.toHaveBeenCalled()
    expect(second).toHaveBeenCalledTimes(1)
  })
})
