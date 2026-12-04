import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import type { ComponentProps } from 'react'
import { NotificationDropdown, type NotificationEntry } from '@lqa/components/notification-inbox'
import Notifications from '@lqa/pages/notifications/index'

const mocks = vi.hoisted(() => ({ post: vi.fn(), patch: vi.fn(), unread: 2 }))

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: (props: ComponentProps<'a'>) => <a {...props} />,
    useForm: (data: object) => ({
        processing: false,
        post: (url: string) => mocks.post(url, data),
        patch: (url: string) => mocks.patch(url, data),
    }),
    usePage: () => ({
        props: { notificationInbox: { unread: mocks.unread, readAll: '/office/notifications/read-all' } },
    }),
}))

const notification: NotificationEntry = {
    id: 'entry',
    title: 'Review report',
    createdAt: '2026-12-04T10:00:00Z',
    readAt: null,
    read: '/office/notifications/entry/read',
    open: '/office/notifications/entry/open',
}

afterEach(() => {
    cleanup()
    vi.clearAllMocks()
    mocks.unread = 2
})

it('opens the recent list from the keyboard and follows an item through its scoped action', async () => {
    render(<NotificationDropdown triggerClass="" inbox={{
        unread: 1,
        recent: [notification],
        index: '/office/notifications',
        readAll: '/office/notifications/read-all',
    }} />)
    fireEvent.keyDown(screen.getByRole('button', { name: 'Notifications, 1 unread' }), { key: 'Enter' })
    const menu = await screen.findByRole('menu')
    const item = within(menu).getByRole('menuitem', { name: /Review report/ })
    expect(within(item).getByText('Unread')).toBeTruthy()
    expect(within(menu).getByText('View all notifications').getAttribute('href')).toBe('/office/notifications')
    fireEvent.click(item)
    expect(mocks.post).toHaveBeenCalledWith(notification.open, {})
})

it('keeps the current page for read actions and shows the read state after reload', () => {
    const pagination = { page: 2, lastPage: 2, previous: '/office/notifications', next: null }
    const rendered = render(<Notifications entries={[notification]} pagination={pagination} />)
    expect(screen.getByRole('link', { name: 'Previous' }).getAttribute('href')).toBe('/office/notifications')
    fireEvent.click(screen.getByRole('button', { name: 'Mark Review report as read' }))
    expect(mocks.patch).toHaveBeenCalledWith(notification.read, { page: 2 })
    fireEvent.click(screen.getByRole('button', { name: 'Mark all as read' }))
    expect(mocks.patch).toHaveBeenCalledWith('/office/notifications/read-all', { page: 2 })

    mocks.unread = 0
    rendered.rerender(<Notifications entries={[{ ...notification, readAt: '2026-12-04T10:01:00Z' }]} pagination={pagination} />)
    expect(screen.getByText('Read')).toBeTruthy()
    expect(screen.getByText('0 unread')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Mark Review report as read' })).toBeNull()
})

it('shows an empty inbox and disables the bulk action', () => {
    mocks.unread = 0
    render(<Notifications entries={[]} pagination={{ page: 1, lastPage: 1, previous: null, next: null }} />)
    expect(screen.getByText('No notifications yet.')).toBeTruthy()
    expect((screen.getByRole('button', { name: 'Mark all as read' }) as HTMLButtonElement).disabled).toBe(true)
})
