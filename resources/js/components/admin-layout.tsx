import * as Dialog from '@radix-ui/react-dialog'
import * as Dropdown from '@radix-ui/react-dropdown-menu'
import { Link, useForm, usePage } from '@inertiajs/react'
import { Bell, ChevronsUpDown, ChevronRight, ExternalLink, Layers, LayoutDashboard, LogOut, Menu, PanelLeft, UserRound, Users, X } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { CommandPalette, type SearchSettings } from '@lqa/components/command-palette'
import { NotificationDropdown, type NotificationInbox } from '@lqa/components/notification-inbox'
import { ThemeSelect } from '@lqa/components/theme'

type SharedProps = {
    template?: 'default' | 'shadcn-admin'
    admin: { name: string }
    branding: { name: string }
    permissions?: { manageAdmins: boolean; manageMenu?: boolean }
    menu?: MenuNode[]
    notificationInbox?: NotificationInbox | null
    search?: SearchSettings | null
    links: { dashboard: string; logout: string; site: string; profile?: string | null; admins?: string | null; menu?: string | null }
}

const action = 'inline-flex h-9 items-center justify-center gap-2 rounded-md border border-border bg-card px-3 text-sm font-medium text-foreground shadow-xs transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring'

type Destination = {
    label: string
    href: string
    Icon: typeof LayoutDashboard
    active: boolean
}

type MenuNode = {
    id: number
    title: string
    href: string | null
    newTab: boolean
    active: boolean
    children: MenuNode[]
}

function MenuLinks({ nodes, collapsed, onNavigate }: {
    nodes: MenuNode[]; collapsed: boolean; onNavigate?: () => void
}) {
    if (!nodes.length) return null

    return (
        <ul className="grid gap-1">
            {nodes.map((item) => (
                <li key={item.id}>
                    {item.href ? (
                        <a href={item.href} aria-label={item.title} title={collapsed ? item.title : undefined}
                            aria-current={item.active ? 'page' : undefined} onClick={onNavigate}
                            target={item.newTab ? '_blank' : undefined} rel={item.newTab ? 'noopener noreferrer' : undefined}
                            className={`flex min-h-9 items-center rounded-md px-3 text-sm hover:bg-accent ${collapsed ? 'justify-center' : ''} ${item.active ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'}`}>
                            {collapsed ? item.title.charAt(0).toUpperCase() : item.title}
                        </a>
                    ) : <span className={`block px-3 py-1.5 text-xs font-medium text-muted-foreground ${collapsed ? 'sr-only' : ''}`}>{item.title}</span>}
                    <div className={collapsed ? '' : 'ms-3 border-s border-border ps-1'}>
                        <MenuLinks nodes={item.children} collapsed={collapsed} onNavigate={onNavigate} />
                    </div>
                </li>
            ))}
        </ul>
    )
}

function Navigation({ destinations, menu, site, collapsed = false, onNavigate }: {
    destinations: Destination[]; menu: MenuNode[]; site: string; collapsed?: boolean; onNavigate?: () => void
}) {
    const link = `flex min-h-9 items-center gap-2.5 rounded-md px-3 text-sm font-medium transition-colors hover:bg-accent hover:text-accent-foreground focus-visible:outline-2 focus-visible:outline-ring ${collapsed ? 'justify-center' : ''}`
    return (
        <nav aria-label="Admin navigation" className="grid gap-1">
            {destinations.map(({ label, href, Icon, active }) => (
                <Link key={label} href={href} aria-label={label} aria-current={active ? 'page' : undefined}
                    title={collapsed ? label : undefined} onClick={onNavigate}
                    className={`${link} ${active ? 'bg-accent text-accent-foreground' : 'text-muted-foreground'}`}>
                    <Icon size={17} aria-hidden="true" />
                    {!collapsed && label}
                </Link>
            ))}
            <MenuLinks nodes={menu} collapsed={collapsed} onNavigate={onNavigate} />
            <a href={site} aria-label="View site" title={collapsed ? 'View site' : undefined}
                className={`${link} text-muted-foreground`}>
                <ExternalLink size={17} aria-hidden="true" />
                {!collapsed && 'View site'}
            </a>
        </nav>
    )
}

export function AdminLayout({ children }: { children: ReactNode }) {
    const { props: { admin, branding, links, permissions, menu = [], notificationInbox, search, template }, url } = usePage<SharedProps>()
    const shadcn = template === 'shadcn-admin'
    const [collapsed, setCollapsed] = useState(false)
    const [drawer, setDrawer] = useState(false)
    const logout = useForm({})
    const path = url.split(/[?#]/)[0]
    const destinations: Destination[] = [
        { label: 'Dashboard', href: links.dashboard, Icon: LayoutDashboard, active: path === links.dashboard },
    ]
    if (links.profile) {
        destinations.push({ label: 'Profile', href: links.profile, Icon: UserRound, active: path === links.profile })
    }
    if (permissions?.manageAdmins && links.admins) {
        destinations.push({
            label: 'Admin accounts', href: links.admins, Icon: Users,
            active: path === links.admins || path.startsWith(links.admins + '/'),
        })
    }
    if (permissions?.manageMenu && links.menu) {
        destinations.push({ label: 'Menu settings', href: links.menu, Icon: Menu, active: path === links.menu })
    }
    const inboxActive = notificationInbox && path === notificationInbox.index
    function activeMenuTitle(nodes: MenuNode[]): string | undefined {
        for (const node of nodes) {
            const child = activeMenuTitle(node.children)
            if (child) return child
            if (node.active) return node.title
        }
    }
    const current = inboxActive ? 'Notifications' : destinations.find((destination) => destination.active)?.label
        ?? (shadcn ? activeMenuTitle(menu) : undefined) ?? 'Dashboard'

    const options = [
        ...destinations.map(({ label, href, Icon }) => ({ label, href, icon: <Icon size={16} aria-hidden="true" />, internal: true })),
        ...(notificationInbox ? [{ label: 'Notifications', href: notificationInbox.index, internal: true, icon: <Bell size={16} aria-hidden="true" /> }] : []),
        { label: 'View site', href: links.site, internal: false, icon: <ExternalLink size={16} aria-hidden="true" /> },
    ]

    const brand = (
        <span className="flex min-w-0 items-center gap-2.5">
            <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-primary text-primary-foreground">
                <Layers size={17} aria-hidden="true" />
            </span>
            <span className={`truncate text-sm font-semibold tracking-tight ${collapsed ? 'sr-only' : ''}`}>{branding.name}</span>
        </span>
    )

    return (
        <div className="flex min-h-dvh bg-background text-foreground" data-lqa-layout={shadcn ? 'shadcn-admin' : undefined}>
            <a href="#lqa-main" className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-md focus:bg-card focus:p-2">Skip to content</a>
            <aside id="lqa-sidebar" aria-label="Sidebar" data-collapsed={collapsed}
                className={`sticky top-0 hidden h-dvh shrink-0 overflow-y-auto border-r border-border bg-sidebar px-3 py-4 md:flex md:flex-col ${collapsed ? 'w-16' : shadcn ? 'w-64' : 'w-60'}`}>
                <div className={shadcn ? 'mb-5 rounded-lg border border-border bg-card p-2' : 'mb-7 px-1'}>{brand}</div>
                {shadcn && !collapsed && <p className="mb-2 px-3 text-xs font-medium text-muted-foreground">Navigation</p>}
                <Navigation destinations={destinations} menu={menu} site={links.site} collapsed={collapsed} />
            </aside>

            <div className="min-w-0 flex-1">
                <header className={`sticky top-0 z-10 flex items-center gap-2 border-b border-border bg-background px-3 sm:gap-3 sm:px-6 ${shadcn ? 'min-h-16' : 'min-h-14'}`}>
                    <button type="button" aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                        aria-expanded={!collapsed} aria-controls="lqa-sidebar" onClick={() => setCollapsed(!collapsed)}
                        className={`${action} hidden px-2.5 md:inline-flex`}><PanelLeft size={17} aria-hidden="true" /></button>

                    <Dialog.Root open={drawer} onOpenChange={setDrawer}>
                        <Dialog.Trigger asChild>
                            <button type="button" aria-label="Open navigation" className={`${action} px-2.5 md:hidden`}>
                                <Menu size={17} aria-hidden="true" />
                            </button>
                        </Dialog.Trigger>
                        <Dialog.Portal>
                            <Dialog.Overlay className="fixed inset-0 z-40 bg-black/40" />
                            <Dialog.Content className="fixed inset-y-0 left-0 z-50 w-[min(18rem,85vw)] overflow-y-auto border-r border-border bg-sidebar p-4 shadow-xl">
                                <div className="mb-6 flex items-center justify-between gap-2">
                                    <Dialog.Title className="text-sm font-semibold">{branding.name}</Dialog.Title>
                                    <Dialog.Close asChild>
                                        <button type="button" aria-label="Close navigation" className={`${action} px-2.5`}><X size={16} aria-hidden="true" /></button>
                                    </Dialog.Close>
                                </div>
                                <Dialog.Description className="sr-only">Navigate between the admin dashboard and the public site.</Dialog.Description>
                                <Navigation destinations={destinations} menu={menu} site={links.site} onNavigate={() => setDrawer(false)} />
                            </Dialog.Content>
                        </Dialog.Portal>
                    </Dialog.Root>

                    {shadcn && <span aria-hidden="true" className="hidden h-5 w-px bg-border sm:block" />}
                    <nav aria-label="Breadcrumb" className="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground sm:text-sm">
                        <span className="hidden sm:inline">Admin</span>
                        <ChevronRight size={13} className="hidden sm:block" aria-hidden="true" />
                        <span className="truncate font-medium text-foreground" aria-current="page">{current}</span>
                    </nav>

                    <div className="ml-auto flex items-center gap-1.5 sm:gap-2">
                        <CommandPalette destinations={options} search={search} shortcutDisabled={drawer} buttonClass={action} />
                        {notificationInbox && <NotificationDropdown inbox={notificationInbox} triggerClass={action + ' px-2.5'} />}
                        <ThemeSelect />
                        <Dropdown.Root>
                            <Dropdown.Trigger asChild>
                                <button type="button" className={`${action} min-w-0 px-2.5`} aria-label="Admin account">
                                    <span className="grid size-5 shrink-0 place-items-center rounded-full bg-accent text-[11px] font-semibold text-accent-foreground">{admin.name.trim().charAt(0).toUpperCase()}</span>
                                    <span className="hidden max-w-28 truncate lg:inline">{admin.name}</span>
                                    <ChevronsUpDown size={13} className="hidden lg:block" aria-hidden="true" />
                                </button>
                            </Dropdown.Trigger>
                            <Dropdown.Portal>
                                <Dropdown.Content align="end" sideOffset={6} className="z-40 min-w-44 rounded-md border border-border bg-card p-1.5 shadow-lg">
                                    <Dropdown.Label className="px-2 py-1.5 text-xs font-medium text-muted-foreground">{admin.name}</Dropdown.Label>
                                    <Dropdown.Separator className="my-1 h-px bg-border" />
                                    <Dropdown.Item disabled={logout.processing} onSelect={() => logout.post(links.logout)}
                                        className="flex cursor-default items-center gap-2 rounded px-2 py-1.5 text-sm outline-none data-highlighted:bg-accent data-disabled:opacity-50">
                                        <LogOut size={16} aria-hidden="true" /> Sign out
                                    </Dropdown.Item>
                                </Dropdown.Content>
                            </Dropdown.Portal>
                        </Dropdown.Root>
                    </div>
                </header>

                <main id="lqa-main" tabIndex={-1} className={`mx-auto px-4 py-8 outline-none sm:px-7 sm:py-10 ${shadcn ? 'max-w-screen-2xl' : 'max-w-6xl'}`}>
                    {children}
                </main>
            </div>
        </div>
    )
}
