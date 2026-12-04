import { App, router } from '@inertiajs/react'
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import { ThemeProvider } from '@lqa/components/theme'
import Dashboard from '@lqa/pages/dashboard'

afterEach(() => {
    cleanup()
    vi.unstubAllGlobals()
})

it('keeps the collapsed layout through a real Inertia client visit', async () => {
    vi.stubGlobal('scrollTo', vi.fn())
    vi.stubGlobal('matchMedia', () => ({
        matches: false,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }))
    const props = {
        errors: {},
        admin: { name: 'Before visit' },
        branding: { name: 'Laravel Quick Admin' },
        links: { dashboard: '/admin', logout: '/admin/logout', site: '/' },
    }

    render(
        <ThemeProvider>
            <App
                initialPage={{
                    component: 'dashboard',
                    url: '/admin',
                    version: null,
                    props,
                    flash: {},
                    rescuedProps: [],
                    rememberedState: {},
                }}
                initialComponent={Dashboard}
                resolveComponent={async () => Dashboard}
            />
        </ThemeProvider>,
    )
    fireEvent.click(screen.getByRole('button', { name: 'Collapse sidebar' }))
    await act(async () => {
        router.push({ url: '/admin?page=2', props: { ...props, admin: { name: 'After visit' } } })
    })

    expect(await screen.findByText('Signed in as After visit.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Expand sidebar' }).getAttribute('aria-expanded')).toBe('false')
})
