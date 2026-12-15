import { act, renderHook } from '@testing-library/react'
import type { ReactNode } from 'react'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useListUrlState } from './useListUrlState'

function wrapper({ children }: { children: ReactNode }) {
  return (
    <MemoryRouter initialEntries={['/list?page=3&status=draft&q=iva']}>{children}</MemoryRouter>
  )
}

describe('useListUrlState', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('reads page, filters and search from the URL', () => {
    const { result } = renderHook(
      () => useListUrlState({ filterKeys: ['status', 'faculty_id'], minSearchLength: 2 }),
      { wrapper },
    )

    expect(result.current.page).toBe(3)
    expect(result.current.filters).toEqual({ status: 'draft', faculty_id: '' })
    expect(result.current.search).toBe('iva')
    expect(result.current.query).toBe('iva')
    expect(result.current.perPage).toBe(20)
    expect(result.current.sort).toBe('')
  })

  it('resets the page when a filter or the page size changes', () => {
    const { result } = renderHook(() => useListUrlState({ filterKeys: ['status'] }), { wrapper })

    act(() => result.current.setFilter('status', 'signed'))
    expect(result.current.filters.status).toBe('signed')
    expect(result.current.page).toBe(1)

    act(() => result.current.setPage(4))
    expect(result.current.page).toBe(4)

    act(() => result.current.setPerPage(50))
    expect(result.current.perPage).toBe(50)
    expect(result.current.page).toBe(1)
  })

  it('keeps query empty below the minimum search length and debounces', () => {
    const { result } = renderHook(() => useListUrlState({ filterKeys: [], minSearchLength: 2 }), {
      wrapper,
    })

    act(() => result.current.setSearch('i'))
    act(() => vi.advanceTimersByTime(300))
    expect(result.current.query).toBe('')

    act(() => result.current.setSearch('iv'))
    expect(result.current.query).toBe('')
    act(() => vi.advanceTimersByTime(300))
    expect(result.current.query).toBe('iv')
    expect(result.current.page).toBe(1)
  })

  it('resets the page immediately when the search is cleared', () => {
    const { result } = renderHook(() => useListUrlState({ filterKeys: [] }), { wrapper })

    expect(result.current.page).toBe(3)

    act(() => result.current.setSearch(''))
    expect(result.current.page).toBe(1)
    expect(result.current.search).toBe('')
  })

  it('applies initial filter defaults and resets them away', () => {
    const { result } = renderHook(
      () =>
        useListUrlState({
          filterKeys: ['status', 'min_overdue'],
          initialFilters: { min_overdue: '1' },
        }),
      {
        wrapper: ({ children }: { children: ReactNode }) => (
          <MemoryRouter initialEntries={['/list']}>{children}</MemoryRouter>
        ),
      },
    )

    expect(result.current.filters.min_overdue).toBe('1')

    act(() => result.current.setFilter('status', 'draft'))
    act(() => result.current.reset())
    expect(result.current.filters).toEqual({ status: '', min_overdue: '1' })
  })
})
