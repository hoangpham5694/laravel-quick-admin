import { useEffect, useState } from 'react'
import { useDropzone, type Accept } from 'react-dropzone'
import { button } from '@lqa/components/account-fields'

export function UploadField({ id, acceptPdf = false, accept, maxSize, file, existing = '', invalid, describedBy, onChange, removed = false, removable = false, onRemove }: {
    id: string
    acceptPdf?: boolean
    accept?: Accept
    maxSize?: number
    file: File | null
    existing?: string
    removed?: boolean
    removable?: boolean
    onRemove?: (remove: boolean) => void
    invalid: boolean
    describedBy?: string
    onChange: (file: File | null) => void
}) {
    const [preview, setPreview] = useState('')
    const { getRootProps, getInputProps, open, isDragActive, fileRejections } = useDropzone({
        accept: accept ?? {
            'image/jpeg': ['.jpg', '.jpeg'],
            'image/png': ['.png'],
            'image/webp': ['.webp'],
            ...(acceptPdf ? { 'application/pdf': ['.pdf'] } : {}),
        },
        maxSize,
        multiple: false,
        noClick: true,
        noKeyboard: true,
        onDropAccepted: ([next]) => onChange(next),
    })

    useEffect(() => {
        if (!file?.type.startsWith('image/')) {
            setPreview('')
            return
        }
        const url = URL.createObjectURL(file)
        setPreview(url)
        return () => URL.revokeObjectURL(url)
    }, [file])

    return (
        <div {...getRootProps({ className: 'grid gap-2 rounded-md border border-dashed border-border p-3' })}>
            <input {...getInputProps({ id, 'aria-invalid': invalid, 'aria-describedby': describedBy })} />
            <div className="flex flex-wrap items-center gap-2">
                <button type="button" className={button} onClick={open}>Choose file</button>
                <span className="break-all text-sm">{isDragActive ? 'Drop file here' : file?.name ?? (removed ? 'File will be removed' : existing || 'Drag a file here')}</span>
                {removable && existing && !file && <button type="button" className={button} onClick={() => onRemove?.(!removed)}>
                    {removed ? 'Keep existing file' : 'Remove existing file'}
                </button>}
                {file && <button type="button" className={button} onClick={() => onChange(null)}>Clear selection</button>}
            </div>
            {preview && <img src={preview} alt="Selected image preview" className="max-h-40 max-w-full rounded object-contain" />}
            {fileRejections.length > 0 && <p role="alert" className="text-sm text-destructive">
                {fileRejections[0].errors.map((error) => error.message).join(' ')}
            </p>}
        </div>
    )
}
