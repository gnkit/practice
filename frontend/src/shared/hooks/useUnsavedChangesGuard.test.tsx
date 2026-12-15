import { fireEvent, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useUnsavedChangesGuard } from './useUnsavedChangesGuard'

function Probe({ dirty }: { dirty: boolean }) {
  useUnsavedChangesGuard(dirty, 'Leave without saving?')

  return <a href="/elsewhere">Elsewhere</a>
}

describe('useUnsavedChangesGuard', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('does not interfere while clean', () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true)

    render(<Probe dirty={false} />)
    fireEvent.click(screen.getByText('Elsewhere'))

    expect(confirm).not.toHaveBeenCalled()
  })

  it('blocks in-app navigation when the user declines', () => {
    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)

    render(<Probe dirty />)
    const proceeded = fireEvent.click(screen.getByText('Elsewhere'))

    expect(confirm).toHaveBeenCalledWith('Leave without saving?')
    expect(proceeded).toBe(false)
  })

  it('allows navigation when the user accepts', () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    render(<Probe dirty />)
    expect(fireEvent.click(screen.getByText('Elsewhere'))).toBe(true)
  })

  it('prevents unload while dirty', () => {
    render(<Probe dirty />)

    const event = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(event)

    expect(event.defaultPrevented).toBe(true)
  })
})
