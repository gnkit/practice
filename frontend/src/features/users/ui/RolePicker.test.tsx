import { fireEvent, render, screen } from '@testing-library/react'
import { useState } from 'react'
import { describe, expect, it } from 'vitest'
import { RolePicker, type RoleOption } from './RolePicker'

const options: RoleOption[] = [
  { value: 'admin', label: 'Администратор' },
  { value: 'student', label: 'Студент' },
  { value: 'teacher', label: 'Преподаватель' },
  { value: 'department_head', label: 'Заведующий кафедрой' },
  { value: 'external_reviewer', label: 'Внешний оценивающий' },
]

function Harness({ initial }: { initial: string[] }) {
  const [value, setValue] = useState(initial)

  return <RolePicker options={options} value={value} onChange={setValue} />
}

describe('RolePicker', () => {
  it('combines staff roles', () => {
    render(<Harness initial={['teacher']} />)

    fireEvent.click(screen.getByRole('checkbox', { name: 'Заведующий кафедрой' }))

    expect(screen.getByRole('checkbox', { name: 'Преподаватель' })).toBeChecked()
    expect(screen.getByRole('checkbox', { name: 'Заведующий кафедрой' })).toBeChecked()
  })

  it('switches to the external family and clears staff roles', () => {
    render(<Harness initial={['teacher']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Внешний оценивающий' }))

    expect(screen.getByRole('radio', { name: 'Внешний оценивающий' })).toBeChecked()
    expect(screen.getByText('Внешний оценивающий', { selector: 'p' })).toBeInTheDocument()
    expect(screen.queryByRole('checkbox', { name: 'Преподаватель' })).not.toBeInTheDocument()
  })

  it('shows exactly one student role without a disabled checkbox', () => {
    render(<Harness initial={['student']} />)

    expect(screen.getByRole('radio', { name: 'Студент' })).toBeChecked()
    expect(screen.getByText('Студент', { selector: 'p' })).toBeInTheDocument()
    expect(screen.queryByRole('checkbox', { name: 'Студент' })).not.toBeInTheDocument()
  })

  it('switches from student to the staff family', () => {
    render(<Harness initial={['student']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Сотрудник' }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Преподаватель' }))

    expect(screen.getByRole('checkbox', { name: 'Преподаватель' })).toBeChecked()
    expect(screen.queryByText('Студент', { selector: 'p' })).not.toBeInTheDocument()
  })

  it('keeps admin as a separate single-role family', () => {
    render(<Harness initial={['teacher']} />)

    fireEvent.click(screen.getByRole('radio', { name: 'Администратор' }))

    expect(screen.getByRole('radio', { name: 'Администратор' })).toBeChecked()
    expect(screen.getByText('Администратор', { selector: 'p' })).toBeInTheDocument()
    expect(screen.queryByRole('checkbox', { name: 'Преподаватель' })).not.toBeInTheDocument()
  })
})
