/**
 * An embed lesson: a page from an allowed service (YouTube, Google Slides,
 * Forms, Canva, …) in a sandboxed frame. The server only ever sends an
 * address it built for one of those services.
 */
export function EmbedFrame({ src, title }: { src: string; title: string }) {
    return (
        <div className="relative aspect-video overflow-hidden rounded-xl border bg-muted">
            <iframe
                src={src}
                title={title}
                className="absolute inset-0 size-full border-0"
                sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox allow-presentation"
                allow="encrypted-media; fullscreen; picture-in-picture"
                allowFullScreen
                loading="lazy"
                referrerPolicy="strict-origin-when-cross-origin"
            />
        </div>
    );
}
