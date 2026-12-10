export default function ApplicationLogo({ className = '', priority = false, ...props }) {
    const esDecorativo = props['aria-hidden'] === true || props['aria-hidden'] === 'true';

    return (
        <picture className="inline-flex shrink-0">
            <source srcSet="/images/insigniaCSS.webp" type="image/webp" />
            <img
                {...props}
                {...(priority ? { fetchpriority: 'high' } : {})}
                width={153}
                height={200}
                decoding="async"
                className={`object-contain w-auto ${className}`}
                src="/images/insigniaCSS.png"
                alt={esDecorativo ? '' : 'Insignia Colegio San Sebastián'}
            />
        </picture>
    );
}
