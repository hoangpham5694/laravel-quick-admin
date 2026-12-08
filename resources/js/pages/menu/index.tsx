import { Head, router, useForm } from '@inertiajs/react'
import { useRef, useState } from 'react'
import { AccountField, button, panel, primary } from '@lqa/components/account-fields'
import { AdminLayout } from '@lqa/components/admin-layout'
import { UploadField } from '@lqa/components/crud/upload-field'
import { ConfirmDialog } from '@lqa/components/ui/confirm-dialog'
import { SelectField } from '@lqa/components/ui/select-field'
import { SortableMenuTree, treeRows, type TreeRow } from '@lqa/components/sortable-menu-tree'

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

const input = 'w-full rounded-md border border-border bg-background px-3 py-2 text-sm'

function MenuEditor({ item, rows, linkTypes, store, close }: {
    item: MenuItem | null; rows: TreeRow<MenuItem>[]; linkTypes: LinkType[]; store: string; close: () => void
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
    const [confirmRemoval, setConfirmRemoval] = useState(false)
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
                <div className="grid gap-1.5" data-invalid={Boolean(form.errors.parent_id) || undefined}>
                    <label htmlFor="menu-parent" className="text-sm font-medium">Parent</label>
                    <SelectField id="menu-parent" name="parent_id" value={String(form.data.parent_id ?? '')} placeholder="Top level"
                        required={false} invalid={Boolean(form.errors.parent_id)}
                        describedBy={form.errors.parent_id ? 'menu-parent-error' : undefined}
                        options={availableParents.map(({ item, level }) => ({
                            value: String(item.id), label: '— '.repeat(level) + item.title,
                        }))}
                        onChange={(value) => form.setData('parent_id', value === '' ? null : Number(value))} />
                    {form.errors.parent_id && <p id="menu-parent-error" role="alert" className="text-sm text-destructive">{form.errors.parent_id}</p>}
                </div>
                <div className="grid gap-1.5" data-invalid={Boolean(form.errors.link_type) || undefined}>
                    <label htmlFor="menu-link-type" className="text-sm font-medium">Link type</label>
                    <SelectField id="menu-link-type" name="link_type" value={form.data.link_type}
                        required invalid={Boolean(form.errors.link_type)} allowClear={false}
                        describedBy={form.errors.link_type ? 'menu-link-type-error' : undefined}
                        options={linkTypes} onChange={(value) => form.setData('link_type', value)} />
                    {form.errors.link_type && <p id="menu-link-type-error" role="alert" className="text-sm text-destructive">{form.errors.link_type}</p>}
                </div>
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
                    {item && !hasChildren && <ConfirmDialog
                        trigger={<button type="button" className={button + ' text-destructive'}
                            disabled={form.processing || deletion.processing}>Remove item</button>}
                        title="Remove this menu item?"
                        description={item.title + ' will be removed from navigation.'}
                        action="Remove menu item"
                        open={confirmRemoval}
                        onOpenChange={(open) => { setDeletionError(''); setConfirmRemoval(open) }}
                        busy={deletion.processing}
                        error={deletionError}
                        onConfirm={() => {
                            if (deletion.processing) return
                            setDeletionError('')
                            deletion.delete(url, {
                                preserveScroll: true,
                                onSuccess: close,
                                onError: (errors) => setDeletionError(errors.menu ?? 'Could not remove this item.'),
                            })
                        }}
                    />}
                </div>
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
    const [importFile, setImportFile] = useState<File | null>(null)
    const [reading, setReading] = useState(false)
    const fileRead = useRef(0)
    const rows = treeRows(items)
    const current = items.find((item) => item.id === selected) ?? null

    async function selectImport(next: File | null) {
        const read = ++fileRead.current
        setImportFile(next)
        file.setData('document', '')
        file.clearErrors('document')
        setReading(Boolean(next))
        if (!next) return

        try {
            const contents = await next.text()
            if (read === fileRead.current) file.setData('document', contents)
        } catch {
            if (read === fileRead.current) file.setError('document', 'Could not read this menu file.')
        } finally {
            if (read === fileRead.current) setReading(false)
        }
    }

    function move(id: number, parent: number | null, position: number) {
        setOrderError('')
        router.patch(actions.reorder, { id, parent_id: parent, position }, {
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
                    <SortableMenuTree items={items} disabled={reordering} onMove={move} renderItem={(item) => (
                        <button type="button" className={button} aria-pressed={item.id === selected}
                            onClick={() => setSelected(item.id)}>{item.title}</button>
                    )} />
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
                    if (reading || file.processing) return
                    file.post(actions.import, { onSuccess: () => {
                        setSelected(null)
                        setImportFile(null)
                        file.reset()
                    } })
                }}>
                    <div className="grid gap-1.5">
                        <label htmlFor="menu-import-file" className="text-sm font-medium">Menu JSON file</label>
                        <UploadField id="menu-import-file" accept={{ 'application/json': ['.json'] }} maxSize={1024 * 1024}
                            file={importFile} invalid={Boolean(file.errors.document)}
                            describedBy={file.errors.document ? 'menu-document-error' : undefined}
                            onChange={(next) => { if (!file.processing) void selectImport(next) }} />
                    </div>
                    <label className="grid gap-1.5 text-sm font-medium">
                        Menu JSON
                        <textarea rows={6} className={input + ' font-mono'} value={file.data.document} required disabled={reading || file.processing}
                            onChange={(event) => file.setData('document', event.target.value)} />
                    </label>
                    {file.errors.document && <p id="menu-document-error" role="alert" className="text-sm text-destructive">{file.errors.document}</p>}
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={file.data.confirm}
                            onChange={(event) => file.setData('confirm', event.target.checked)} />
                        Replace all existing menu items
                    </label>
                    {file.errors.confirm && <p role="alert" className="text-sm text-destructive">{file.errors.confirm}</p>}
                    <button className={primary + ' justify-self-start'} disabled={!file.data.confirm || reading || file.processing}>Import menu</button>
                </form>
            </section>
        </div>
    )
}

MenuSettings.layout = AdminLayout
