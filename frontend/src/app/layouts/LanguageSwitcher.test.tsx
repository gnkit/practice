import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it } from 'vitest'
import i18n, { DEFAULT_LOCALE, LOCALE_STORAGE_KEY } from '@/i18n'
import { LanguageSwitcher } from './LanguageSwitcher'

describe('LanguageSwitcher', () => {
  beforeEach(async () => {
    await i18n.changeLanguage(DEFAULT_LOCALE)
    localStorage.clear()
  })

  it('lists ru, kk and en and persists the selected one', async () => {
    render(<LanguageSwitcher />)

    const select = screen.getByRole('combobox', { name: 'Язык' })
    expect(select).toHaveValue('ru')
    expect(screen.getByRole('option', { name: 'Қазақша' })).toHaveValue('kk')
    expect(
      screen.getAllByRole('option').map((option) => (option as HTMLOptionElement).value),
    ).toEqual(['ru', 'kk', 'en'])

    fireEvent.change(select, { target: { value: 'kk' } })

    await waitFor(() => expect(i18n.language).toBe('kk'))
    expect(localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('kk')
    expect(document.documentElement.lang).toBe('kk')
    expect(screen.getByRole('combobox', { name: 'Тіл' })).toHaveValue('kk')
  })
})
