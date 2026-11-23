import { describe, expect, it } from 'vitest'
import { changedSettings, valueOf, type SettingGroup } from './settingsApi'

const groups: SettingGroup[] = [
  {
    key: 'auth',
    label: 'Безопасность',
    settings: [
      {
        key: 'auth.password_min_length',
        label: 'Длина пароля',
        hint: null,
        type: 'int',
        value: 10,
      },
      {
        key: 'auth.weak_password_check',
        label: 'Слабые пароли',
        hint: null,
        type: 'bool',
        value: true,
      },
    ],
  },
]

describe('changedSettings', () => {
  it('sends only touched keys', () => {
    expect(changedSettings(groups, { 'auth.password_min_length': 12 })).toEqual({
      'auth.password_min_length': 12,
    })
  })

  it('drops unknown keys', () => {
    expect(changedSettings(groups, { 'hacker.backdoor': 'yes' })).toEqual({})
  })
})

describe('valueOf', () => {
  it('prefers the local change', () => {
    expect(valueOf(groups[0]!.settings[0]!, { 'auth.password_min_length': 14 })).toBe(14)
  })

  it('falls back to the server value', () => {
    expect(valueOf(groups[0]!.settings[1]!, {})).toBe(true)
  })
})
