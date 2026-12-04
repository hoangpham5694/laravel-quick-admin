import { router } from '@inertiajs/react'
import { useEffect, useRef } from 'react'
import { Toaster, toast } from 'sonner'
import { useTheme } from '@lqa/components/theme'

export function FlashToasts({ initialFlash }: { initialFlash?: Record<string, unknown> }) {
    const { theme } = useTheme()
    const shown = useRef(new Set<string>())

    useEffect(() => {
        function show(flash: Record<string, unknown> | undefined) {
            const message = flash?.lqaToast
            if (typeof message !== 'object' || message === null
                || !('id' in message) || typeof message.id !== 'string'
                || !('message' in message) || typeof message.message !== 'string'
                || shown.current.has(message.id)) return

            shown.current.add(message.id)
            toast.success(message.message, { id: message.id })
        }

        show(initialFlash)
        return router.on('flash', (event) => show(event.detail.flash))
    }, [initialFlash])

    return <Toaster theme={theme} position="bottom-right" closeButton richColors />
}
