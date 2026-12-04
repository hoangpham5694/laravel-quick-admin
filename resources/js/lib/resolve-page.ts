import type { ComponentType } from 'react'

const pages = import.meta.glob<{ default: ComponentType }>('../pages/**/*.tsx')

export async function resolvePage(name: string): Promise<ComponentType> {
    const load = pages[`../pages/${name}.tsx`]
    if (!load) throw new Error(`Unknown LQA page "${name}"`)

    return (await load()).default
}
