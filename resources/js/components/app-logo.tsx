import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';

/** M3een's mark, or on an academy's host the academy's logo (white-label). */
export default function AppLogo() {
    const { name, brand } = usePage().props;

    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center overflow-hidden rounded-md bg-white">
                {brand?.logoUrl ? (
                    <img
                        src={brand.logoUrl}
                        alt=""
                        className="size-8 object-contain"
                    />
                ) : brand ? (
                    <span className="flex size-8 items-center justify-center bg-[var(--brand-primary)] font-bold text-[var(--brand-primary-foreground)]">
                        {brand.name.trim().charAt(0)}
                    </span>
                ) : (
                    <AppLogoIcon className="size-8" />
                )}
            </div>
            <div className="ms-1 grid flex-1 text-start text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
            </div>
        </>
    );
}
