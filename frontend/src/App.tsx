import { lazy } from 'react'
import {
  createBrowserRouter,
  createRoutesFromElements,
  Outlet,
  Route,
  RouterProvider,
} from 'react-router-dom'
import { AppLayout } from '@/app/layouts/AppLayout'
import { DirtyNavigationProvider } from '@/shared/hooks/dirtyNavigation'
import { ForbiddenPage, NotFoundPage } from '@/app/pages/StatusPages'
import { AuthErrorBridge } from '@/features/auth/components/AuthErrorBridge'
import { PermissionRoute, ProtectedRoute, RequireAuth } from '@/features/auth/components/AuthGate'
import { PERMISSIONS } from '@/lib/permissions'
import { ChangePasswordPage } from '@/features/auth/ui/ChangePasswordPage'
import { LoginPage } from '@/features/auth/ui/LoginPage'
import { SetPasswordPage } from '@/features/auth/ui/SetPasswordPage'
import { DashboardPage } from '@/features/dashboard/ui/DashboardPage'

/**
 * Heavy screens are loaded on demand so the initial bundle only carries the
 * shell, the dashboard and the auth screens. `AppLayout` renders the shared
 * Suspense fallback inside the content area, so the sidebar/header stay put
 * while a route chunk downloads.
 */
const AssignmentsPage = lazy(() =>
  import('@/features/orders/ui/AssignmentsPage').then((module) => ({
    default: module.AssignmentsPage,
  })),
)
const DiariesPage = lazy(() =>
  import('@/features/orders/ui/DiariesPage').then((module) => ({
    default: module.DiariesPage,
  })),
)
const DiaryPage = lazy(() =>
  import('@/features/orders/ui/DiaryPage').then((module) => ({
    default: module.DiaryPage,
  })),
)
const InstitutionsPage = lazy(() =>
  import('@/features/orders/ui/InstitutionsPage').then((module) => ({
    default: module.InstitutionsPage,
  })),
)
const OrdersPage = lazy(() =>
  import('@/features/orders/ui/OrdersPage').then((module) => ({
    default: module.OrdersPage,
  })),
)
const OrderEditorPage = lazy(() =>
  import('@/features/orders/ui/OrderEditorPage').then((module) => ({
    default: module.OrderEditorPage,
  })),
)
const OrderReviewPage = lazy(() =>
  import('@/features/orders/ui/OrderReviewPage').then((module) => ({
    default: module.OrderReviewPage,
  })),
)
const FacultyProgressPage = lazy(() =>
  import('@/features/reports/ui/FacultyProgressPage').then((module) => ({
    default: module.FacultyProgressPage,
  })),
)
const GradeSheetPage = lazy(() =>
  import('@/features/reports/ui/GradeSheetPage').then((module) => ({
    default: module.GradeSheetPage,
  })),
)
const PerformancePage = lazy(() =>
  import('@/features/reports/ui/PerformancePage').then((module) => ({
    default: module.PerformancePage,
  })),
)
const RolesPage = lazy(() =>
  import('@/features/roles/ui/RolesPage').then((module) => ({
    default: module.RolesPage,
  })),
)
const AuditLogPage = lazy(() =>
  import('@/features/audit/ui/AuditLogPage').then((module) => ({
    default: module.AuditLogPage,
  })),
)
const UsersPage = lazy(() =>
  import('@/features/users/ui/UsersPage').then((module) => ({
    default: module.UsersPage,
  })),
)
const ProfilePage = lazy(() =>
  import('@/features/users/ui/ProfilePage').then((module) => ({
    default: module.ProfilePage,
  })),
)
const ImportsPage = lazy(() =>
  import('@/features/imports/ui/ImportsPage').then((module) => ({
    default: module.ImportsPage,
  })),
)
const FacultyPage = lazy(() =>
  import('@/features/reference-data/ui/FacultyPage').then((module) => ({
    default: module.FacultyPage,
  })),
)
const DepartmentPage = lazy(() =>
  import('@/features/reference-data/ui/DepartmentPage').then((module) => ({
    default: module.DepartmentPage,
  })),
)
const ProgramPage = lazy(() =>
  import('@/features/reference-data/ui/ProgramPage').then((module) => ({
    default: module.ProgramPage,
  })),
)
const ProgramGroupPage = lazy(() =>
  import('@/features/reference-data/ui/ProgramGroupPage').then((module) => ({
    default: module.ProgramGroupPage,
  })),
)
const GroupPage = lazy(() =>
  import('@/features/reference-data/ui/GroupPage').then((module) => ({
    default: module.GroupPage,
  })),
)
const AcademicYearPage = lazy(() =>
  import('@/features/reference-data/ui/AcademicYearPage').then((module) => ({
    default: module.AcademicYearPage,
  })),
)
const PracticeTypePage = lazy(() =>
  import('@/features/reference-data/ui/PracticeTypePage').then((module) => ({
    default: module.PracticeTypePage,
  })),
)

function RootLayout() {
  return (
    <DirtyNavigationProvider>
      <AuthErrorBridge />
      <Outlet />
    </DirtyNavigationProvider>
  )
}

const router = createBrowserRouter(
  createRoutesFromElements(
    <Route element={<RootLayout />}>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/set-password" element={<SetPasswordPage />} />

      <Route element={<RequireAuth />}>
        <Route path="/password" element={<ChangePasswordPage />} />
      </Route>

      <Route element={<ProtectedRoute />}>
        <Route element={<AppLayout />}>
          <Route index element={<DashboardPage />} />
          <Route
            path="users"
            element={
              <PermissionRoute permission={PERMISSIONS.usersView}>
                <UsersPage />
              </PermissionRoute>
            }
          />
          <Route
            path="imports"
            element={
              <PermissionRoute permission={PERMISSIONS.usersImport}>
                <ImportsPage />
              </PermissionRoute>
            }
          />
          <Route path="profile" element={<ProfilePage />} />
          <Route
            path="orders"
            element={
              <PermissionRoute permission={PERMISSIONS.ordersView}>
                <OrdersPage />
              </PermissionRoute>
            }
          />
          <Route
            path="orders/new"
            element={
              <PermissionRoute permission={PERMISSIONS.ordersManage}>
                <OrderEditorPage />
              </PermissionRoute>
            }
          />
          <Route
            path="orders/:id/edit"
            element={
              <PermissionRoute permission={PERMISSIONS.ordersManage}>
                <OrderEditorPage />
              </PermissionRoute>
            }
          />
          <Route
            path="orders/:id"
            element={
              <PermissionRoute permission={PERMISSIONS.ordersView}>
                <OrderReviewPage />
              </PermissionRoute>
            }
          />
          <Route
            path="assignments"
            element={
              <PermissionRoute permission={PERMISSIONS.ordersView}>
                <AssignmentsPage />
              </PermissionRoute>
            }
          />
          <Route
            path="institutions"
            element={
              <PermissionRoute permission={PERMISSIONS.ordersView}>
                <InstitutionsPage />
              </PermissionRoute>
            }
          />
          <Route
            path="diaries"
            element={
              <PermissionRoute permission={PERMISSIONS.diariesView}>
                <DiariesPage />
              </PermissionRoute>
            }
          />
          <Route
            path="diaries/:id"
            element={
              <PermissionRoute permission={PERMISSIONS.diariesView}>
                <DiaryPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reports/performance"
            element={
              <PermissionRoute permission={PERMISSIONS.reportsView}>
                <PerformancePage />
              </PermissionRoute>
            }
          />
          <Route
            path="reports/grade-sheet"
            element={
              <PermissionRoute permission={PERMISSIONS.reportsView}>
                <GradeSheetPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reports/faculty-progress"
            element={
              <PermissionRoute permission={PERMISSIONS.reportsView}>
                <FacultyProgressPage />
              </PermissionRoute>
            }
          />
          <Route
            path="roles"
            element={
              <PermissionRoute permission={PERMISSIONS.rolesView}>
                <RolesPage />
              </PermissionRoute>
            }
          />
          <Route
            path="audit-logs"
            element={
              <PermissionRoute permission={PERMISSIONS.auditView}>
                <AuditLogPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/faculties"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <FacultyPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/departments"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <DepartmentPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/programs"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <ProgramPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/program-groups"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <ProgramGroupPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/groups"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <GroupPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/academic-years"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <AcademicYearPage />
              </PermissionRoute>
            }
          />
          <Route
            path="reference/practice-types"
            element={
              <PermissionRoute permission={PERMISSIONS.referenceView}>
                <PracticeTypePage />
              </PermissionRoute>
            }
          />
        </Route>
      </Route>

      <Route path="/forbidden" element={<ForbiddenPage />} />
      <Route path="*" element={<NotFoundPage />} />
    </Route>,
  ),
)

export default function App() {
  return <RouterProvider router={router} />
}
