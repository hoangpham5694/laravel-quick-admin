import { createContext, useContext, useLayoutEffect, useState, type ReactNode } from 'react'

const key = 'lqa.theme'
const themes = ['light', 'dark', 'system'] as const
type Theme = typeof themes[number]

function storedTheme(): Theme {
    try {
        const saved = localStorage.getItem(key)
        return themes.find((theme) => theme === saved) ?? 'system'
    } catch {
        return 'system'
    }
}

const ThemeContext = createContext<{ theme: Theme; setTheme: (theme: Theme) => void } | null>(null)

export function ThemeProvider({ children }: { children: ReactNode }) {
    const [theme, setTheme] = useState(storedTheme)

    useLayoutEffect(() => {
        const system = window.matchMedia('(prefers-color-scheme: dark)')
        const apply = () => {
            const dark = theme === 'dark' || (theme === 'system' && system.matches)
            document.documentElement.classList.toggle('dark', dark)
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light'
        }

        apply()
        system.addEventListener('change', apply)
        try {
            localStorage.setItem(key, theme)
        } catch {
            // The current page still uses the selected theme if storage is unavailable.
        }
        return () => system.removeEventListener('change', apply)
    }, [theme])

    return <ThemeContext.Provider value={{ theme, setTheme }}>{children}</ThemeContext.Provider>
}

export function useTheme() {
    const context = useContext(ThemeContext)
    if (!context) throw new Error('ThemeProvider is required.')
    return context
}

export function ThemeSelect() {
    const { theme, setTheme } = useTheme()

    return (
        <select
            aria-label="Color theme"
            className="rounded-md border border-border bg-card px-2 py-1.5 text-xs font-medium text-foreground focus-visible:outline-2 focus-visible:outline-ring"
            value={theme}
            onChange={(event) => {
                const next = themes.find((item) => item === event.target.value)
                if (next) setTheme(next)
            }}
        >
            <option value="system">System</option>
            <option value="light">Light</option>
            <option value="dark">Dark</option>
        </select>
    )
}
