import { Upload } from 'lucide-react';
import { useState } from 'react';
import { useTrans } from '@/lib/i18n';

/**
 * A file field whose button and "no file" text follow the page language.
 * The browser's own file input always speaks the browser's language, so a
 * student with an English phone saw "Choose File" on an Arabic page.
 */
export function FilePicker({
    id,
    name,
    accept,
    required,
}: {
    id: string;
    name: string;
    accept?: string;
    required?: boolean;
}) {
    const { t } = useTrans();
    const [fileName, setFileName] = useState<string | null>(null);

    return (
        <div className="relative flex min-w-0 items-center gap-3">
            <label
                htmlFor={id}
                className="flex shrink-0 cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm hover:bg-muted/50 has-[+input:focus-visible]:ring-2"
            >
                <Upload className="size-4" />
                {fileName ? t('Replace the file') : t('Choose a file')}
            </label>
            <input
                id={id}
                name={name}
                type="file"
                accept={accept}
                required={required}
                data-test="file-picker"
                className="absolute inset-0 -z-10 opacity-0"
                onChange={(e) => setFileName(e.target.files?.[0]?.name ?? null)}
            />
            <span
                className="min-w-0 truncate text-sm text-muted-foreground"
                dir="auto"
            >
                {fileName ?? t('No file chosen')}
            </span>
        </div>
    );
}
