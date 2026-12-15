import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { FiltersBar } from './FiltersBar'
import { ListSearchInput } from './ListSearchInput'

describe('FiltersBar', () => {
  it('renders fields and hides reset while nothing is active', () => {
    render(
      <FiltersBar onReset={() => {}} resetActive={false}>
        <div>Поле</div>
      </FiltersBar>,
    )

    expect(screen.getByText('Поле')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Сбросить фильтры' })).not.toBeInTheDocument()
  })

  it('calls onReset from the reset button while active', () => {
    const onReset = vi.fn()

    render(
      <FiltersBar onReset={onReset} resetActive>
        <div>Поле</div>
      </FiltersBar>,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Сбросить фильтры' }))
    expect(onReset).toHaveBeenCalledTimes(1)
  })
})

describe('ListSearchInput', () => {
  it('shows a clear button only with text and clears on click', () => {
    const onChange = vi.fn()

    const { rerender } = render(
      <ListSearchInput id="q" label="Поиск" value="" onChange={onChange} placeholder="Текст" />,
    )

    expect(screen.queryByRole('button', { name: 'Очистить' })).not.toBeInTheDocument()

    rerender(<ListSearchInput id="q" label="Поиск" value="abc" onChange={onChange} />)

    fireEvent.click(screen.getByRole('button', { name: 'Очистить' }))
    expect(onChange).toHaveBeenCalledWith('')
  })

  it('reports typed values', () => {
    const onChange = vi.fn()

    render(<ListSearchInput id="q" label="Поиск" value="" onChange={onChange} />)
    fireEvent.change(screen.getByLabelText('Поиск'), { target: { value: 'iv' } })

    expect(onChange).toHaveBeenCalledWith('iv')
  })
})
