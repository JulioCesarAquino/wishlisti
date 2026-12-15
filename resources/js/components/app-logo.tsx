import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

/**
 * The cake and the name, side by side, in Fraunces — the brand's lockup.
 * On dark backgrounds the stand and the name turn cream.
 */
export default function AppLogo({
    dark = false,
    className,
}: {
    dark?: boolean;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'flex items-center gap-2',
                dark ? 'text-[#F4F1EC]' : 'text-[#2A211D]',
                className,
            )}
        >
            <AppLogoIcon className="h-7 w-auto shrink-0" />
            <span className="font-display text-xl leading-none font-semibold tracking-tight">
                Wishlisti
            </span>
        </span>
    );
}
