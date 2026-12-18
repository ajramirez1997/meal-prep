import { cn } from '@/lib/utils';
import DishImage from '@/components/public/dish-image';
import type { SiteDish } from '@/types';

type DishThumbProps = {
    dish: SiteDish;
    selected: boolean;
    onSelect: () => void;
};

/**
 * Mobile hero thumbnail: one round photo per best seller in a single row;
 * the selected dish gets an accent ring.
 */
export default function DishThumb({ dish, selected, onSelect }: DishThumbProps) {
    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={selected}
            aria-label={dish.name}
            className={cn(
                'cursor-pointer rounded-full p-0.5 transition-all duration-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-text',
                selected
                    ? 'ring-2 ring-site-accent ring-offset-2 ring-offset-site-bg'
                    : 'opacity-75 hover:opacity-100',
            )}
        >
            <DishImage dish={dish} shape="circle" className="size-14" />
        </button>
    );
}
