import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import type { ComponentProps } from 'react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { FlashToasts } from '@lqa/components/flash-toasts'
import { ThemeProvider, ThemeSelect } from '@lqa/components/theme'
import Profile from '@lqa/pages/profile/edit'
import EditAdmin from '@lqa/pages/admins/edit'
import ErrorPage from '@lqa/pages/error'
import MenuSettings from '@lqa/pages/menu/index'

const mocks = vi.hoisted(() => ({
    page: {
        url: '/admin',
        props: {
            template: 'default' as 'default' | 'shadcn-admin',
            admin: { id: 1, name: 'Fixture Admin' },
            branding: { name: 'Laravel Quick Admin' },
            links: { dashboard: '/admin', logout: '/admin/logout', site: '/', profile: '/admin/profile', admins: '/admin/admins', menu: '/admin/menu' },
            permissions: { manageAdmins: false, manageMenu: false },
            menu: [] as { id: number; title: string; href: string | null; newTab: boolean; active: boolean; children: unknown[] }[],
        },
    },
    post: vi.fn(),
    patch: vi.fn(),
    put: vi.fn(),
    flash: vi.fn(),
    toast: vi.fn(),
}))

vi.mock('@inertiajs/react', () => ({
    Link: (props: ComponentProps<'a'>) => <a {...props} />,
    usePage: () => mocks.page,
    Head: () => null,
    useForm: (data: Record<string, unknown>) => ({
        data, post: mocks.post, patch: mocks.patch, put: mocks.put, processing: false, errors: {},
    }),
    router: { on: mocks.flash, patch: mocks.patch },
}))

vi.mock('sonner', () => ({
    Toaster: () => null,
    toast: { success: mocks.toast },
}))

const media = {
    matches: false,
    addEventListener: vi.fn(),
    removeEventListener: vi.fn(),
}

beforeEach(() => {
    vi.stubGlobal('ResizeObserver', class {
        observe() {}
        unobserve() {}
        disconnect() {}
    })
    Element.prototype.scrollIntoView ??= () => {}
    localStorage.clear()
    mocks.page.url = '/admin'
    mocks.page.props.template = 'default'
    mocks.page.props.permissions.manageAdmins = false
    mocks.page.props.permissions.manageMenu = false
    mocks.page.props.menu = []
    vi.clearAllMocks()
    media.matches = false
    vi.stubGlobal('matchMedia', () => media)
    mocks.flash.mockReturnValue(() => {})
})

afterEach(() => {
    vi.unstubAllGlobals()
    cleanup()
    vi.unstubAllGlobals()
    document.documentElement.classList.remove('dark')
})

it('keeps the collapsed sidebar when layout content changes', () => {
    const page = render(<ThemeProvider><AdminLayout><h1>First page</h1></AdminLayout></ThemeProvider>)
    const toggle = screen.getByRole('button', { name: 'Collapse sidebar' })
    fireEvent.click(toggle)
    expect(toggle.getAttribute('aria-expanded')).toBe('false')

    page.rerender(<ThemeProvider><AdminLayout><h1>Second page</h1></AdminLayout></ThemeProvider>)
    expect(screen.getByRole('heading', { name: 'Second page' })).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Expand sidebar' }).getAttribute('aria-expanded')).toBe('false')
    expect(screen.getByRole('link', { name: 'Dashboard' }).getAttribute('aria-current')).toBe('page')
})

it('opens and dismisses mobile navigation and restores focus', async () => {
    render(<ThemeProvider><AdminLayout><h1>Dashboard</h1></AdminLayout></ThemeProvider>)
    const trigger = screen.getByRole('button', { name: 'Open navigation' })
    fireEvent.click(trigger)

    const drawer = await screen.findByRole('dialog', { name: 'Laravel Quick Admin' })
    expect(within(drawer).getByRole('link', { name: 'Dashboard' }).getAttribute('href')).toBe('/admin')
    fireEvent.keyDown(drawer, { key: 'Escape' })
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    await waitFor(() => expect(document.activeElement).toBe(trigger))
})

it('filters quick navigation from a keyboard shortcut', async () => {
    render(<ThemeProvider><AdminLayout><h1>Dashboard</h1></AdminLayout></ThemeProvider>)
    fireEvent.keyDown(document, { ctrlKey: true, key: 'k' })

    const dialog = await screen.findByRole('dialog', { name: 'Quick navigation' })
    const filter = within(dialog).getByRole('combobox', { name: 'Filter destinations' })
    fireEvent.change(filter, { target: { value: 'site' } })
    expect(within(dialog).getByRole('option', { name: 'View site' }).getAttribute('href')).toBe('/')
    expect(within(dialog).queryByRole('option', { name: 'Dashboard' })).toBeNull()
    fireEvent.change(filter, { target: { value: 'other' } })
    expect(within(dialog).getByRole('status').textContent).toBe('No destinations found.')
})

it('applies the theme choice and follows a system theme change', () => {
    render(<ThemeProvider><ThemeSelect /></ThemeProvider>)
    const select = screen.getByRole('combobox', { name: 'Color theme' })
    fireEvent.change(select, { target: { value: 'dark' } })
    expect(document.documentElement.classList.contains('dark')).toBe(true)
    expect(localStorage.getItem('lqa.theme')).toBe('dark')

    fireEvent.change(select, { target: { value: 'light' } })
    expect(document.documentElement.classList.contains('dark')).toBe(false)

    fireEvent.change(select, { target: { value: 'system' } })
    media.matches = true
    media.addEventListener.mock.lastCall?.[1]()
    expect(document.documentElement.classList.contains('dark')).toBe(true)
})

it('shows flash by ID and ignores a replayed event', () => {
    const flash = { lqaToast: { id: 'notification-1', message: 'Signed in successfully.' } }
    render(<ThemeProvider><FlashToasts initialFlash={flash} /></ThemeProvider>)
    const replay = mocks.flash.mock.lastCall?.[1]
    replay({ detail: { flash } })
    expect(mocks.toast).toHaveBeenCalledTimes(1)

    replay({ detail: { flash: { lqaToast: { id: 'notification-2', message: 'Saved.' } } } })
    expect(mocks.toast).toHaveBeenLastCalledWith('Saved.', { id: 'notification-2' })
    replay({ detail: { flash } })
    expect(mocks.toast).toHaveBeenCalledTimes(2)
})

it('keeps profile visible and shows admin management only with permission', () => {
    mocks.page.url = '/admin/profile'
    const page = render(<ThemeProvider><AdminLayout><h1>Profile</h1></AdminLayout></ThemeProvider>)
    const navigation = screen.getByRole('navigation', { name: 'Admin navigation' })
    expect(within(navigation).getByRole('link', { name: 'Profile' }).getAttribute('aria-current')).toBe('page')
    expect(within(navigation).queryByRole('link', { name: 'Admin accounts' })).toBeNull()

    mocks.page.props.permissions.manageAdmins = true
    mocks.page.url = '/admin/admins/2/edit'
    page.rerender(<ThemeProvider><AdminLayout><h1>Edit admin</h1></AdminLayout></ThemeProvider>)
    const link = within(navigation).getByRole('link', { name: 'Admin accounts' })
    expect(link.getAttribute('aria-current')).toBe('page')
    expect(link.getAttribute('href')).toBe('/admin/admins')
})

it('uses separate profile actions for identity and password settings', () => {
    render(<Profile profile={{ first_name: 'Fixture', last_name: 'Admin', email: 'admin@example.test' }}
        actions={{ save: '/admin/profile', password: '/admin/profile/password' }} />)
    expect((screen.getByLabelText('Email') as HTMLInputElement).value).toBe('admin@example.test')
    fireEvent.submit(screen.getByRole('form', { name: 'Account details' }))
    expect(mocks.patch).toHaveBeenCalledWith('/admin/profile')
    fireEvent.submit(screen.getByRole('form', { name: 'Change password' }))
    expect(mocks.put).toHaveBeenCalledWith('/admin/profile/password', expect.anything())
})

it('prevents self-removal in the edit form and displays an explicit access error', () => {
    const account = { id: 1, first_name: 'Fixture', last_name: 'Admin', email: 'admin@example.test', is_super_user: true }
    const page = render(<EditAdmin account={account} actions={{ save: '/admin/admins/1', delete: null }} />)
    expect((screen.getByRole('checkbox', { name: 'Super user' }) as HTMLInputElement).disabled).toBe(true)
    expect(screen.queryByRole('button', { name: 'Remove admin' })).toBeNull()
    expect(screen.queryByLabelText('New password (optional)')).toBeNull()
    page.rerender(<ErrorPage status={403} />)
    expect(screen.getByRole('heading', { name: 'Access denied' })).toBeTruthy()
})

it('renders the server-filtered menu tree and opens external items safely', () => {
    mocks.page.props.menu = [{
        id: 1, title: 'Reports', href: null, newTab: false, active: false,
        children: [{ id: 2, title: 'Current report', href: 'https://example.test/report', newTab: true, active: true, children: [] }],
    }]
    const page = render(<ThemeProvider><AdminLayout><h1>Dashboard</h1></AdminLayout></ThemeProvider>)
    const navigation = screen.getByRole('navigation', { name: 'Admin navigation' })
    expect(within(navigation).getByText('Reports')).toBeTruthy()
    const report = within(navigation).getByRole('link', { name: 'Current report' })
    expect(report.getAttribute('aria-current')).toBe('page')
    expect(report.getAttribute('rel')).toBe('noopener noreferrer')
    expect(within(navigation).queryByRole('link', { name: 'Menu settings' })).toBeNull()
    mocks.page.props.permissions.manageMenu = true
    page.rerender(<ThemeProvider><AdminLayout><h1>Dashboard</h1></AdminLayout></ThemeProvider>)
    expect(within(navigation).getByRole('link', { name: 'Menu settings' }).getAttribute('href')).toBe('/admin/menu')
})

it('reorders siblings and prevents choosing descendants as parents in the editor', () => {
    const attributes = {
        icon: null, link_type: 'none', target: null, parameters: null, permission: null, target_window: '_self', is_active: true,
    }
    const items = [
        { ...attributes, id: 1, parent_id: null, key: 'parent', title: 'Parent' },
        { ...attributes, id: 2, parent_id: 1, key: 'child', title: 'Child' },
        { ...attributes, id: 3, parent_id: null, key: 'other', title: 'Other' },
    ]
    render(<MenuSettings items={items} linkTypes={[{ value: 'none', label: 'No link' }]}
        actions={{ store: '/admin/menu', reorder: '/admin/menu/reorder', import: '/admin/menu/import', export: '/admin/menu/export' }} />)
    fireEvent.click(screen.getByRole('button', { name: 'Move Other up' }))
    expect(mocks.patch).toHaveBeenCalledWith('/admin/menu/reorder', { id: 3, parent_id: null, position: 0 }, expect.anything())

    fireEvent.click(screen.getByRole('button', { name: 'Parent', exact: true }))
    const parent = screen.getByRole('combobox', { name: 'Parent' })
    fireEvent.keyDown(parent, { key: 'Enter' })
    const options = screen.getByRole('listbox')
    expect(within(options).queryByRole('option', { name: /Child/ })).toBeNull()
    expect(within(options).getByRole('option', { name: 'Other' })).toBeTruthy()
    fireEvent.keyDown(options, { key: 'Escape' })
    expect(screen.queryByRole('button', { name: 'Remove item' })).toBeNull()
    expect((screen.getByRole('button', { name: 'Import menu' }) as HTMLButtonElement).disabled).toBe(true)
})

it('renders the same generated content in the selected template and uses the permitted menu for its breadcrumb', () => {
    mocks.page.props.template = 'shadcn-admin'
    mocks.page.url = '/admin/article'
    mocks.page.props.menu = [{ id: 1, title: 'Article', href: '/admin/article', newTab: false, active: true, children: [] }]
    const view = render(<ThemeProvider><AdminLayout><h1>Generated resource</h1></AdminLayout></ThemeProvider>)
    expect(view.container.querySelector('[data-lqa-layout="shadcn-admin"]')).toBeTruthy()
    expect(screen.getByRole('heading', { name: 'Generated resource' })).toBeTruthy()
    expect(within(screen.getByRole('navigation', { name: 'Breadcrumb' })).getByText('Article')).toBeTruthy()
    expect(screen.queryByRole('link', { name: 'Admin accounts' })).toBeNull()
    mocks.page.props.permissions.manageAdmins = true
    view.rerender(<ThemeProvider><AdminLayout><h1>Generated resource</h1></AdminLayout></ThemeProvider>)
    expect(screen.getByRole('link', { name: 'Admin accounts' })).toBeTruthy()
})
