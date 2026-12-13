import { axiosApi } from '@/shared/api/axiosApi'
import {
  listReference,
  type Department,
  type Faculty,
  type Group,
} from '@/features/reference-data/api/referenceApi'
import { listUsers } from '@/features/users/api/usersApi'
import type { RemoteOption } from '@/shared/ui/RemoteSelect'
import {
  listResource,
  listReviewerOptions,
  type InstitutionItem,
  type OrderItem,
} from '../api/ordersApi'

export async function loadOrderOptions(search: string): Promise<RemoteOption[]> {
  const result = await listResource<OrderItem>('orders', {
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
  })

  return result.data.map((order) => ({ id: order.id, label: order.number ?? '' }))
}

export interface AcademicYearOption {
  year: string
  starts_on: string | null
  ends_on: string | null
}

/** Small seeded list; no server search, ordered newest first. */
export async function loadAcademicYears(): Promise<AcademicYearOption[]> {
  const { data } = await axiosApi.get<{ data: AcademicYearOption[] }>('/api/v1/academic-years')

  return data.data
}

export async function loadPracticeTypeOptions(search: string): Promise<RemoteOption[]> {
  const { data } = await axiosApi.get<{ data: { id: number; name: string }[] }>(
    '/api/v1/practice-types',
    { params: search.trim().length >= 2 ? { q: search.trim() } : {} },
  )

  return data.data.map((type) => ({ id: type.id, label: type.name }))
}

export async function loadInstitutionOptions(search: string): Promise<RemoteOption[]> {
  const result = await listResource<InstitutionItem>('institutions', {
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
  })

  return result.data.map((institution) => ({ id: institution.id, label: institution.name }))
}

export async function loadStudentOptions(search: string): Promise<RemoteOption[]> {
  const result = await listUsers({
    page: 1,
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
    role: 'student',
    status: 'active',
  })

  return result.data.map((student) => ({
    id: student.id,
    label: `${student.full_name} · ${student.iin ?? ''}`,
  }))
}

export async function loadTeacherOptions(search: string): Promise<RemoteOption[]> {
  const result = await listUsers({
    page: 1,
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
    role: 'teacher',
  })

  return result.data.map((teacher) => ({
    id: teacher.id,
    label: `${teacher.full_name} · ${teacher.iin ?? ''}`,
  }))
}

export async function loadReviewerOptions(
  diaryId: number,
  search: string,
): Promise<RemoteOption[]> {
  const reviewers = await listReviewerOptions(diaryId, search || undefined)

  return reviewers.map((reviewer) => ({
    id: reviewer.id,
    label: reviewer.iin ? `${reviewer.full_name} · ${reviewer.iin}` : reviewer.full_name,
  }))
}

export async function loadGroupOptions(
  search: string,
  facultyId?: string | undefined,
  departmentId?: string | undefined,
): Promise<RemoteOption[]> {
  const result = await listReference<Group>('groups', {
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
    filter: {
      faculty_id: facultyId || undefined,
      department_id: departmentId || undefined,
    },
  })

  return result.data.map((group) => ({ id: group.id, label: group.code }))
}

export async function loadFacultyOptions(search: string): Promise<RemoteOption[]> {
  const result = await listReference<Faculty>('faculties', {
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
  })

  return result.data.map((faculty) => ({
    id: faculty.id,
    label: faculty.name,
  }))
}

export async function loadDepartmentOptions(
  search: string,
  facultyId?: string | undefined,
): Promise<RemoteOption[]> {
  const result = await listReference<Department>('departments', {
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
    filter: { faculty_id: facultyId || undefined },
  })

  return result.data.map((department) => ({
    id: department.id,
    label: department.name,
  }))
}
