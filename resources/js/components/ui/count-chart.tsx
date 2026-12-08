import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { panel } from '@lqa/components/account-fields'

export function CountChart({ title, data }: { title: string; data: { label: string; count: number }[] }) {
    return (
        <figure className={panel}>
            <figcaption className="text-sm font-semibold">{title}</figcaption>
            {data.length ? <>
                <ul className="sr-only">{data.map(({ label, count }) => <li key={label}>{label}: {count}</li>)}</ul>
                <div className="h-52 min-w-0" aria-hidden="true">
                    <ResponsiveContainer width="100%" height="100%">
                        <BarChart data={data} accessibilityLayer={false}>
                            <CartesianGrid vertical={false} stroke="var(--border)" />
                            <XAxis dataKey="label" />
                            <YAxis allowDecimals={false} width={30} />
                            <Tooltip />
                            <Bar dataKey="count" name={title} fill="var(--primary)" radius={[4, 4, 0, 0]} />
                        </BarChart>
                    </ResponsiveContainer>
                </div>
            </> : <p className="text-sm text-muted-foreground">No data available.</p>}
        </figure>
    )
}
