import { useState } from 'react'
import { ConfirmDialog } from '@lqa/components/ui/confirm-dialog'
import { Head, Link, useForm, usePage } from '@inertiajs/react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { AccountField, button, panel, primary, type AdminAccount } from '@lqa/components/account-fields'

export default function EditAdmin({ account, actions }: {
    account: AdminAccount | null
    actions: { save: string; delete: string | null }
}) {
    const { admin, links } = usePage<{ admin: { id: number }; links: { admins: string } }>().props
    const editingSelf = admin.id === account?.id
    const form = useForm({
        first_name: account?.first_name ?? '',
        last_name: account?.last_name ?? '',
        email: account?.email ?? '',
        is_super_user: account?.is_super_user ?? false,
        password: '',
        password_confirmation: '',
    })
    const removal = useForm<Record<string, never>>({})
    const [confirmRemoval, setConfirmRemoval] = useState(false)
    const title = account ? 'Edit admin' : 'Add admin'

    return (
        <div className="grid max-w-2xl gap-5">
            <Head title={title} />
            <div>
                <Link href={links.admins} className="text-sm text-muted-foreground underline hover:text-foreground">Admin accounts</Link>
                <h1 className="mt-2 text-3xl font-semibold tracking-tight">{title}</h1>
            </div>
            <form className={panel} onSubmit={(event) => {
                event.preventDefault()
                const options = { onSuccess: () => form.reset('password', 'password_confirmation') }
                if (account) form.patch(actions.save, options)
                else form.post(actions.save, options)
            }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <AccountField id="first-name" label="First name" required maxLength={255}
                        value={form.data.first_name} error={form.errors.first_name}
                        onChange={(event) => form.setData('first_name', event.target.value)} />
                    <AccountField id="last-name" label="Last name" required maxLength={255}
                        value={form.data.last_name} error={form.errors.last_name}
                        onChange={(event) => form.setData('last_name', event.target.value)} />
                </div>
                <AccountField id="email" label="Email" type="email" autoComplete="off" required maxLength={255}
                    value={form.data.email} error={form.errors.email}
                    onChange={(event) => form.setData('email', event.target.value)} />
                <div className="grid gap-1.5">
                    <label className="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" disabled={editingSelf} checked={form.data.is_super_user}
                            onChange={(event) => form.setData('is_super_user', event.target.checked)} />
                        Super user
                    </label>
                    {editingSelf && <p className="text-sm text-muted-foreground">Manage your password from Profile.</p>}
                    {form.errors.is_super_user && <p role="alert" className="text-sm text-destructive">{form.errors.is_super_user}</p>}
                </div>
                {!editingSelf && (
                    <>
                        <AccountField id="password" label={account ? 'New password (optional)' : 'Password'}
                            type="password" autoComplete="new-password" required={!account} minLength={12}
                            value={form.data.password} error={form.errors.password}
                            onChange={(event) => form.setData('password', event.target.value)} />
                        <AccountField id="password-confirmation" label="Confirm password" type="password"
                            autoComplete="new-password" required={Boolean(form.data.password)}
                            value={form.data.password_confirmation}
                            onChange={(event) => form.setData('password_confirmation', event.target.value)} />
                    </>
                )}
                <div className="flex flex-wrap items-center gap-3">
                    <button className={primary} disabled={form.processing}>{account ? 'Save admin' : 'Create admin'}</button>
                    {form.recentlySuccessful && <p role="status" className="text-sm text-muted-foreground">Admin saved.</p>}
                </div>
            </form>
            {actions.delete && (
                <ConfirmDialog
                    trigger={<button type="button" className={button + ' justify-self-start text-destructive'}>Remove admin</button>}
                    title="Remove admin?"
                    description={account?.email + ' will lose access to the admin area.'}
                    action="Remove account"
                    open={confirmRemoval}
                    onOpenChange={setConfirmRemoval}
                    onConfirm={() => {
                        if (actions.delete && !removal.processing) {
                            removal.delete(actions.delete, { onSuccess: () => setConfirmRemoval(false) })
                        }
                    }}
                    busy={removal.processing}
                    error={Object.values(removal.errors).flat()[0]}
                />
            )}
        </div>
    )
}

EditAdmin.layout = AdminLayout
