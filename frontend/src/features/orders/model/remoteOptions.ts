import {
  listReference,
  type AcademicYear,
  type Department,
  type Faculty,
  type Group,
  type PracticeType,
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

  return result.data.map((order) => ({
    id: order.id,
    label: order.number ?? order.title ?? `#${order.id}`,
  }))
}

export interface AcademicYearOption {
  year: string
  starts_on: string | null
  ends_on: string | null
}

/** Small seeded list; no server search, ordered newest first. */
export async function loadAcademicYears(): Promise<AcademicYearOption[]> {
  const result = await listReference<AcademicYear>('academic-years', { perPage: 100 })

  return result.data.map((year) => ({
    year: year.year,
    starts_on: year.starts_on ?? null,
    ends_on: year.ends_on ?? null,
  }))
}

export async function loadPracticeTypeOptions(search: string): Promise<RemoteOption[]> {
  const result = await listReference<PracticeType>('practice-types', {
    perPage: 50,
    q: search.trim().length >= 2 ? search.trim() : undefined,
  })

  return result.data.map((type) => ({ id: type.id, label: type.name }))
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
