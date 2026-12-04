import { Head, router, useForm } from '@inertiajs/react'
import { useState } from 'react'
import { AccountField, button, panel, primary } from '@lqa/components/account-fields'
import { AdminLayout } from '@lqa/components/admin-layout'

type MenuItem = {
    id: number
    parent_id: number | null
    key: string
    title: string
    icon: string | null
    link_type: string
    target: string | null
    parameters: Record<string, string | number | boolean> | null
    permission: string | null
    target_window: string
    is_active: boolean
}
type LinkType = { value: string; label: string }
type Actions = { store: string; reorder: string; import: string; export: string }
type TreeRow = { item: MenuItem; level: number; position: number; count: number }

const input = 'w-full rounded-md border border-border bg-background px-3 py-2 text-sm'

function treeRows(items: MenuItem[]): TreeRow[] {
    const children = new Map<number | null, MenuItem[]>()
    for (const item of items) {
        const group = children.get(item.parent_id) ?? []
        group.push(item)
        children.set(item.parent_id, group)
    }
    function walk(parent: number | null, level: number): TreeRow[] {
        const siblings = children.get(parent) ?? []
        return siblings.flatMap((item, position) => [
            { item, position, level, count: siblings.length },
            ...walk(item.id, level + 1),
        ])
    }
    return walk(null, 0)
}

function MenuEditor({ item, rows, linkTypes, store, close }: {
    item: MenuItem | null; rows: TreeRow[]; linkTypes: LinkType[]; store: string; close: () => void
}) {
    const form = useForm({
        key: item?.key ?? '',
        title: item?.title ?? '',
        icon: item?.icon ?? '',
        parent_id: item?.parent_id ?? null,
        link_type: item?.link_type ?? 'none',
        target: item?.target ?? '',
        parameters: item?.parameters ? JSON.stringify(item.parameters) : '',
        permission: item?.permission ?? '',
        target_window: item?.target_window ?? '_self',
        is_active: item?.is_active ?? true,
    })
    const deletion = useForm({})
    const [deletionError, setDeletionError] = useState('')
    const currentIndex = item ? rows.findIndex((row) => row.item.id === item.id) : -1
    const current = rows[currentIndex]
    const hasChildren = Boolean(current && rows[currentIndex + 1]?.level > current.level)
    let afterSubtree = currentIndex + 1
    while (current && rows[afterSubtree]?.level > current.level) afterSubtree++
    const availableParents = current ? [...rows.slice(0, currentIndex), ...rows.slice(afterSubtree)] : rows
    const url = item ? store + '/' + item.id : store

    return (
        <section className={panel} aria-labelledby="menu-editor">
            <h2 id="menu-editor" className="text-lg font-semibold">{item ? 'Edit menu item' : 'Add menu item'}</h2>
            <form className="grid gap-4" onSubmit={(event) => {
                event.preventDefault()
                let parameters: unknown = null
                if (form.data.link_type === 'route' && form.data.parameters.trim() !== '') {
                    try {
                        parameters = JSON.parse(form.data.parameters)
                    } catch {
                        form.setError('parameters', 'Enter valid JSON for route parameters.')
                        return
                    }
                }
                form.transform((data) => ({
                    ...data,
                    target: data.link_type === 'none' ? null : data.target,
                    parameters,
                }))
                if (item) form.patch(url, { preserveScroll: true })
                else form.post(url, { preserveScroll: true, onSuccess: () => form.reset() })
            }}>
                <AccountField id="menu-title" label="Title" required maxLength={255} value={form.data.title}
                    error={form.errors.title} onChange={(event) => form.setData('title', event.target.value)} />
                <AccountField id="menu-key" label="Key" required maxLength={255} value={form.data.key}
                    error={form.errors.key} onChange={(event) => form.setData('key', event.target.value)} />
                <label className="grid gap-1.5 text-sm font-medium">
                    Parent
                    <select className={input} value={form.data.parent_id ?? ''} onChange={(event) =>
                        form.setData('parent_id', event.target.value === '' ? null : Number(event.target.value))}>
                        <option value="">Top level</option>
                        {availableParents.map(({ item, level }) => (
                            <option key={item.id} value={item.id}>{'— '.repeat(level)}{item.title}</option>
                        ))}
                    </select>
                </label>
                {form.errors.parent_id && <p role="alert" className="text-sm text-destructive">{form.errors.parent_id}</p>}
                <label className="grid gap-1.5 text-sm font-medium">
                    Link type
                    <select className={input} value={form.data.link_type} onChange={(event) => form.setData('link_type', event.target.value)}>
                        {linkTypes.map((type) => <option key={type.value} value={type.value}>{type.label}</option>)}
                    </select>
                </label>
                {form.errors.link_type && <p role="alert" className="text-sm text-destructive">{form.errors.link_type}</p>}
                {form.data.link_type !== 'none' && <AccountField id="menu-target" label="Destination" required maxLength={255}
                    value={form.data.target} error={form.errors.target}
                    onChange={(event) => form.setData('target', event.target.value)} />}
                {form.data.link_type === 'route' && <AccountField id="menu-parameters" label="Route parameters (JSON)"
                    value={form.data.parameters} error={form.errors.parameters}
                    onChange={(event) => form.setData('parameters', event.target.value)} />}
                <AccountField id="menu-icon" label="Icon identifier" maxLength={255} value={form.data.icon}
                    error={form.errors.icon} onChange={(event) => form.setData('icon', event.target.value)} />
                <AccountField id="menu-permission" label="Required ability" maxLength={255} value={form.data.permission}
                    error={form.errors.permission} onChange={(event) => form.setData('permission', event.target.value)} />
                <label className="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" checked={form.data.is_active}
                        onChange={(event) => form.setData('is_active', event.target.checked)} />
                    Show in navigation
                </label>
                {form.data.link_type !== 'none' && <label className="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" checked={form.data.target_window === '_blank'}
                        onChange={(event) => form.setData('target_window', event.target.checked ? '_blank' : '_self')} />
                    Open in a new tab
                </label>}
                <div className="flex flex-wrap gap-2">
                    <button className={primary} disabled={form.processing || deletion.processing}>{item ? 'Save item' : 'Add item'}</button>
                    {item && <button type="button" className={button} onClick={close}>Cancel edit</button>}
                    {item && !hasChildren && <button type="button" className={button + ' text-destructive'}
                        disabled={form.processing || deletion.processing} onClick={() => {
                            if (window.confirm('Remove this menu item?')) {
                                setDeletionError('')
                                deletion.delete(url, {
                                    preserveScroll: true,
                                    onSuccess: close,
                                    onError: (errors) => setDeletionError(errors.menu ?? 'Could not remove this item.'),
                                })
                            }
                        }}>Remove item</button>}
                </div>
                {deletionError && <p role="alert" className="text-sm text-destructive">{deletionError}</p>}
            </form>
        </section>
    )
}

export default function MenuSettings({ items, actions, linkTypes }: {
    items: MenuItem[]; actions: Actions; linkTypes: LinkType[]
}) {
    const [selected, setSelected] = useState<number | null>(null)
    const [reordering, setReordering] = useState(false)
    const [orderError, setOrderError] = useState('')
    const file = useForm({ document: '', confirm: false })
    const rows = treeRows(items)
    const current = items.find((item) => item.id === selected) ?? null

    function move(row: TreeRow, position: number) {
        setOrderError('')
        router.patch(actions.reorder, { id: row.item.id, parent_id: row.item.parent_id, position }, {
            preserveScroll: true,
            onStart: () => setReordering(true),
            onFinish: () => setReordering(false),
            onError: (errors) => setOrderError(errors.position ?? errors.parent_id ?? 'Could not move this item.'),
        })
    }

    return (
        <div className="grid gap-6">
            <Head title="Menu settings" />
            <h1 className="text-3xl font-semibold tracking-tight">Menu settings</h1>
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <section className={panel} aria-labelledby="menu-tree">
                    <h2 id="menu-tree" className="text-lg font-semibold">Menu items</h2>
                    {orderError && <p role="alert" className="text-sm text-destructive">{orderError}</p>}
                    {rows.length === 0 && <p className="text-sm text-muted-foreground">No menu items yet.</p>}
                    <ul className="grid gap-1">
                        {rows.map((row) => (
                            <li key={row.item.id} style={{ paddingInlineStart: Math.min(row.level, 8) * 12 }}
                                className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-1 py-2 last:border-0">
                                <button type="button" className={button} aria-pressed={row.item.id === selected}
                                    onClick={() => setSelected(row.item.id)}>{row.item.title}</button>
                                <div className="flex gap-1">
                                    <button type="button" className={button} aria-label={'Move ' + row.item.title + ' up'}
                                        disabled={reordering || row.position === 0} onClick={() => move(row, row.position - 1)}>↑</button>
                                    <button type="button" className={button} aria-label={'Move ' + row.item.title + ' down'}
                                        disabled={reordering || row.position + 1 === row.count} onClick={() => move(row, row.position + 1)}>↓</button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
                <MenuEditor key={current?.id ?? 'new'} item={current} rows={rows} store={actions.store} linkTypes={linkTypes}
                    close={() => setSelected(null)} />
            </div>
            <section className={panel} aria-labelledby="menu-transfer">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="menu-transfer" className="text-lg font-semibold">Import or export menu</h2>
                    <a className={button} href={actions.export} download>Download JSON</a>
                </div>
                <form className="grid gap-3" onSubmit={(event) => {
                    event.preventDefault()
                    file.post(actions.import, { onSuccess: () => { setSelected(null); file.reset() } })
                }}>
                    <label className="grid gap-1.5 text-sm font-medium">
                        Menu JSON
                        <textarea rows={6} className={input + ' font-mono'} value={file.data.document} required
                            onChange={(event) => file.setData('document', event.target.value)} />
                    </label>
                    {file.errors.document && <p role="alert" className="text-sm text-destructive">{file.errors.document}</p>}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={file.data.confirm}
                            onChange={(event) => file.setData('confirm', event.target.checked)} />
                        Replace all existing menu items
                    </label>
                    {file.errors.confirm && <p role="alert" className="text-sm text-destructive">{file.errors.confirm}</p>}
                    <button className={primary + ' justify-self-start'} disabled={!file.data.confirm || file.processing}>Import menu</button>
                </form>
            </section>
        </div>
    )
}

MenuSettings.layout = AdminLayout
