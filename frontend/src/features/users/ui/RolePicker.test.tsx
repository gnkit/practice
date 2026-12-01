import { fireEvent, render, screen } from '@testing-library/react'
import { useState } from 'react'
import { describe, expect, it } from 'vitest'
import type { RoleChoice } from '@/features/roles/api/rolesApi'
import { RolePicker } from './RolePicker'

const options: RoleChoice[] = [
  { value: 'admin', label: 'Администратор', family: 'admin', combinable: false },
  { value: 'student', label: 'Студент', family: 'student', combinable: false },
  { value: 'teacher', label: 'Преподаватель', family: 'staff', combinable: true },
  { value: 'dean', label: 'Декан', family: 'staff', combinable: false },
  {
    value: 'department_head',
    label: 'Заведующий кафедрой',
    family: 'staff',
    combinable: false,
  },
  {
    value: 'external_reviewer',
    label: 'Внешний оценивающий',
    family: 'external',
    combinable: true,
  },
]

function Harness({ initial }: { initial: string[] }) {
  const [value, setValue] = useState(initial)

  return <RolePicker options={options} value={value} onChange={setValue} />
}

describe('RolePicker', () => {
  it('combines one position with a combinable role', () => {
    render(<Harness initial={['teacher']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Заведующий кафедрой' }))

    expect(screen.getByRole('checkbox', { name: 'Преподаватель' })).toBeChecked()
    expect(screen.getByRole('radio', { name: 'Заведующий кафедрой' })).toBeChecked()
  })

  it('keeps one position when another is selected', () => {
    render(<Harness initial={['department_head', 'teacher']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Декан' }))

    expect(screen.getByRole('radio', { name: 'Декан' })).toBeChecked()
    expect(screen.getByRole('radio', { name: 'Заведующий кафедрой' })).not.toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'Преподаватель' })).toBeChecked()
  })

  it('allows external to combine with teacher', () => {
    render(<Harness initial={['teacher']} />)

    fireEvent.click(screen.getByRole('checkbox', { name: 'Внешний оценивающий' }))

    expect(screen.getByRole('checkbox', { name: 'Преподаватель' })).toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'Внешний оценивающий' })).toBeChecked()
  })

  it('shows exactly one student role without a disabled checkbox', () => {
    render(<Harness initial={['student']} />)

    expect(screen.getByRole('radio', { name: 'Студент' })).toBeChecked()
    expect(screen.getByText('Студент', { selector: 'p' })).toBeInTheDocument()
    expect(screen.queryByRole('checkbox', { name: 'Студент' })).not.toBeInTheDocument()
  })

  it('switches from student to the staff account type', () => {
    render(<Harness initial={['student']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Сотрудник или внешний' }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Преподаватель' }))

    expect(screen.getByRole('checkbox', { name: 'Преподаватель' })).toBeChecked()
    expect(screen.queryByText('Студент', { selector: 'p' })).not.toBeInTheDocument()
  })

  it('keeps admin as a separate single-role account type', () => {
    render(<Harness initial={['teacher']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Администратор' }))

    expect(screen.getByRole('radio', { name: 'Администратор' })).toBeChecked()
    expect(screen.getByText('Администратор', { selector: 'p' })).toBeInTheDocument()
    expect(screen.queryByRole('checkbox', { name: 'Преподаватель' })).not.toBeInTheDocument()
  })
})
