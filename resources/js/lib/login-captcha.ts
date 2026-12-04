import { useEffect, useRef, useState } from 'react'

export type LoginCaptcha = {
    provider: 'recaptcha' | 'turnstile'
    siteKey: string
    action: string
} | { provider: 'unavailable' }

type CaptchaWindow = Window & {
    grecaptcha?: {
        ready: (callback: () => void) => void
        execute: (siteKey: string, options: { action: string }) => Promise<string>
    }
    turnstile?: {
        render: (container: HTMLElement, options: {
            sitekey: string
            action: string
            size: 'flexible'
            'response-field': false
            callback: (token: string) => void
            'expired-callback': () => void
            'error-callback': () => void
        }) => string
        reset: (id: string) => void
        remove: (id: string) => void
    }
}

const scripts = new Map<string, Promise<void>>()

function loadScript(url: string): Promise<void> {
    const existing = scripts.get(url)
    if (existing) return existing

    const loading = new Promise<void>((resolve, reject) => {
        const script = document.createElement('script')
        function fail() {
            window.clearTimeout(timeout)
            script.remove()
            scripts.delete(url)
            reject(new Error('CAPTCHA script unavailable'))
        }

        const timeout = window.setTimeout(fail, 10000)
        script.src = url
        script.async = true
        script.onerror = fail
        script.onload = () => {
            window.clearTimeout(timeout)
            resolve()
        }
        document.head.appendChild(script)
    })
    scripts.set(url, loading)

    return loading
}

async function recaptchaToken(siteKey: string, action: string): Promise<string> {
    const browser: CaptchaWindow = window
    await loadScript('https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(siteKey))

    const api = browser.grecaptcha
    if (!api) throw new Error('reCAPTCHA unavailable')

    let timeout: number | undefined
    try {
        return await new Promise<string>((resolve, reject) => {
            timeout = window.setTimeout(() => reject(new Error('reCAPTCHA timed out')), 10000)
            api.ready(() => {
                Promise.resolve().then(() => api.execute(siteKey, { action })).then(resolve, reject)
            })
        })
    } finally {
        window.clearTimeout(timeout)
    }
}

export function useLoginCaptcha(captcha: LoginCaptcha | null | undefined) {
    const container = useRef<HTMLDivElement>(null)
    const turnstileToken = useRef('')
    const widget = useRef<{ api: NonNullable<CaptchaWindow['turnstile']>, id: string } | null>(null)
    const [error, setError] = useState('')
    const provider = captcha?.provider
    const siteKey = captcha && 'siteKey' in captcha ? captcha.siteKey : undefined
    const action = captcha && 'action' in captcha ? captcha.action : undefined

    useEffect(() => {
        if (provider !== 'turnstile' || !siteKey || !action) return

        let disposed = false
        turnstileToken.current = ''
        setError('')

        loadScript('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit')
            .then(() => {
                if (disposed || !container.current) return
                const browser: CaptchaWindow = window
                const api = browser.turnstile
                if (!api) throw new Error('Turnstile unavailable')

                const id = api.render(container.current, {
                    sitekey: siteKey,
                    action,
                    size: 'flexible',
                    'response-field': false,
                    callback: (token) => {
                        if (disposed) return
                        turnstileToken.current = token
                        setError('')
                    },
                    'expired-callback': () => {
                        if (disposed) return
                        turnstileToken.current = ''
                    },
                    'error-callback': () => {
                        if (disposed) return
                        turnstileToken.current = ''
                        setError('Could not verify CAPTCHA. Please try again.')
                    },
                })
                widget.current = { api, id }
            })
            .catch(() => {
                if (!disposed) setError('Could not load CAPTCHA. Refresh the page to try again.')
            })

        return () => {
            disposed = true
            const current = widget.current
            widget.current = null
            turnstileToken.current = ''
            if (current) current.api.remove(current.id)
        }
    }, [provider, siteKey, action])

    return {
        container,
        error,
        async token() {
            if (captcha?.provider === 'recaptcha') return recaptchaToken(captcha.siteKey, captcha.action)
            return turnstileToken.current
        },
        reset() {
            turnstileToken.current = ''
            const current = widget.current
            if (current) current.api.reset(current.id)
        },
    }
}
