import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import type { SiteDish } from '@/types';

type DishImageProps = {
    dish: Pick<SiteDish, 'name' | 'image_path'>;
    /**
     * Crop shape. `circle` (default) is the uniform dish treatment used
     * everywhere — thumbnails, cards, carousel; `square` keeps a 12px
     * radius for content slots, and `panel` is Onyx's deliberate editorial
     * hero panel (large rounded-3xl photograph).
     */
    shape?: 'circle' | 'square' | 'panel';
    /** Classes for the cropping wrapper (size / aspect / rings). */
    className?: string;
    /**
     * Above-the-fold images (the hero plate) load eagerly; everything else
     * is lazy with a soft placeholder.
     */
    eager?: boolean;
};

const SHAPE_CLASS: Record<NonNullable<DishImageProps['shape']>, string> = {
    circle: 'rounded-full',
    square: 'rounded-xl',
    panel: 'rounded-3xl',
};

/**
 * Dish photo with a soft placeholder while loading and a graceful gradient
 * fallback (dish initial) when there is no photo or the photo fails. The
 * placeholder and fallback always share the exact shape of the real image,
 * so every dish imagery slot looks identical before and after load.
 */
export default function DishImage({
    dish,
    className,
    shape = 'circle',
    eager = false,
}: DishImageProps) {
    const imageRef = useRef<HTMLImageElement>(null);
    const [status, setStatus] = useState<'loading' | 'loaded' | 'failed'>(
        dish.image_path ? 'loading' : 'failed',
    );

    // Images served from cache can finish (or fail) before React attaches
    // onLoad/onError, so settle the state from the element itself.
    useEffect(() => {
        const image = imageRef.current;

        if (image?.complete) {
            setStatus(image.naturalWidth > 0 ? 'loaded' : 'failed');
        }
    }, []);

    const showFallback = status === 'failed';

    return (
        <div
            className={cn(
                'relative overflow-hidden',
                SHAPE_CLASS[shape],
                className,
            )}
        >
            {/* Soft placeholder / fallback: gradient plate with the initial. */}
            <div
                aria-hidden="true"
                className="absolute inset-0 flex items-center justify-center bg-gradient-to-br from-site-accent/15 via-site-cream to-site-accent/30"
            >
                {!showFallback ? (
                    <span className="size-4 animate-pulse rounded-full bg-site-accent/20" />
                ) : (
                    <span className="font-site-display text-3xl font-bold text-site-accent/70">
                        {dish.name.charAt(0)}
                    </span>
                )}
            </div>

            {dish.image_path && !showFallback && (
                <img
                    ref={imageRef}
                    src={dish.image_path}
                    alt={dish.name}
                    width={640}
                    height={640}
                    loading={eager ? 'eager' : 'lazy'}
                    decoding="async"
                    fetchPriority={eager ? 'high' : undefined}
                    onLoad={() => setStatus('loaded')}
                    onError={() => setStatus('failed')}
                    className="relative h-full w-full object-cover transition-opacity duration-500"
                />
            )}
        </div>
    );
}
