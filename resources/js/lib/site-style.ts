import type { CSSProperties } from 'react';
import type { Site } from '@/types';

/**
 * Maps a storefront's palette and fonts onto the CSS custom properties
 * consumed by the site-* Tailwind utilities (see resources/css/app.css).
 * Apply this to an inline style on a wrapper element to theme a subtree.
 */
export function siteStyleVars(site: Site): CSSProperties {
    return {
        '--site-bg': site.palette.bg,
        '--site-surface': site.palette.surface,
        '--site-accent': site.palette.accent,
        '--site-accent-strong': site.palette['accent-strong'],
        '--site-on-accent': site.palette['on-accent'],
        '--site-text': site.palette.text,
        '--site-muted': site.palette.muted,
        '--site-cream': site.palette.cream,
        '--site-font-display': `'${site.fonts.display}', ui-serif, Georgia, Cambria, 'Times New Roman', serif`,
        '--site-font-body': `'${site.fonts.body}', ui-sans-serif, system-ui, sans-serif`,
        // Native form controls (date-picker icon, select chevrons,
        // scrollbars) follow the storefront's own scheme, not the admin
        // appearance toggle — dark palettes get the dark picker, light
        // palettes the light one.
        colorScheme: isDarkColor(site.palette.bg) ? 'dark' : 'light',
    } as CSSProperties;
}

/**
 * The auth pages are shared across storefronts, so besides the site-*
 * properties this also maps the site's palette onto the app's neutral color
 * tokens (background, foreground, primary, inputs...). The stock form
 * controls on the login/register cards then restyle themselves to match the
 * storefront the visitor came from, with no per-page edits.
 */
export function authSiteThemeVars(site: Site): CSSProperties {
    return {
        ...siteStyleVars(site),
        '--color-background': site.palette.bg,
        '--color-foreground': site.palette.text,
        '--color-muted-foreground': site.palette.muted,
        '--color-primary': site.palette.accent,
        '--color-primary-foreground': site.palette['on-accent'],
        '--color-border': hexToRgba(site.palette.muted, 0.4),
        '--color-input': hexToRgba(site.palette.muted, 0.4),
        '--color-ring': site.palette.accent,
    } as CSSProperties;
}

/**
 * Google Fonts stylesheet URL for one family, weights 400-900, spaces encoded.
 */
export function siteFontUrl(family: string): string {
    const encoded = family.trim().replace(/ /g, '+');

    return `https://fonts.googleapis.com/css2?family=${encoded}:wght@400;500;600;700;800;900&display=swap`;
}

/**
 * Converts a palette hex color (#rgb or #rrggbb) to an rgba() string, used
 * for per-dish background tints and glows derived from the site palette.
 */
export function hexToRgba(hex: string, alpha: number): string {
    const raw = hex.replace('#', '');
    const full =
        raw.length === 3
            ? raw
                  .split('')
                  .map((char) => char + char)
                  .join('')
            : raw;
    const value = Number.parseInt(full, 16);

    if (Number.isNaN(value)) {
        return hex;
    }

    const red = (value >> 16) & 255;
    const green = (value >> 8) & 255;
    const blue = value & 255;

    return `rgba(${red}, ${green}, ${blue}, ${alpha})`;
}

/**
 * Ref 1 change behavior: ~500ms cross-fade per dish switch on light sites,
 * a slower, more editorial 700ms on dark ones (Onyx).
 */
export const HERO_TINT_MS_LIGHT = 500;
export const HERO_TINT_MS_DARK = 700;

export type HeroTint = { wash: string; circle: string };

/**
 * Per-dish background tone, alternating between the site's accent and
 * accent-strong so colors visibly change per dish without per-dish colors
 * in the database. Dark storefronts get stronger tints to stay visible.
 */
export function heroTint(site: Site, index: number): HeroTint {
    const base =
        index % 2 === 1 ? site.palette['accent-strong'] : site.palette.accent;
    const dark = isDarkColor(site.palette.bg);

    return {
        wash: hexToRgba(base, dark ? 0.22 : 0.12),
        circle: hexToRgba(base, dark ? 0.4 : 0.18),
    };
}

/**
 * Whether a palette hex color reads as dark, used to calibrate tint
 * intensities (dark storefronts need stronger glows to stay visible).
 */
export function isDarkColor(hex: string): boolean {
    const raw = hex.replace('#', '');
    const full =
        raw.length === 3
            ? raw
                  .split('')
                  .map((char) => char + char)
                  .join('')
            : raw;
    const value = Number.parseInt(full, 16);

    if (Number.isNaN(value)) {
        return false;
    }

    const red = (value >> 16) & 255;
    const green = (value >> 8) & 255;
    const blue = value & 255;

    return (0.299 * red + 0.587 * green + 0.114 * blue) / 255 < 0.5;
}
