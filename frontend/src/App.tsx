import { lazy, Suspense, useEffect, useState, type ReactNode } from 'react'
import { BrowserRouter, Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { ErrorBoundary } from './ErrorBoundary.tsx'
import Landing from './pages/Landing.tsx'
import { useSession } from './session.ts'

const Register = lazy(() => import('./pages/Auth.tsx').then((module) => ({ default: module.Register })))
const Login = lazy(() => import('./pages/Auth.tsx').then((module) => ({ default: module.Login })))
const ForgotPassword = lazy(() => import('./pages/Auth.tsx').then((module) => ({ default: module.ForgotPassword })))
const ResetPassword = lazy(() => import('./pages/Auth.tsx').then((module) => ({ default: module.ResetPassword })))
const Onboarding = lazy(() => import('./pages/Onboarding.tsx'))
const Admin = lazy(() => import('./pages/Admin.tsx'))
const Books = lazy(() => import('./pages/Books.tsx'))
const Stock = lazy(() => import('./pages/Stock.tsx'))
const Assistant = lazy(() => import('./pages/Assistant.tsx'))
const Diacritics = lazy(() => import('./pages/Diacritics.tsx'))

function SessionGate({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(useSession.persist.hasHydrated())

  useEffect(() => useSession.persist.onFinishHydration(() => setReady(true)), [])

  if (!ready) {
    return <p className="loading">Loading…</p>
  }

  return children
}

function RequireAuth() {
  const token = useSession((state) => state.token)
  if (!token) {
    return <Navigate to="/login" replace />
  }

  return <Outlet />
}

function RequireBusiness() {
  const businessId = useSession((state) => state.businessId)
  if (!businessId) {
    return <Navigate to="/onboarding" replace />
  }

  return <Outlet />
}

export default function App() {
  return (
    <ErrorBoundary>
      <SessionGate>
        <BrowserRouter>
          <Suspense fallback={<p className="loading">Loading…</p>}>
            <Routes>
              <Route path="/" element={<Landing />} />
              <Route path="/register" element={<Register />} />
              <Route path="/login" element={<Login />} />
              <Route path="/forgot-password" element={<ForgotPassword />} />
              <Route path="/reset-password" element={<ResetPassword />} />
              <Route path="/diacritics" element={<Diacritics />} />
              <Route element={<RequireAuth />}>
                <Route path="/onboarding" element={<Onboarding />} />
                <Route element={<RequireBusiness />}>
                  <Route path="/admin" element={<Admin />} />
                  <Route path="/books" element={<Books />} />
                  <Route path="/stock" element={<Stock />} />
                  <Route path="/assistant" element={<Assistant />} />
                </Route>
              </Route>
            </Routes>
          </Suspense>
        </BrowserRouter>
      </SessionGate>
    </ErrorBoundary>
  )
}
