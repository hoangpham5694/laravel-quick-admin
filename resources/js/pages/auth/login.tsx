import { Head, useForm, usePage } from '@inertiajs/react'
import { useEffect, useRef, useState, type SubmitEvent } from 'react'
import { ThemeSelect } from '@lqa/components/theme'
import { useLoginCaptcha, type LoginCaptcha } from '@lqa/lib/login-captcha'

type SharedProps = {
    branding: { name: string }
    links: { login: string }
    captcha?: LoginCaptcha | null
}

export default function Login() {
    const { branding, links, captcha } = usePage<SharedProps>().props
    const { data, setData, post, transform, errors, clearErrors, processing, reset } = useForm({
        email: '',
        password: '',
        captcha_token: '',
        remember: false,
    })

    const email = useRef<HTMLInputElement>(null)
    const password = useRef<HTMLInputElement>(null)

    const challenge = useLoginCaptcha(captcha)
    const captchaAlert = useRef<HTMLParagraphElement>(null)
    const submitting = useRef(false)
    const mounted = useRef(false)
    const [verifying, setVerifying] = useState(false)
    const [captchaError, setCaptchaError] = useState('')
    const unavailable = captcha?.provider === 'unavailable'
    const message = errors.captcha_token || captchaError || challenge.error
        || (unavailable ? 'CAPTCHA verification is unavailable. Please contact the site administrator.' : '')
    const busy = processing || verifying

    useEffect(() => {
        mounted.current = true
        return () => { mounted.current = false }
    }, [])

    useEffect(() => {
        if (message) captchaAlert.current?.focus()
    }, [message])

    async function submit(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault()
        if (submitting.current || unavailable) return

        submitting.current = true
        setVerifying(Boolean(captcha))
        setCaptchaError('')
        clearErrors('captcha_token')

        let token = ''
        if (captcha) {
            try {
                token = await challenge.token()
                if (mounted.current && !token) setCaptchaError('Complete CAPTCHA verification and try again.')
            } catch {
                if (mounted.current) setCaptchaError('Could not verify CAPTCHA. Please try again.')
            } finally {
                if (mounted.current) setVerifying(false)
            }

            if (!mounted.current || !token) {
                submitting.current = false
                return
            }
        }

        transform((values) => ({ ...values, captcha_token: token }))
        post(links.login, {
            onError: (errors) => {
                if (!errors.captcha_token) (errors.email ? email : password).current?.focus()
            },
            onFinish: () => {
                submitting.current = false
                transform((values) => values)
                challenge.reset()
                reset('password')
            },
        })
    }

    return (
        <main className="lqa-auth grid min-h-dvh place-items-center bg-background px-4 text-foreground">
            <Head title="Sign in" />
            <div className="absolute top-4 right-4"><ThemeSelect /></div>
            <form onSubmit={submit} aria-busy={busy} className="lqa-auth-card grid w-full max-w-sm gap-4 rounded-xl border border-border bg-card p-6 shadow-sm">
                <header>
                    <p className="text-sm text-muted-foreground">{branding.name}</p>
                    <h1 className="text-2xl font-semibold">Sign in</h1>
                </header>
                <div className="grid gap-1.5">
                    <label htmlFor="email" className="text-sm font-medium">Email</label>
                    <input ref={email} id="email" type="email" autoComplete="username" required value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        aria-invalid={Boolean(errors.email)} aria-describedby={errors.email ? 'email-error' : undefined}
                        className="rounded-md border border-border px-3 py-2" />
                    {errors.email && <p id="email-error" role="alert" className="text-sm text-destructive">{errors.email}</p>}
                </div>
                <div className="grid gap-1.5">
                    <label htmlFor="password" className="text-sm font-medium">Password</label>
                    <input ref={password} id="password" type="password" autoComplete="current-password" required value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                        aria-invalid={Boolean(errors.password)} aria-describedby={errors.password ? 'password-error' : undefined}
                        className="rounded-md border border-border px-3 py-2" />
                    {errors.password && <p id="password-error" role="alert" className="text-sm text-destructive">{errors.password}</p>}
                </div>
                <div className="grid gap-1.5">
                    <label className="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" checked={data.remember} onChange={(event) => setData('remember', event.target.checked)}
                            aria-invalid={Boolean(errors.remember)} aria-describedby={errors.remember ? 'remember-error' : undefined} />
                        Remember me on this device
                    </label>
                    {errors.remember && <p id="remember-error" role="alert" className="text-sm text-destructive">{errors.remember}</p>}
                </div>
                {captcha?.provider === 'turnstile' && <div ref={challenge.container} />}
                {message && <p ref={captchaAlert} tabIndex={-1} role="alert" className="text-sm text-destructive">{message}</p>}
                <button disabled={busy || unavailable} className="rounded-md bg-primary px-4 py-2 font-medium text-primary-foreground disabled:opacity-60">
                    {busy ? 'Signing in…' : 'Sign in'}
                </button>
            </form>
        </main>
    )
}
