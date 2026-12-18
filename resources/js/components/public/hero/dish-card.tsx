import { cn } from '@/lib/utils';
import DishImage from '@/components/public/dish-image';
import type { SiteDish } from '@/types';

type DishCardProps = {
    dish: SiteDish;
    selected: boolean;
    onSelect: () => void;
};

/**
 * Ref 3 hero side card: bleeds off the right edge (rounded only on its
 * left, full pill curve). The selected card fills with the accent color,
 * sits slightly further left and switches to on-accent text.
 */
export default function DishCard({ dish, selected, onSelect }: DishCardProps) {
    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={selected}
            className={cn(
                'flex w-full min-h-16 cursor-pointer items-center gap-3 rounded-l-full py-2.5 pr-4 pl-2.5 text-left transition-all duration-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-site-text',
                selected
                    ? '-translate-x-2.5 bg-site-accent text-site-on-accent shadow-[0_18px_40px_-12px_rgba(0,0,0,0.35)]'
                    : 'border border-site-muted/15 bg-site-surface text-site-text hover:border-site-accent/40',
            )}
        >
            <DishImage
                dish={dish}
                shape="circle"
                className={cn(
                    'size-14 shrink-0',
                    selected && 'ring-2 ring-site-on-accent/50',
                )}
            />
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-extrabold tracking-wide uppercase">
                    {dish.name}
                </span>
                <span
                    className={cn(
                        'mt-0.5 line-clamp-2 block text-xs leading-snug',
                        selected ? 'opacity-85' : 'text-site-muted',
                    )}
                >
                    {dish.description}
                </span>
            </span>
        </button>
    );
}
