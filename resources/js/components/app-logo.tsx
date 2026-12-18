import AppLogoIcon from '@/components/app-logo-icon';

/**
 * Brand-neutral wordmark. Deliberately not driven by config('app.name') so
 * no "Laravel" default can leak into the sidebar.
 *
 * The mark's box is explicit slate — near-black in light mode, near-white
 * in dark mode — so the plate-and-dome icon inside always has contrast on
 * both the white (light) and slate-900 (dark) sidebar.
 */
export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-8 items-center justify-center rounded-md bg-slate-900 dark:bg-slate-100">
                <AppLogoIcon className="size-5" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold text-slate-900 dark:text-slate-100">
                    Meal Prep
                </span>
                <span className="truncate text-xs text-slate-500 dark:text-slate-400">
                    Admin panel
                </span>
            </div>
        </>
    );
}
