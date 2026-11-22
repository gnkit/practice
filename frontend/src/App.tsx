import { Route, Routes } from 'react-router-dom'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'

function HomePage() {
  return (
    <main className="mx-auto flex min-h-screen max-w-3xl items-center p-6">
      <Card className="w-full">
        <CardHeader>
          <CardTitle>Система сопровождения практик</CardTitle>
          <CardDescription>
            Каркас React SPA. API доступен по адресу <code>/api/v1</code>.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex gap-3">
          <Button>Войти</Button>
          <Button variant="outline">Инструкция</Button>
        </CardContent>
      </Card>
    </main>
  )
}

function HealthPage() {
  return (
    <main className="mx-auto flex min-h-screen max-w-3xl items-center p-6">
      <Card className="w-full">
        <CardHeader>
          <CardTitle>API</CardTitle>
          <CardDescription>Проверка соединения появится после запуска backend.</CardDescription>
        </CardHeader>
      </Card>
    </main>
  )
}

export default function App() {
  return (
    <Routes>
      <Route path="/" element={<HomePage />} />
      <Route path="/health" element={<HealthPage />} />
    </Routes>
  )
}
