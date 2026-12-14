import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

/**
 * A link typed by the academy: a path on its own site (Inertia visit) or an
 * https link (new tab). The server accepts nothing else.
 */
export function SectionLink({
    href,
    className,
    children,
}: {
    href: string;
    className?: string;
    children: ReactNode;
}) {
    return href.startsWith('https://') ? (
        <a
            href={href}
            className={className}
            rel="noopener noreferrer"
            target="_blank"
        >
            {children}
        </a>
    ) : (
        <Link href={href} className={className}>
            {children}
        </Link>
    );
}

/** Text the academy typed: paragraphs split on blank lines, line breaks kept. */
export function Paragraphs({
    text,
    className,
}: {
    text?: string | null;
    className?: string;
}) {
    if (!text) {
        return null;
    }

    return (
        <>
            {text.split(/\n{2,}/).map((p, i) => (
                <p key={i} className={`whitespace-pre-line ${className ?? ''}`}>
                    {p}
                </p>
            ))}
        </>
    );
}
