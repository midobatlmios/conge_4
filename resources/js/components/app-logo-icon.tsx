import { useAppName, useBrand } from '@/lib/brand';
import { cn } from '@/lib/utils';

/**
 * The company's logo, or a badge with its initials in the accent color when no
 * logo is uploaded (the product's first letter outside a company).
 */
export default function AppLogoIcon({ className }: { className?: string }) {
    const brand = useBrand();
    const appName = useAppName();

    if (brand.logo) {
        return <img src={brand.logo} alt={brand.name ? `Logo ${brand.name}` : 'Logo'} className={cn('object-contain', className)} />;
    }

    return (
        <span
            aria-hidden="true"
            className={cn('flex shrink-0 items-center justify-center rounded-lg font-bold text-white', className)}
            style={{ backgroundColor: brand.color }}
        >
            {brand.initials || appName.charAt(0)}
        </span>
    );
}
