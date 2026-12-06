import { useEffect, useState, type SelectHTMLAttributes } from 'react'

type Props = Omit<SelectHTMLAttributes<HTMLSelectElement>, 'onChange'> & {
    url: string
    label: string
    value: string
    onChange: (value: string) => void
}

export function AsyncRelationSelect({ url, label, value, onChange, ...props }: Props) {
    const [search, setSearch] = useState('')
    const [page, setPage] = useState(1)
    const [values, setValues] = useState<string[]>([])
    const [more, setMore] = useState(false)
    const [loading, setLoading] = useState(true)
    const [failed, setFailed] = useState(false)

    useEffect(() => {
        const controller = new AbortController()
        const timer = window.setTimeout(async () => {
            try {
                const query = new URLSearchParams({ q: search, page: String(page) })
                const response = await fetch(url + '?' + query, {
                    headers: { Accept: 'application/json' }, signal: controller.signal,
                })
                if (!response.ok) throw new Error('Relation search failed.')
                const result = await response.json()
                if (!controller.signal.aborted) {
                    setValues(result.values)
                    setMore(result.more)
                    setFailed(false)
                }
            } catch {
                if (!controller.signal.aborted) setFailed(true)
            } finally {
                if (!controller.signal.aborted) setLoading(false)
            }
        }, 250)
        return () => { window.clearTimeout(timer); controller.abort() }
    }, [url, search, page])

    function navigate(next: number) {
        setLoading(true)
        setPage(next)
    }

    return (
        <div className="grid gap-2" aria-busy={loading}>
            <input type="search" aria-label={'Search ' + label} className={props.className}
                value={search} maxLength={100} onChange={(event) => {
                    setLoading(true)
                    setSearch(event.target.value)
                    setPage(1)
                }} />
            <select {...props} value={value} onChange={(event) => onChange(event.target.value)}>
                <option value="">Choose a value</option>
                {value && !values.includes(value) && <option value={value}>{value} (current)</option>}
                {values.map((option) => <option key={option} value={option}>{option}</option>)}
            </select>
            {failed && <p role="status">Could not load relation options.</p>}
            <div className="flex gap-2">
                <button type="button" disabled={loading || page === 1} onClick={() => navigate(page - 1)}>Previous options</button>
                <button type="button" disabled={loading || !more} onClick={() => navigate(page + 1)}>Next options</button>
            </div>
        </div>
    )
}

