import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import type { ComponentProps } from 'react'
import { describe, expect, it, vi } from 'vitest'
import { RemoteSelect } from './RemoteSelect'

function renderSelect(props: Partial<ComponentProps<typeof RemoteSelect>> = {}) {
  const queryClient = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  })
  const element = (nextProps: Partial<ComponentProps<typeof RemoteSelect>>) => (
    <QueryClientProvider client={queryClient}>
      <RemoteSelect
        id="remote"
        label="Значение"
        value=""
        onChange={vi.fn()}
        load={vi.fn().mockResolvedValue([])}
        queryKey="remote-test"
        placeholder="Выберите"
        {...props}
        {...nextProps}
      />
    </QueryClientProvider>
  )
  const view = render(element({}))

  return {
    rerender: (nextProps: Partial<ComponentProps<typeof RemoteSelect>>) =>
      view.rerender(element(nextProps)),
  }
}

describe('RemoteSelect', () => {
  it('does not keep a stale selected label after the value changes externally', () => {
    const { rerender } = renderSelect({ value: '7', initialLabel: 'Пользователь 7' })

    expect(screen.getByRole('option', { name: 'Пользователь 7' })).toBeInTheDocument()

    rerender({ value: '8', initialLabel: undefined })

    expect(screen.queryByRole('option', { name: 'Пользователь 7' })).not.toBeInTheDocument()
  })
})
