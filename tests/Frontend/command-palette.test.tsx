import { act, cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { beforeEach, afterEach, expect, it, vi } from 'vitest'
import type { ComponentProps } from 'react'
import { CommandPalette } from '@lqa/components/command-palette'
import Dashboard from '@lqa/pages/dashboard'

const mocks = vi.hoisted(() => ({ visit: vi.fn(), inbox: null as { unread: number; index: string } | null }))

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { visit: mocks.visit },
    Link: (props: ComponentProps<'a'>) => <a {...props} onClick={(event) => {
        event.preventDefault()
        mocks.visit(props.href)
        props.onClick?.(event)
    }} />,
    usePage: () => ({ props: { admin: { name: 'Fixture Admin' }, notificationInbox: mocks.inbox } }),
}))

const destinations = [
    { label: 'Dashboard', href: '/office', internal: true, icon: null },
    { label: 'Profile', href: '/office/profile', internal: true, icon: null },
]

beforeEach(() => {
    vi.stubGlobal('ResizeObserver', class {
        observe() {}
        unobserve() {}
        disconnect() {}
    })
    Element.prototype.scrollIntoView ??= () => {}
})

afterEach(() => {
    cleanup()
    vi.unstubAllGlobals()
    vi.clearAllMocks()
    mocks.inbox = null
})

it('opens with Cmd+K, moves selection with the arrow keys and activates it with Enter', () => {
    render(<CommandPalette destinations={destinations} shortcutDisabled={false} buttonClass="" />)
    fireEvent.keyDown(document, { metaKey: true, key: 'k' })
    const dialogue = screen.getByRole('dialog', { name: 'Quick navigation' })
    const input = within(dialogue).getByRole('combobox')
    const profile = within(dialogue).getByRole('option', { name: 'Profile' })

    fireEvent.keyDown(input, { key: 'ArrowDown' })
    expect(input.getAttribute('aria-activedescendant')).toBe(profile.id)
    expect(profile.getAttribute('aria-selected')).toBe('true')
    fireEvent.keyDown(input, { key: 'Enter' })
    expect(mocks.visit).toHaveBeenCalledWith('/office/profile')
    expect(screen.queryByRole('dialog')).toBeNull()
})

it('debounces provider search, aborts older requests and ignores a stale response', async () => {
    type Reply = Pick<Response, 'ok' | 'json'>
    const pending: Array<(value: Reply) => void> = []
    const fetch = vi.fn<(url: string, options: { signal: AbortSignal }) => Promise<Reply>>(
        () => new Promise((resolve) => pending.push(resolve)),
    )
    vi.stubGlobal('fetch', fetch)

    render(<CommandPalette destinations={destinations} search={{ url: '/office/search', minLength: 2, maxLength: 200 }}
        shortcutDisabled={false} buttonClass="" />)
    fireEvent.click(screen.getByRole('button', { name: 'Open quick navigation' }))
    const input = screen.getByRole('combobox')

    fireEvent.change(input, { target: { value: 'ol' } })
    fireEvent.change(input, { target: { value: 'old' } })
    expect(fetch).not.toHaveBeenCalled()
    await waitFor(() => expect(fetch).toHaveBeenCalledTimes(1))
    expect(fetch.mock.calls[0][0]).toBe('/office/search?q=old')

    fireEvent.change(input, { target: { value: 'new' } })
    expect(fetch.mock.calls[0][1].signal.aborted).toBe(true)
    await waitFor(() => expect(fetch).toHaveBeenCalledTimes(2))
    await act(async () => pending[1]({
        ok: true,
        json: async () => ({ query: 'new', results: [{ title: 'New record', description: null, url: '/new', provider_label: 'Records' }] }),
    }))
    expect(screen.getByRole('option', { name: /New record/ }).getAttribute('href')).toBe('/new')
    await act(async () => pending[0]({
        ok: true,
        json: async () => ({ query: 'old', results: [{ title: 'Old record', description: null, url: '/old', provider_label: 'Records' }] }),
    }))
    expect(screen.queryByRole('option', { name: /Old record/ })).toBeNull()
    expect(screen.getByRole('option', { name: /New record/ })).toBeTruthy()
})

it('shows an empty dashboard or the real unread count supplied by the inbox', () => {
    const dashboard = render(<Dashboard />)
    expect(screen.getByRole('heading', { name: 'No dashboard widgets yet' })).toBeTruthy()
    mocks.inbox = { unread: 3, index: '/office/notifications' }
    dashboard.rerender(<Dashboard />)
    expect(screen.getByRole('link', { name: /Notifications 3 unread/ }).getAttribute('href')).toBe('/office/notifications')
    expect(screen.queryByRole('heading', { name: 'No dashboard widgets yet' })).toBeNull()
})
