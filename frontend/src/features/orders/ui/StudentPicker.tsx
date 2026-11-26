import { useEffect, useId, useState } from 'react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Spinner } from '@/components/ui/spinner'
import { useUsers } from '@/features/users/model/useUsers'
import { RemoteSelect } from '@/shared/ui/RemoteSelect'
import {
  loadDepartmentOptions,
  loadFacultyOptions,
  loadGroupOptions,
} from '../model/remoteOptions'

interface StudentPickerProps {
  multiple: boolean
  selectedIds: number[]
  onChange: (ids: number[]) => void
  disabled?: boolean
}

const PER_PAGE = 20

export function StudentPicker({
  multiple,
  selectedIds,
  onChange,
  disabled = false,
}: StudentPickerProps) {
  const fieldId = useId()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [groupId, setGroupId] = useState('')
  const [facultyId, setFacultyId] = useState('')
  const [departmentId, setDepartmentId] = useState('')

  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery(search.trim())
      setPage(1)
    }, 300)

    return () => clearTimeout(timer)
  }, [search])

  const { rows, meta, isLoading, error } = useUsers({
    page,
    perPage: PER_PAGE,
    q: query || undefined,
    role: 'student',
    status: 'active',
    filter: {
      group_id: groupId || undefined,
      faculty_id: facultyId || undefined,
      department_id: departmentId || undefined,
    },
  })

  const toggle = (id: number) => {
    if (!multiple) {
      onChange([id])
      return
    }

    onChange(
      selectedIds.includes(id)
        ? selectedIds.filter((value) => value !== id)
        : [...selectedIds, id],
    )
  }

  const selectPage = () => {
    onChange([...new Set([...selectedIds, ...rows.map((student) => student.id)])])
  }

  const lastPage = meta?.last_page ?? 1

  return (
    <div className="space-y-3">
      <div className="grid gap-3 sm:grid-cols-3">
        <RemoteSelect
          id={`${fieldId}-faculty`}
          label="Факультет"
          value={facultyId}
          placeholder="Все факультеты"
          queryKey="faculties"
          load={loadFacultyOptions}
          disabled={disabled}
          onChange={(value) => {
            setFacultyId(value)
            setDepartmentId('')
            setGroupId('')
            setPage(1)
          }}
        />

        <RemoteSelect
          id={`${fieldId}-department`}
          label="Кафедра"
          value={departmentId}
          placeholder="Все кафедры"
          queryKey={`departments-${facultyId}`}
          load={(search) => loadDepartmentOptions(search, facultyId)}
          disabled={disabled}
          onChange={(value) => {
            setDepartmentId(value)
            setGroupId('')
            setPage(1)
          }}
        />

        <RemoteSelect
          id={`${fieldId}-group`}
          label="Группа"
          value={groupId}
          placeholder="Все группы"
          queryKey={`groups-${facultyId}-${departmentId}`}
          load={(search) => loadGroupOptions(search, facultyId, departmentId)}
          disabled={disabled}
          onChange={(value) => {
            setGroupId(value)
            setPage(1)
          }}
        />
      </div>

      <div className="space-y-1">
        <Label htmlFor={`${fieldId}-search`}>Поиск</Label>
        <Input
          id={`${fieldId}-search`}
          value={search}
          disabled={disabled}
          placeholder="ФИО или ИИН"
          onChange={(event) => setSearch(event.target.value)}
        />
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
        <p className="font-medium">
          Выбрано: <span className="text-muted-foreground">{selectedIds.length}</span>
          {' · '}
          Всего: <span className="text-muted-foreground">{meta?.total ?? 0}</span>
        </p>
        <div className="flex flex-wrap gap-2">
          {multiple ? (
            <Button
              type="button"
              variant="outline"
              size="sm"
              disabled={disabled || rows.length === 0}
              onClick={selectPage}
            >
              Выбрать всех на странице
            </Button>
          ) : null}
          <Button
            type="button"
            variant="ghost"
            size="sm"
            disabled={disabled || selectedIds.length === 0}
            onClick={() => onChange([])}
          >
            Снять
          </Button>
        </div>
      </div>

      <div className="max-h-60 space-y-1 overflow-y-auto rounded-md border p-2">
        {isLoading ? (
          <p className="flex items-center gap-2 text-sm text-muted-foreground">
            <Spinner /> Загрузка студентов…
          </p>
        ) : null}

        {!isLoading && error ? (
          <p className="text-sm text-destructive">{error.message}</p>
        ) : null}

        {!isLoading && !error && rows.length === 0 ? (
          <p className="text-sm text-muted-foreground">Студентов нет.</p>
        ) : null}

        {rows.map((student) => (
          <label key={student.id} className="flex items-center gap-2 text-sm">
            <input
              type={multiple ? 'checkbox' : 'radio'}
              name={fieldId}
              checked={selectedIds.includes(student.id)}
              disabled={disabled}
              onChange={() => toggle(student.id)}
            />
            <span>
              {student.full_name}
              {student.group ? ` · ${student.group.code}` : ''}
              {student.iin ? ` · ${student.iin}` : ''}
            </span>
          </label>
        ))}
      </div>

      <div className="flex items-center justify-between gap-2 text-sm">
        <span className="text-muted-foreground">
          Страница {meta?.current_page ?? page} из {lastPage}
        </span>
        <div className="flex gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={disabled || page <= 1}
            onClick={() => setPage((current) => Math.max(1, current - 1))}
          >
            Назад
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={disabled || page >= lastPage}
            onClick={() => setPage((current) => current + 1)}
          >
            Вперёд
          </Button>
        </div>
      </div>
    </div>
  )
}
