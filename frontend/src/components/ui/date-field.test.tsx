import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { DateField } from './date-field'

describe('DateField', () => {
  it('displays an ISO value as dd.mm.yyyy', () => {
    render(<DateField value="2026-02-08" onChange={vi.fn()} aria-label="Дата" />)

    expect(screen.getByRole('button', { name: 'Дата' })).toHaveTextContent('08.02.2026')
  })

  it('shows the placeholder for an empty value', () => {
    render(<DateField value="" onChange={vi.fn()} aria-label="Дата" />)

    expect(screen.getByRole('button', { name: 'Дата' })).toHaveTextContent('дд.мм.гггг')
  })

  it('selects a day and returns ISO', () => {
    const onChange = vi.fn()

    render(<DateField value="2026-02-05" onChange={onChange} aria-label="Дата" />)

    const trigger = screen.getByRole('button', { name: 'Дата' })

    expect(trigger).toHaveAttribute('aria-expanded', 'false')
    expect(trigger).toHaveAttribute('aria-haspopup', 'dialog')

    fireEvent.click(trigger)

    expect(trigger).toHaveAttribute('aria-expanded', 'true')

    fireEvent.click(document.querySelector('[data-date="2026-02-08"]')!)

    expect(onChange).toHaveBeenCalledWith('2026-02-08')
  })

  it('moves DOM focus with arrow-key navigation', async () => {
    render(<DateField value="2026-02-05" onChange={vi.fn()} aria-label="Дата" />)

    fireEvent.click(screen.getByRole('button', { name: 'Дата' }))

    const current = document.querySelector<HTMLButtonElement>('[data-date="2026-02-05"]')!

    current.focus()
    fireEvent.focus(current)
    fireEvent.keyDown(current, { key: 'ArrowRight' })

    await waitFor(() => expect(document.activeElement).toHaveAttribute('data-date', '2026-02-06'))
  })

  it('exposes the full date as the accessible name of a day', () => {
    render(<DateField value="2026-02-05" onChange={vi.fn()} aria-label="Дата" />)

    fireEvent.click(screen.getByRole('button', { name: 'Дата' }))

    const day = screen.getByRole('button', { name: /, 8 февраля 2026/ })

    // The CSS hook and the accessible name describe the same day.
    expect(day).toHaveAttribute('data-date', '2026-02-08')
  })

  it('keeps the accessible name when keyboard navigation moves focus', async () => {
    render(<DateField value="2026-02-05" onChange={vi.fn()} aria-label="Дата" />)

    fireEvent.click(screen.getByRole('button', { name: 'Дата' }))

    const current = screen.getByRole('button', { name: /, 5 февраля 2026/ })

    current.focus()
    fireEvent.focus(current)
    fireEvent.keyDown(current, { key: 'ArrowRight' })

    await waitFor(() => expect(document.activeElement).toHaveAttribute('data-date', '2026-02-06'))
    expect(document.activeElement).toHaveAccessibleName(/, 6 февраля 2026/)
  })

  it('clears an optional value', () => {
    const onChange = vi.fn()

    render(<DateField value="2026-02-08" onChange={onChange} aria-label="Дата" clearable />)

    fireEvent.click(screen.getByRole('button', { name: 'Очистить дату' }))

    expect(onChange).toHaveBeenCalledWith('')
  })

  it('disables days outside min and max', () => {
    render(
      <DateField
        value="2026-02-10"
        onChange={vi.fn()}
        aria-label="Дата"
        min="2026-02-05"
        max="2026-02-20"
      />,
    )

    fireEvent.click(screen.getByRole('button', { name: 'Дата' }))

    expect(document.querySelector('[data-date="2026-02-04"]')).toBeDisabled()
    expect(document.querySelector('[data-date="2026-02-12"]')).not.toBeDisabled()
    expect(document.querySelector('[data-date="2026-02-21"]')).toBeDisabled()
  })

  it('supports disabled and invalid states', () => {
    render(<DateField value="2026-02-08" onChange={vi.fn()} aria-label="Дата" disabled invalid />)

    const trigger = screen.getByRole('button', { name: 'Дата' })

    expect(trigger).toBeDisabled()
    expect(trigger).toHaveAttribute('aria-invalid', 'true')
  })
})
