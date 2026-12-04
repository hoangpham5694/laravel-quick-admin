import { Head, useForm } from '@inertiajs/react'
import { AdminLayout } from '@lqa/components/admin-layout'
import { AccountField, panel, primary, type AdminAccount } from '@lqa/components/account-fields'

export default function Profile({ profile, actions }: {
    profile: Pick<AdminAccount, 'first_name' | 'last_name' | 'email'>
    actions: { save: string; password: string }
}) {
    const details = useForm({ first_name: profile.first_name, last_name: profile.last_name, email: profile.email })
    const password = useForm({ current_password: '', password: '', password_confirmation: '' })

    return (
        <div className="grid max-w-2xl gap-6">
            <Head title="Profile" />
            <h1 className="text-3xl font-semibold tracking-tight">Profile</h1>
            <form className={panel} aria-labelledby="profile-details"
                onSubmit={(event) => { event.preventDefault(); details.patch(actions.save) }}>
                <h2 id="profile-details" className="text-lg font-semibold">Account details</h2>
                <div className="grid gap-4 sm:grid-cols-2">
                    <AccountField id="first-name" label="First name" autoComplete="given-name" required maxLength={255}
                        value={details.data.first_name} error={details.errors.first_name}
                        onChange={(event) => details.setData('first_name', event.target.value)} />
                    <AccountField id="last-name" label="Last name" autoComplete="family-name" required maxLength={255}
                        value={details.data.last_name} error={details.errors.last_name}
                        onChange={(event) => details.setData('last_name', event.target.value)} />
                </div>
                <AccountField id="email" label="Email" type="email" autoComplete="email" required maxLength={255}
                    value={details.data.email} error={details.errors.email}
                    onChange={(event) => details.setData('email', event.target.value)} />
                <div className="flex flex-wrap items-center gap-3">
                    <button className={primary} disabled={details.processing}>Save details</button>
                    {details.recentlySuccessful && <p role="status" className="text-sm text-muted-foreground">Details saved.</p>}
                </div>
            </form>
            <form className={panel} aria-labelledby="profile-password" onSubmit={(event) => {
                event.preventDefault()
                password.put(actions.password, { onSuccess: () => password.reset() })
            }}>
                <h2 id="profile-password" className="text-lg font-semibold">Change password</h2>
                <AccountField id="current-password" label="Current password" type="password" autoComplete="current-password" required
                    value={password.data.current_password} error={password.errors.current_password}
                    onChange={(event) => password.setData('current_password', event.target.value)} />
                <AccountField id="password" label="New password" type="password" autoComplete="new-password" required minLength={12}
                    value={password.data.password} error={password.errors.password}
                    onChange={(event) => password.setData('password', event.target.value)} />
                <AccountField id="password-confirmation" label="Confirm new password" type="password" autoComplete="new-password" required
                    value={password.data.password_confirmation}
                    onChange={(event) => password.setData('password_confirmation', event.target.value)} />
                <div className="flex flex-wrap items-center gap-3">
                    <button className={primary} disabled={password.processing}>Update password</button>
                    {password.recentlySuccessful && <p role="status" className="text-sm text-muted-foreground">Password updated.</p>}
                </div>
            </form>
        </div>
    )
}

Profile.layout = AdminLayout
