import { Route, Routes } from 'react-router-dom'
import { AppLayout } from '@/app/layouts/AppLayout'
import { DashboardPage } from '@/app/pages/DashboardPage'
import { ForbiddenPage, NotFoundPage } from '@/app/pages/StatusPages'
import { AuthErrorBridge } from '@/features/auth/components/AuthErrorBridge'
import { ProtectedRoute, RequireAuth } from '@/features/auth/components/AuthGate'
import { ActivatePage } from '@/features/auth/ui/ActivatePage'
import { ChangePasswordPage } from '@/features/auth/ui/ChangePasswordPage'
import { LoginPage } from '@/features/auth/ui/LoginPage'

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
          </Route>
        </Route>

        <Route path="/forbidden" element={<ForbiddenPage />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </>
  )
}
