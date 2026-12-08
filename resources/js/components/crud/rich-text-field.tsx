import { Markdown } from '@tiptap/markdown'
import { EditorContent, useEditor } from '@tiptap/react'
import StarterKit from '@tiptap/starter-kit'
import { useEffect } from 'react'
import { button } from '@lqa/components/account-fields'
import { control } from './types'

const extensions = [StarterKit.configure({ link: false }), Markdown]

export function RichTextField({ id, value, invalid, describedBy, onChange }: {
    id: string; value: string; invalid: boolean; describedBy?: string; onChange: (value: string) => void
}) {
    const editor = useEditor({
        extensions,
        content: value,
        contentType: 'markdown',
        immediatelyRender: false,
        onUpdate: ({ editor }) => onChange(editor.isEmpty ? '' : editor.getMarkdown()),
    })

    useEffect(() => {
        if (editor && value !== (editor.isEmpty ? '' : editor.getMarkdown())) {
            editor.commands.setContent(value, { contentType: 'markdown', emitUpdate: false })
        }
    }, [editor, value])

    useEffect(() => {
        editor?.setOptions({ editorProps: { attributes: {
            id, role: 'textbox', 'aria-multiline': 'true', 'aria-labelledby': id + '-label',
            'aria-invalid': String(invalid), 'aria-describedby': describedBy ?? '',
            class: control + ' min-h-28 [&_ol]:list-decimal [&_ul]:list-disc [&_li]:ml-5',
        } } })
    }, [editor, id, invalid, describedBy])

    return <div className="grid gap-2">
        <div className="flex flex-wrap gap-1">
            <button type="button" className={button} onClick={() => editor?.chain().focus().toggleBold().run()}>Bold</button>
            <button type="button" className={button} onClick={() => editor?.chain().focus().toggleItalic().run()}>Italic</button>
            <button type="button" className={button} onClick={() => editor?.chain().focus().toggleBulletList().run()}>Bullet list</button>
        </div>
        <EditorContent editor={editor} />
    </div>
}
