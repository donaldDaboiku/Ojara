import { useState, type ReactNode } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { Link, useNavigate } from 'react-router-dom'
import { z } from 'zod'
import { ApiError, api } from '../api.ts'
import { copy } from '../copy.ts'
import { useSession, type Membership, type User } from '../session.ts'
import styles from '../ui.module.css'

function toE164(value: string): string {
  const compact = value.replace(/[\s()-]/g, '')
  if (compact.startsWith('+')) return compact
  if (compact.startsWith('234')) return `+${compact}`
  if (compact.startsWith('0')) return `+234${compact.slice(1)}`
  if (/^[789]\d{9}$/.test(compact)) return `+234${compact}`
  return compact
}

const phoneField = z.string().trim().min(1, 'Enter your phone number.').transform(toE164).pipe(
  z.string().regex(/^\+[1-9]\d{7,14}$/, 'Use a phone number like 08012345678.'),
)

const registerSchema = z.object({
  name: z.string().trim().min(1, 'Enter your name.'),
  phone: phoneField,
  email: z.string(),
  password: z.string().min(8, 'Use at least 8 characters.'),
})

const loginSchema = z.object({
  phone: phoneField,
  password: z.string().min(1, 'Enter your password.'),
})

type RegisterValues = z.infer<typeof registerSchema>
type LoginValues = z.infer<typeof loginSchema>

function message(error: unknown): string {
  if (error instanceof ApiError) {
    return Object.values(error.details).flat()[0] ?? error.message
  }

  return 'The request failed.'
}

function Frame({ title, children }: { title: string, children: ReactNode }) {
  return (
    <main className={styles.page}>
      <header className={styles.hero}>
        <p className={styles.parent}><Link to="/">{copy.brand}</Link></p>
        <h1 className={styles.brand}>{title}</h1>
      </header>
      {children}
    </main>
  )
}

export function Register() {
  const navigate = useNavigate()
  const signIn = useSession((state) => state.signIn)
  const [error, setError] = useState<string | null>(null)
  const form = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: { name: '', phone: '+234', email: '', password: '' },
  })

  return (
    <Frame title="Create an account">
      <form
        className={`${styles.stack} ${styles.sheet}`}
        onSubmit={form.handleSubmit(async (values) => {
          setError(null)
          try {
            const result = await api<{ data: { token: string, user: User } }>('/auth/register', {
              body: {
                name: values.name,
                phone: values.phone,
                password: values.password,
                device_name: 'web',
                ...(values.email ? { email: values.email } : {}),
              },
            })
            signIn(result.data.token, result.data.user)
            navigate('/onboarding')
          } catch (caught) {
            setError(message(caught))
          }
        })}
      >
        <label className={styles.label}>
          Name
          <input className={styles.input} {...form.register('name')} />
          {form.formState.errors.name ? <span className={styles.error}>{form.formState.errors.name.message}</span> : null}
        </label>
        <label className={styles.label}>
          Phone
          <input className={styles.input} {...form.register('phone')} />
          {form.formState.errors.phone ? <span className={styles.error}>{form.formState.errors.phone.message}</span> : null}
        </label>
        <label className={styles.label}>
          Email (optional)
          <input className={styles.input} {...form.register('email')} />
          {form.formState.errors.email ? <span className={styles.error}>{form.formState.errors.email.message}</span> : null}
        </label>
        <label className={styles.label}>
          Password
          <input className={styles.input} type="password" {...form.register('password')} />
          {form.formState.errors.password ? <span className={styles.error}>{form.formState.errors.password.message}</span> : null}
        </label>
        {error ? <p className={styles.error}>{error}</p> : null}
        <button className={styles.button} type="submit">Create account</button>
      </form>
      <p><Link to="/login">Log in</Link></p>
    </Frame>
  )
}

export function Login() {
  const navigate = useNavigate()
  const signIn = useSession((state) => state.signIn)
  const [error, setError] = useState<string | null>(null)
  const form = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    defaultValues: { phone: '+234', password: '' },
  })

  return (
    <Frame title="Log in">
      <form
        className={`${styles.stack} ${styles.sheet}`}
        onSubmit={form.handleSubmit(async (values) => {
          setError(null)
          try {
            const result = await api<{ data: { token: string, user: User, businesses: Membership[] } }>('/auth/login', {
              body: { phone: values.phone, password: values.password, device_name: 'web' },
            })
            signIn(result.data.token, result.data.user, result.data.businesses)
            navigate(result.data.businesses.length > 0 ? '/admin' : '/onboarding')
          } catch (caught) {
            setError(message(caught))
          }
        })}
      >
        <label className={styles.label}>
          Phone
          <input className={styles.input} {...form.register('phone')} />
          {form.formState.errors.phone ? <span className={styles.error}>{form.formState.errors.phone.message}</span> : null}
        </label>
        <label className={styles.label}>
          Password
          <input className={styles.input} type="password" {...form.register('password')} />
          {form.formState.errors.password ? <span className={styles.error}>{form.formState.errors.password.message}</span> : null}
        </label>
        {error ? <p className={styles.error}>{error}</p> : null}
        <button className={styles.button} type="submit">Log in</button>
      </form>
      <p><Link to="/forgot-password">Forgot password</Link></p>
    </Frame>
  )
}

export function ForgotPassword() {
  const [email, setEmail] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  return (
    <Frame title="Reset password">
      <p className={styles.notice}>Password reset uses email. Phone reset arrives with SMS OTP later.</p>
      <form
        className={`${styles.stack} ${styles.sheet}`}
        onSubmit={async (event) => {
          event.preventDefault()
          setError(null)
          try {
            const result = await api<{ data: { message: string } }>('/auth/forgot-password', { body: { email } })
            setNotice(result.data.message)
          } catch (caught) {
            setError(message(caught))
          }
        }}
      >
        <label className={styles.label}>
          Email
          <input className={styles.input} value={email} onChange={(event) => setEmail(event.target.value)} />
        </label>
        {notice ? <p>{notice}</p> : null}
        {error ? <p className={styles.error}>{error}</p> : null}
        <button className={styles.button} type="submit">Send reset link</button>
      </form>
    </Frame>
  )
}

export function ResetPassword() {
  const params = new URLSearchParams(window.location.search)
  const [email, setEmail] = useState(params.get('email') ?? '')
  const [token, setToken] = useState(params.get('token') ?? '')
  const [password, setPassword] = useState('')
  const [notice, setNotice] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)

  return (
    <Frame title="Choose a new password">
      <form
        className={`${styles.stack} ${styles.sheet}`}
        onSubmit={async (event) => {
          event.preventDefault()
          setError(null)
          try {
            const result = await api<{ data: { message: string } }>('/auth/reset-password', {
              body: { email, token, password },
            })
            setNotice(result.data.message)
          } catch (caught) {
            setError(message(caught))
          }
        }}
      >
        <label className={styles.label}>
          Email
          <input className={styles.input} value={email} onChange={(event) => setEmail(event.target.value)} />
        </label>
        <label className={styles.label}>
          Reset token
          <input className={styles.input} value={token} onChange={(event) => setToken(event.target.value)} />
        </label>
        <label className={styles.label}>
          New password
          <input className={styles.input} type="password" value={password} onChange={(event) => setPassword(event.target.value)} />
        </label>
        {notice ? <p>{notice}</p> : null}
        {error ? <p className={styles.error}>{error}</p> : null}
        <button className={styles.button} type="submit">Update password</button>
      </form>
    </Frame>
  )
}
