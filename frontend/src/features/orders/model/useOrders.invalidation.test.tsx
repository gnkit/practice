import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAddDiaryReviewer, useDeleteDiaryReviewer } from './useOrders'

const mocks = vi.hoisted(() => ({
  add: vi.fn(),
  remove: vi.fn(),
}))

vi.mock('../api/ordersApi', async () => {
  const original = await vi.importActual<Record<string, unknown>>('../api/ordersApi')

  return {
    ...original,
    addDiaryReviewer: mocks.add,
    deleteDiaryReviewer: mocks.remove,
  }
})

function wrapperFor(client: QueryClient) {
  return function Wrapper({ children }: PropsWithChildren) {
    return <QueryClientProvider client={client}>{children}</QueryClientProvider>
  }
}

describe('reviewer mutation cache invalidation', () => {
  let client: QueryClient

  beforeEach(() => {
    vi.clearAllMocks()
    mocks.add.mockResolvedValue({})
    mocks.remove.mockResolvedValue(undefined)
    client = new QueryClient({
      defaultOptions: { mutations: { retry: false } },
    })
  })

  it('invalidates diary reviewer options after adding', async () => {
    const invalidate = vi.spyOn(client, 'invalidateQueries')
    const { result } = renderHook(() => useAddDiaryReviewer(), {
      wrapper: wrapperFor(client),
    })

    await result.current.mutateAsync({ diaryId: 7, payload: { user_id: 2 } })

    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['remote-select'] })
    })
  })

  it('invalidates diary reviewer options after removing', async () => {
    const invalidate = vi.spyOn(client, 'invalidateQueries')
    const { result } = renderHook(() => useDeleteDiaryReviewer(), {
      wrapper: wrapperFor(client),
    })

    await result.current.mutateAsync({ reviewerId: 21 })

    await waitFor(() => {
      expect(invalidate).toHaveBeenCalledWith({ queryKey: ['remote-select'] })
    })
  })
})
