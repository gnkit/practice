import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { ConfirmDialog } from './ConfirmDialog'

function renderDialog(
  overrides: {
    isPending?: boolean
    errorMessage?: string
    onOpenChange?: (open: boolean) => void
    onConfirm?: () => void
  } = {},
) {
  const onOpenChange = overrides.onOpenChange ?? vi.fn()
  const onConfirm = overrides.onConfirm ?? vi.fn()

  render(
    <ConfirmDialog
      open
      onOpenChange={onOpenChange}
      title="Удалить запись?"
      description="Действие необратимо."
      isPending={overrides.isPending}
      errorMessage={overrides.errorMessage}
      onConfirm={onConfirm}
    />,
  )

  return { onOpenChange, onConfirm }
}

describe('ConfirmDialog', () => {
  it('closes on Escape when no mutation is pending', () => {
    const { onOpenChange } = renderDialog()

    fireEvent.keyDown(document, { key: 'Escape' })

    expect(onOpenChange).toHaveBeenCalledWith(false)
  })

  it('ignores Escape, an outside click and the X while pending', () => {
    const { onOpenChange, onConfirm } = renderDialog({ isPending: true })

    fireEvent.keyDown(document, { key: 'Escape' })
    fireEvent.pointerDown(document.body, { button: 0 })
    fireEvent.mouseDown(document.body)
    fireEvent.click(screen.getByRole('button', { name: 'Закрыть окно' }))

    expect(onOpenChange).not.toHaveBeenCalledWith(false)
    expect(screen.getByRole('dialog')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Закрыть окно' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Удаление…' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Отмена' })).toBeDisabled()
    expect(onConfirm).not.toHaveBeenCalled()
  })

  it('keeps the error inside the dialog', () => {
    renderDialog({ errorMessage: 'Нельзя удалить все недели дневника.' })

    expect(screen.getByRole('alert')).toHaveTextContent('Нельзя удалить все недели дневника.')
    expect(screen.getByRole('dialog')).toBeInTheDocument()
  })

  it('confirms the action from the destructive button', () => {
    const { onConfirm } = renderDialog()

    fireEvent.click(screen.getByRole('button', { name: 'Удалить' }))

    expect(onConfirm).toHaveBeenCalledTimes(1)
  })
})
