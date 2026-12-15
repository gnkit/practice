import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  useBulkAssignmentUpdate,
  useCreateOrderAssignments,
  partialOrderAssignments,
} from './useOrders'

const mocks = vi.hoisted(() => ({
  createOrder: vi.fn(),
  applyBulk: vi.fn(),
}))

vi.mock('../api/ordersApi', async () => {
  const original = await vi.importActual<Record<string, unknown>>('../api/ordersApi')

  return {
    ...original,
    createOrderAssignments: mocks.createOrder,
    applyBulkAssignmentUpdate: mocks.applyBulk,
  }
})

function wrapperFor(client: QueryClient) {
  return function Wrapper({ children }: PropsWithChildren) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>
  }
}

function client(): QueryClient {
  return new QueryClient({ defaultOptions: { mutations: { retry: false } } })
}

describe('assignment workflow hooks', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  it('loops order assignment batches until remaining is zero and invalidates caches', async () => {
    mocks.createOrder
      .mockResolvedValueOnce({
        created: [{ assignment_id: 1, student: { id: 1 } }],
        skipped: [],
        warnings: [],
        remaining: 1,
        summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 1 },
      })
      .mockResolvedValueOnce({
        created: [{ assignment_id: 2, student: { id: 2 } }],
        skipped: [],
        warnings: [],
        remaining: 0,
        summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 0 },
      })

    const queryClient = client()
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries')
    const progress: Array<{ created: number; remaining: number }> = []

    const { result } = renderHook(() => useCreateOrderAssignments(), {
      wrapper: wrapperFor(queryClient),
    })

    const applied = await result.current.mutateAsync({
      orderId: 3,
      payload: { section_id: 5 },
      onProgress: (value) => progress.push(value),
    })

    expect(mocks.createOrder).toHaveBeenCalledTimes(2)
    expect(applied.created).toHaveLength(2)
    expect(applied.remaining).toBe(0)
    expect(progress).toEqual([
      { created: 1, remaining: 1 },
      { created: 2, remaining: 0 },
    ])

    const keys = invalidate.mock.calls.map(([arg]) => arg?.queryKey)

    expect(keys).toContainEqual(['orders-data'])
    expect(keys).toContainEqual(['dashboard'])
    expect(keys).toContainEqual(['notifications'])
    expect(keys).toContainEqual(['order-editor', 3])
    expect(keys).toContainEqual(['order-warnings', 3])
  })

  it('dedupes skipped rows that were created by an earlier batch', async () => {
    mocks.createOrder
      .mockResolvedValueOnce({
        created: [{ assignment_id: 1, student: { id: 10 } }],
        skipped: [],
        warnings: [],
        remaining: 1,
        summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 1 },
      })
      .mockResolvedValueOnce({
        created: [{ assignment_id: 2, student: { id: 11 } }],
        skipped: [
          { student_id: 10, reason: 'already_assigned' },
          { student_id: 99, reason: 'institution_missing' },
        ],
        warnings: [],
        remaining: 0,
        summary: { create: 1, skip: 2, warning: 0, weeks: 2, remaining: 0 },
      })

    const { result } = renderHook(() => useCreateOrderAssignments(), {
      wrapper: wrapperFor(client()),
    })

    const applied = await result.current.mutateAsync({ orderId: 3, payload: {} })

    expect(applied.created).toHaveLength(2)
    expect(applied.skipped).toHaveLength(1)
    expect(applied.skipped[0]?.student_id).toBe(99)
    expect(applied.summary.skip).toBe(1)
    // Weeks describe the period length, not a sum across batches or students.
    expect(applied.summary.weeks).toBe(2)
  })

  it('keeps the created work and invalidates caches when a later batch fails', async () => {
    mocks.createOrder
      .mockResolvedValueOnce({
        created: [{ assignment_id: 1, student: { id: 10 } }],
        skipped: [],
        warnings: [],
        remaining: 1,
        summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 1 },
      })
      .mockRejectedValueOnce(new Error('network down'))

    const queryClient = client()
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries')

    const { result } = renderHook(() => useCreateOrderAssignments(), {
      wrapper: wrapperFor(queryClient),
    })

    let failure: unknown = null

    try {
      await result.current.mutateAsync({ orderId: 3, payload: {} })
    } catch (error) {
      failure = error
    }

    const partial = partialOrderAssignments(failure)

    expect(partial).not.toBeNull()
    expect(partial?.created).toHaveLength(1)
    expect(partial?.remaining).toBe(1)

    await waitFor(() => {
      const keys = invalidate.mock.calls.map(([arg]) => arg?.queryKey)
      expect(keys).toContainEqual(['orders-data'])
      expect(keys).toContainEqual(['dashboard'])
    })
  })

  it('keeps genuine duplicate skip rows without inflating them per batch', async () => {
    const duplicateSkips = [
      { student_id: 99, reason: 'institution_missing' },
      { student_id: 99, reason: 'institution_missing' },
    ]

    mocks.createOrder
      .mockResolvedValueOnce({
        created: [],
        skipped: duplicateSkips,
        warnings: [],
        remaining: 1,
        summary: { create: 0, skip: 2, warning: 0, weeks: 2, remaining: 1 },
      })
      .mockResolvedValueOnce({
        created: [],
        skipped: duplicateSkips,
        warnings: [],
        remaining: 0,
        summary: { create: 0, skip: 2, warning: 0, weeks: 2, remaining: 0 },
      })

    const { result } = renderHook(() => useCreateOrderAssignments(), {
      wrapper: wrapperFor(client()),
    })

    const applied = await result.current.mutateAsync({ orderId: 3, payload: {} })

    expect(applied.skipped).toHaveLength(2)
    expect(applied.summary.skip).toBe(2)
  })

  it('retries from a partial failure with cumulative counts', async () => {
    mocks.createOrder
      .mockResolvedValueOnce({
        created: [{ assignment_id: 1, student: { id: 10 } }],
        skipped: [],
        warnings: [],
        remaining: 1,
        summary: { create: 1, skip: 0, warning: 0, weeks: 2, remaining: 1 },
      })
      .mockRejectedValueOnce(new Error('network down'))
      .mockResolvedValueOnce({
        created: [{ assignment_id: 2, student: { id: 11 } }],
        skipped: [{ student_id: 10, reason: 'already_assigned' }],
        warnings: [],
        remaining: 0,
        summary: { create: 1, skip: 1, warning: 0, weeks: 2, remaining: 0 },
      })

    const { result } = renderHook(() => useCreateOrderAssignments(), {
      wrapper: wrapperFor(client()),
    })

    let failure: unknown = null

    try {
      await result.current.mutateAsync({ orderId: 3, payload: {} })
    } catch (error) {
      failure = error
    }

    const partial = partialOrderAssignments(failure)

    expect(partial).not.toBeNull()

    const retried = await result.current.mutateAsync({
      orderId: 3,
      payload: {},
      previous: partial ?? undefined,
    })

    expect(retried.created).toHaveLength(2)
    expect(retried.skipped).toHaveLength(0)
    expect(retried.summary.create).toBe(2)
    expect(retried.summary.skip).toBe(0)
  })

  it('applies a bulk update and invalidates assignments, dashboard and notifications', async () => {
    mocks.applyBulk.mockResolvedValue({
      updated: [{ id: 1 }],
      skipped: [],
      summary: { updated: 1, skipped: 0 },
    })

    const queryClient = client()
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries')

    const { result } = renderHook(() => useBulkAssignmentUpdate(), {
      wrapper: wrapperFor(queryClient),
    })

    await result.current.mutateAsync({ ids: [1], institution_id: 7 })

    const keys = invalidate.mock.calls.map(([arg]) => arg?.queryKey)

    expect(keys).toContainEqual(['orders-data'])
    expect(keys).toContainEqual(['dashboard'])
    expect(keys).toContainEqual(['notifications'])
  })
})
