import { axiosApi } from '@/shared/api/axiosApi'

export interface StudentDashboardCard {
  weeks_total: number
  weeks_checked: number
  weeks_submitted: number
  weeks_draft: number
  progress_percent: number
  next_deadline: string | null
  comments: number
  final_grade: number | null
  diaries: number
}

export interface TeacherDashboardCard {
  weeks_to_check: number
  students_without_reports: number
  average_grade: number | null
  diaries: number
}

export interface StaffDashboardCard {
  students: number
  orders: number
  diaries: number
  overdue_weeks: number
  weeks_checked: number
  weeks_total: number
  progress_percent: number
}

export interface ExternalDashboardCard {
  students: number
  diaries: number
  weeks_without_confirmation: number
  weeks_without_grade: number
  diaries_without_grade: number
}

export interface AdminDashboardCard {
  users: number
  orders: number
  diaries: number
  overdue_weeks: number
}

export type DashboardCard =
  | StudentDashboardCard
  | TeacherDashboardCard
  | StaffDashboardCard
  | ExternalDashboardCard
  | AdminDashboardCard

export interface DashboardData {
  /** null only when the account has no active role; the SPA does not request it then. */
  role: string | null
  family: string
  card: DashboardCard
}

export async function getDashboard(): Promise<DashboardData> {
  const { data } = await axiosApi.get<{ data: DashboardData }>('/api/v1/dashboard')

  return data.data
}
