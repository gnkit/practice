import { Route, Routes } from 'react-router-dom'
import { AppLayout } from '@/app/layouts/AppLayout'
import { DashboardPage } from '@/app/pages/DashboardPage'
import { ForbiddenPage, NotFoundPage } from '@/app/pages/StatusPages'
import { AuthErrorBridge } from '@/features/auth/components/AuthErrorBridge'
import { ProtectedRoute, RequireAuth } from '@/features/auth/components/AuthGate'
import { ActivatePage } from '@/features/auth/ui/ActivatePage'
import { ChangePasswordPage } from '@/features/auth/ui/ChangePasswordPage'
import { LoginPage } from '@/features/auth/ui/LoginPage'
import { SetPasswordPage } from '@/features/auth/ui/SetPasswordPage'
import { DepartmentPage } from '@/features/reference-data/ui/DepartmentPage'
import { FacultyPage } from '@/features/reference-data/ui/FacultyPage'
import { GroupPage } from '@/features/reference-data/ui/GroupPage'
import { ProgramPage } from '@/features/reference-data/ui/ProgramPage'
import { ImportsPage } from '@/features/imports/ui/ImportsPage'
import { AssignmentsPage } from '@/features/orders/ui/AssignmentsPage'
import { DiariesPage } from '@/features/orders/ui/DiariesPage'
import { DiaryPage } from '@/features/orders/ui/DiaryPage'
import { InstitutionsPage } from '@/features/orders/ui/InstitutionsPage'
import { OrdersPage } from '@/features/orders/ui/OrdersPage'
import { FacultyProgressPage } from '@/features/reports/ui/FacultyProgressPage'
import { GradeSheetPage } from '@/features/reports/ui/GradeSheetPage'
import { PerformancePage } from '@/features/reports/ui/PerformancePage'
import { RolesPage } from '@/features/roles/ui/RolesPage'
import { ProfilePage } from '@/features/users/ui/ProfilePage'
import { UsersPage } from '@/features/users/ui/UsersPage'

export default function App() {
  return (
    <>
      <AuthErrorBridge />
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/activate" element={<ActivatePage />} />
        <Route path="/set-password/:token" element={<SetPasswordPage />} />

        <Route element={<RequireAuth />}>
          <Route path="/password" element={<ChangePasswordPage />} />
        </Route>

        <Route element={<ProtectedRoute />}>
          <Route element={<AppLayout />}>
            <Route index element={<DashboardPage />} />
            <Route path="users" element={<UsersPage />} />
            <Route path="imports" element={<ImportsPage />} />
            <Route path="profile" element={<ProfilePage />} />
            <Route path="orders" element={<OrdersPage />} />
            <Route path="assignments" element={<AssignmentsPage />} />
            <Route path="institutions" element={<InstitutionsPage />} />
            <Route path="diaries" element={<DiariesPage />} />
            <Route path="diaries/:id" element={<DiaryPage />} />
            <Route path="reports/performance" element={<PerformancePage />} />
            <Route path="reports/grade-sheet" element={<GradeSheetPage />} />
            <Route path="reports/faculty-progress" element={<FacultyProgressPage />} />
            <Route path="roles" element={<RolesPage />} />
            <Route path="reference/faculties" element={<FacultyPage />} />
            <Route path="reference/departments" element={<DepartmentPage />} />
            <Route path="reference/programs" element={<ProgramPage />} />
            <Route path="reference/groups" element={<GroupPage />} />
          </Route>
        </Route>

        <Route path="/forbidden" element={<ForbiddenPage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </>
  )
}
