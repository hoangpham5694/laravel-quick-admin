import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import Login from '@lqa/pages/auth/login'
import type { LoginCaptcha } from '@lqa/lib/login-captcha'

const mocks = vi.hoisted(() => ({
    captcha: null as LoginCaptcha | null,
    data: { email: 'admin@example.test', password: 'fixture-password', captcha_token: '', remember: false },
    send: vi.fn(),
    transform: vi.fn(),
}))

vi.mock('@lqa/components/theme', () => ({ ThemeSelect: () => null }))

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react')
    return {
        Head: () => null,
        usePage: () => ({
            props: { branding: { name: 'Laravel Quick Admin' }, links: { login: '/admin/login' }, captcha: mocks.captcha },
        }),
        useForm: () => {
            const [data, setData] = useState(mocks.data)
            return {
                data,
                setData: (key: keyof typeof data, value: string | boolean) => setData((current) => ({ ...current, [key]: value })),
                errors: {},
                clearErrors: vi.fn(),
                processing: false,
                transform: mocks.transform,
                reset: vi.fn(),
                post: (url: string, options: { onFinish: () => void }) => {
                    const transform = mocks.transform.mock.lastCall?.[0]
                    mocks.send(url, transform(data))
                    options.onFinish()
                },
            }
        },
    }
})

afterEach(() => {
    cleanup()
    vi.unstubAllGlobals()
    vi.clearAllMocks()
})

it('keeps remember me off by default and sends the checked value after opt-in', () => {
    mocks.captcha = null
    render(<Login />)
    const remember = screen.getByRole<HTMLInputElement>('checkbox', { name: 'Remember me on this device' })
    const submit = screen.getByRole('button', { name: 'Sign in' })

    expect(remember.checked).toBe(false)
    fireEvent.click(submit)
    expect(mocks.send).toHaveBeenLastCalledWith('/admin/login', { ...mocks.data, remember: false })

    fireEvent.click(remember)
    expect(remember.checked).toBe(true)
    fireEvent.click(submit)
    expect(mocks.send).toHaveBeenLastCalledWith('/admin/login', { ...mocks.data, remember: true })
})

it('obtains a fresh reCAPTCHA token for each submission', async () => {
    mocks.captcha = { provider: 'recaptcha', siteKey: 'site-key', action: 'admin_login' }
    const execute = vi.fn().mockResolvedValueOnce('first-token').mockResolvedValueOnce('next-token')
    vi.stubGlobal('grecaptcha', { ready: (callback: () => void) => callback(), execute })
    render(<Login />)
    const submit = screen.getByRole('button', { name: 'Sign in' })

    fireEvent.click(submit)
    const script = document.querySelector('script[src*="recaptcha/api.js"]')
    expect(script).toBeTruthy()
    fireEvent.load(script!)
    await waitFor(() => expect(mocks.send).toHaveBeenCalledWith('/admin/login', {
        ...mocks.data, captcha_token: 'first-token',
    }))
    expect(execute).toHaveBeenCalledWith('site-key', { action: 'admin_login' })

    fireEvent.click(submit)
    await waitFor(() => expect(mocks.send).toHaveBeenLastCalledWith('/admin/login', {
        ...mocks.data, captcha_token: 'next-token',
    }))
})

it('requires a Turnstile token and resets the widget after posting it', async () => {
    mocks.captcha = { provider: 'turnstile', siteKey: 'site-key', action: 'admin_login' }
    const widget = { render: vi.fn().mockReturnValue('widget-id'), reset: vi.fn(), remove: vi.fn() }
    vi.stubGlobal('turnstile', widget)
    const page = render(<Login />)
    const script = document.querySelector('script[src*="turnstile/v0/api.js"]')
    expect(script).toBeTruthy()
    fireEvent.load(script!)
    await waitFor(() => expect(widget.render).toHaveBeenCalledTimes(1))

    const submit = screen.getByRole('button', { name: 'Sign in' })
    fireEvent.click(submit)
    await screen.findByText('Complete CAPTCHA verification and try again.')
    expect(mocks.send).not.toHaveBeenCalled()

    const options = widget.render.mock.lastCall?.[1]
    expect(options.action).toBe('admin_login')
    act(() => options.callback('widget-token'))
    fireEvent.click(submit)

    await waitFor(() => expect(mocks.send).toHaveBeenCalledWith('/admin/login', {
        ...mocks.data, captcha_token: 'widget-token',
    }))
    expect(widget.reset).toHaveBeenCalledWith('widget-id')
    page.unmount()
    expect(widget.remove).toHaveBeenCalledWith('widget-id')
})
