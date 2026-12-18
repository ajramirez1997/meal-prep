import { cn } from '@/lib/utils';

type SectionHeadingProps = {
    /** Id for the heading element, so sections can aria-labelledby it. */
    id?: string;
    /** Words before the highlighted pill word. */
    pre: string;
    /** The word rendered inside a tilted colored pill. */
    pill: string;
    /** Words after the pill. */
    post?: string;
    /** One-line subtitle under the heading. */
    subtitle?: string;
    className?: string;
};

/**
 * Ref 4 style section heading: centered and bold, with one word inside a
 * tilted colored pill.
 */
export default function SectionHeading({
    id,
    pre,
    pill,
    post,
    subtitle,
    className,
}: SectionHeadingProps) {
    return (
        <div className={cn('mx-auto max-w-2xl text-center', className)}>
            <h2
                id={id}
                className="font-site-display text-3xl leading-tight font-bold text-site-text md:text-4xl"
            >
                {pre}{' '}
                <span className="inline-block -rotate-3 rounded-full bg-site-accent px-4 py-0.5 text-site-on-accent">
                    {pill}
                </span>
                {post ? ` ${post}` : ''}
            </h2>
            {subtitle && (
                <p className="mt-3 text-base leading-relaxed text-site-muted">
                    {subtitle}
                </p>
            )}
        </div>
    );
}
