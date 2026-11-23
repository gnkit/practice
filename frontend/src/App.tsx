import { Route, Routes } from 'react-router-dom'
import { AppLayout } from '@/app/layouts/AppLayout'
import { DashboardPage } from '@/app/pages/DashboardPage'
import { ForbiddenPage, NotFoundPage } from '@/app/pages/StatusPages'
import { AuthErrorBridge } from '@/features/auth/components/AuthErrorBridge'
import { ProtectedRoute, RequireAuth } from '@/features/auth/components/AuthGate'
import { ActivatePage } from '@/features/auth/ui/ActivatePage'
import { ChangePasswordPage } from '@/features/auth/ui/ChangePasswordPage'
import { LoginPage } from '@/features/auth/ui/LoginPage'
import { DepartmentPage } from '@/features/reference-data/ui/DepartmentPage'
import { FacultyPage } from '@/features/reference-data/ui/FacultyPage'
import { GroupPage } from '@/features/reference-data/ui/GroupPage'
import { ProgramPage } from '@/features/reference-data/ui/ProgramPage'
import { ImportsPage } from '@/features/imports/ui/ImportsPage'
import { RolesPage } from '@/features/roles/ui/RolesPage'
import { SettingsPage } from '@/features/settings/ui/SettingsPage'
import { ProfilePage } from '@/features/users/ui/ProfilePage'
import { UsersPage } from '@/features/users/ui/UsersPage'

export default function App() {
  return (
    <>
      <AuthErrorBridge />
      <Routes>
        <Route path="/login" element={<LoginPage />} />
        <Route path="/activate" element={<ActivatePage />} />

        <Route element={<RequireAuth />}>
          <Route path="/password" element={<ChangePasswordPage />} />
        </Route>

        <Route element={<ProtectedRoute />}>
          <Route element={<AppLayout />}>
            <Route index element={<DashboardPage />} />
            <Route path="users" element={<UsersPage />} />
            <Route path="imports" element={<ImportsPage />} />
            <Route path="profile" element={<ProfilePage />} />
            <Route path="roles" element={<RolesPage />} />
            <Route path="settings" element={<SettingsPage />} />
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
