/** The مَعين — M3een calligraphy mark. */
export default function AppLogoIcon({ className }: { className?: string }) {
    return (
        <img
            src="/images/m3een-logo.png"
            alt="مَعين — M3een"
            className={['object-contain', className].filter(Boolean).join(' ')}
        />
    );
}
