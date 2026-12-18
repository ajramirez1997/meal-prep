import { useDragScroll } from '@/hooks/use-drag-scroll';
import { cn } from '@/lib/utils';

type DragScrollContainerProps = {
    children: React.ReactNode;
    className?: string;
};

/**
 * Horizontal scroll wrapper for wide admin tables: native overflow scroll
 * plus mouse drag-to-scroll (grab cursor). Touch and wheel stay native;
 * drags never start from interactive elements.
 */
export default function DragScrollContainer({ children, className }: DragScrollContainerProps) {
    const { ref, isDragging, bind } = useDragScroll<HTMLDivElement>();

    return (
        <div
            ref={ref}
            {...bind}
            className={cn(
                'overflow-x-auto',
                isDragging ? 'cursor-grabbing select-none' : 'cursor-grab',
                className,
            )}
        >
            {children}
        </div>
    );
}
