import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

type Tracking = { ga: string | null; pixel: string | null } | null;

type Win = Window & {
    dataLayer?: unknown[];
    gtag?: (...args: unknown[]) => void;
    fbq?: ((...args: unknown[]) => void) & { queue?: unknown[] };
    m3eenTracking?: string;
};

const GA = /^G-[A-Z0-9]{4,16}$/;
const PIXEL = /^[0-9]{6,20}$/;

function addScript(src: string) {
    const s = document.createElement('script');
    s.async = true;
    s.src = src;
    document.head.appendChild(s);
}

/**
 * The academy's own Google Analytics and Meta Pixel, on its public site
 * only (never on lesson, exam or management pages). The ids come from the
 * server already checked, and are checked again here before use.
 */
export function SiteTracking() {
    const tracking = (usePage().props as { tracking?: Tracking }).tracking;
    const ga = tracking?.ga && GA.test(tracking.ga) ? tracking.ga : null;
    const pixel =
        tracking?.pixel && PIXEL.test(tracking.pixel) ? tracking.pixel : null;

    useEffect(() => {
        const w = window as Win;
        const key = `${ga ?? ''}|${pixel ?? ''}`;

        if (key === '|' || w.m3eenTracking === key) {
            return;
        }

        w.m3eenTracking = key;

        if (ga) {
            w.dataLayer = w.dataLayer || [];
            w.gtag = function gtag() {
                // eslint-disable-next-line prefer-rest-params
                w.dataLayer!.push(arguments);
            };
            w.gtag('js', new Date());
            w.gtag('config', ga);
            addScript(
                `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(ga)}`,
            );
        }

        if (pixel) {
            const queue: unknown[] = [];
            const fbq = Object.assign(
                (...args: unknown[]) => {
                    queue.push(args);
                },
                { queue },
            );
            w.fbq = fbq;
            w.fbq('init', pixel);
            w.fbq('track', 'PageView');
            addScript('https://connect.facebook.net/en_US/fbevents.js');
        }
    }, [ga, pixel]);

    useEffect(() => {
        if (!ga && !pixel) {
            return;
        }

        let first = true;

        return router.on('navigate', () => {
            // The first page view is sent when the scripts load.
            if (first) {
                first = false;

                return;
            }

            const w = window as Win;

            if (ga) {
                w.gtag?.('event', 'page_view', {
                    page_location: window.location.href,
                });
            }

            if (pixel) {
                w.fbq?.('track', 'PageView');
            }
        });
    }, [ga, pixel]);

    return null;
}
