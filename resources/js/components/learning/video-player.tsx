import { Maximize2, Minimize2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTrans } from '@/lib/i18n';

/** Spots the watermark moves between, as percentages of the player. */
const SPOTS = [
    { top: 8, left: 6 },
    { top: 12, left: 58 },
    { top: 44, left: 30 },
    { top: 70, left: 8 },
    { top: 74, left: 54 },
    { top: 30, left: 70 },
];

/**
 * A lesson video. With a watermark, the student's name and e-mail move
 * over the picture every few seconds, so a screen recording shows who made
 * it. The player's own full screen would hide the watermark, so it is
 * turned off and this component's full screen (which keeps it) is offered.
 */
export function VideoPlayer({
    src,
    title,
    watermark,
}: {
    src: string;
    title: string;
    watermark?: string | null;
}) {
    const { t } = useTrans();
    const box = useRef<HTMLDivElement>(null);
    const [spot, setSpot] = useState(0);
    const [full, setFull] = useState(false);

    useEffect(() => {
        if (!watermark) {
            return;
        }

        const timer = window.setInterval(
            () =>
                setSpot(
                    (s) =>
                        (s +
                            1 +
                            Math.floor(Math.random() * (SPOTS.length - 1))) %
                        SPOTS.length,
                ),
            7000,
        );

        return () => window.clearInterval(timer);
    }, [watermark]);

    useEffect(() => {
        const onChange = () =>
            setFull(document.fullscreenElement === box.current);
        document.addEventListener('fullscreenchange', onChange);

        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    const toggleFull = () => {
        if (document.fullscreenElement) {
            void document.exitFullscreen();
        } else {
            void box.current?.requestFullscreen?.();
        }
    };

    return (
        <div className="grid gap-2">
            <div
                ref={box}
                className="relative aspect-video overflow-hidden rounded-xl bg-black"
            >
                <iframe
                    src={src}
                    title={title}
                    className="absolute inset-0 size-full border-0"
                    allow={
                        watermark
                            ? 'accelerometer; gyroscope; encrypted-media'
                            : 'accelerometer; gyroscope; encrypted-media; picture-in-picture; fullscreen'
                    }
                    allowFullScreen={!watermark}
                    referrerPolicy="strict-origin-when-cross-origin"
                />
                {watermark && (
                    <span
                        aria-hidden
                        data-test="video-watermark"
                        dir="ltr"
                        className="pointer-events-none absolute max-w-[60%] truncate rounded px-2 py-1 text-xs font-medium text-white/60 transition-all duration-1000 select-none sm:text-sm"
                        style={{
                            top: `${SPOTS[spot].top}%`,
                            left: `${SPOTS[spot].left}%`,
                            textShadow: '0 1px 2px rgb(0 0 0 / 0.6)',
                        }}
                    >
                        {watermark}
                    </span>
                )}
            </div>
            {watermark && (
                <div className="flex justify-end">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={toggleFull}
                    >
                        {full ? (
                            <Minimize2 className="size-4" />
                        ) : (
                            <Maximize2 className="size-4" />
                        )}
                        {full ? t('Exit full screen') : t('Full screen')}
                    </Button>
                </div>
            )}
        </div>
    );
}
