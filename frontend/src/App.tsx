import { Route, Routes } from 'react-router-dom'
import { AppLayout } from '@/app/layouts/AppLayout'
import { ForbiddenPage, NotFoundPage } from '@/app/pages/StatusPages'
import { AuthErrorBridge } from '@/features/auth/components/AuthErrorBridge'
import { PermissionRoute, ProtectedRoute, RequireAuth } from '@/features/auth/components/AuthGate'
import { PERMISSIONS } from '@/lib/permissions'
import { ActivatePage } from '@/features/auth/ui/ActivatePage'
import { ChangePasswordPage } from '@/features/auth/ui/ChangePasswordPage'
import { LoginPage } from '@/features/auth/ui/LoginPage'
import { SetPasswordPage } from '@/features/auth/ui/SetPasswordPage'
import { DashboardPage } from '@/features/dashboard/ui/DashboardPage'
import { DepartmentPage } from '@/features/reference-data/ui/DepartmentPage'
import { FacultyPage } from '@/features/reference-data/ui/FacultyPage'
import { GroupPage } from '@/features/reference-data/ui/GroupPage'
import { ProgramGroupPage } from '@/features/reference-data/ui/ProgramGroupPage'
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
            <Route
              path="users"
              element={<PermissionRoute permission={PERMISSIONS.usersView}><UsersPage /></PermissionRoute>}
            />
            <Route
              path="imports"
              element={<PermissionRoute permission={PERMISSIONS.usersImport}><ImportsPage /></PermissionRoute>}
            />
            <Route path="profile" element={<ProfilePage />} />
            <Route
              path="orders"
              element={<PermissionRoute permission={PERMISSIONS.ordersView}><OrdersPage /></PermissionRoute>}
            />
            <Route
              path="assignments"
              element={<PermissionRoute permission={PERMISSIONS.ordersView}><AssignmentsPage /></PermissionRoute>}
            />
            <Route
              path="institutions"
              element={<PermissionRoute permission={PERMISSIONS.ordersView}><InstitutionsPage /></PermissionRoute>}
            />
            <Route
              path="diaries"
              element={<PermissionRoute permission={PERMISSIONS.diariesView}><DiariesPage /></PermissionRoute>}
            />
            <Route
              path="diaries/:id"
              element={<PermissionRoute permission={PERMISSIONS.diariesView}><DiaryPage /></PermissionRoute>}
            />
            <Route
              path="reports/performance"
              element={<PermissionRoute permission={PERMISSIONS.reportsView}><PerformancePage /></PermissionRoute>}
            />
            <Route
              path="reports/grade-sheet"
              element={<PermissionRoute permission={PERMISSIONS.reportsView}><GradeSheetPage /></PermissionRoute>}
            />
            <Route
              path="reports/faculty-progress"
              element={<PermissionRoute permission={PERMISSIONS.reportsView}><FacultyProgressPage /></PermissionRoute>}
            />
            <Route
              path="roles"
              element={<PermissionRoute permission={PERMISSIONS.rolesView}><RolesPage /></PermissionRoute>}
            />
            <Route
              path="reference/faculties"
              element={<PermissionRoute permission={PERMISSIONS.referenceView}><FacultyPage /></PermissionRoute>}
            />
            <Route
              path="reference/departments"
              element={<PermissionRoute permission={PERMISSIONS.referenceView}><DepartmentPage /></PermissionRoute>}
            />
            <Route
              path="reference/programs"
              element={<PermissionRoute permission={PERMISSIONS.referenceView}><ProgramPage /></PermissionRoute>}
            />
            <Route
              path="reference/program-groups"
              element={<PermissionRoute permission={PERMISSIONS.referenceView}><ProgramGroupPage /></PermissionRoute>}
            />
            <Route
              path="reference/groups"
              element={<PermissionRoute permission={PERMISSIONS.referenceView}><GroupPage /></PermissionRoute>}
            />
          </Route>
        </Route>

        <Route path="/forbidden" element={<ForbiddenPage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </>
  )
}
