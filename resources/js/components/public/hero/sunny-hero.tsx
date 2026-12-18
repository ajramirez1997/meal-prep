import DishImage from '@/components/public/dish-image';
import FruitSlice from '@/components/public/fruit-slice';
import { useSite } from '@/hooks/use-site';
import { hexToRgba } from '@/lib/site-style';
import type { SiteDish } from '@/types';

type SunnyHeroProps = {
    dishes: SiteDish[];
};

/**
 * The Sunny Crate hero: a bold, calm color-block composition. Chunky
 * rounded panels in yellow and orange sit behind one big tilted circular
 * plate (the top best seller — no switching) with citrus-slice
 * decorations and a sticker badge. No order button and no promo block
 * here by client request: the header and mobile bottom bar carry the
 * Order Now action. Mobile keeps everything in one column that fits a
 * 390x844 screen.
 */
export default function SunnyHero({ dishes }: SunnyHeroProps) {
    const site = useSite();
    const featured = dishes[0] ?? null;

    const plateShadow = `0 20px 44px -20px ${hexToRgba(site.palette.text, 0.45)}`;

    return (
        <section aria-label="Featured dishes" className="relative isolate overflow-hidden bg-site-bg">
            {/* Chunky color blocks: big yellow panel, orange pool, dashed ring. */}
            <div
                aria-hidden="true"
                className="absolute top-6 -right-10 -z-10 size-56 rotate-6 rounded-[2.5rem] bg-site-cream sm:size-72 lg:-right-16 lg:top-10 lg:size-[26rem] lg:rounded-[3rem]"
            />
            <div
                aria-hidden="true"
                className="absolute -bottom-24 -left-20 -z-10 size-64 rounded-full bg-site-accent/20 lg:size-80"
            />
            <div
                aria-hidden="true"
                className="absolute top-8 right-[28%] -z-10 hidden size-40 rounded-full border-2 border-dashed border-site-accent/30 lg:block"
            />
            <div
                aria-hidden="true"
                className="absolute top-16 left-[10%] -z-10 hidden size-10 rounded-full bg-site-accent lg:block"
            />

            <div className="mx-auto grid w-full max-w-7xl gap-8 px-4 pt-8 pb-12 sm:px-6 lg:min-h-[560px] lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:items-center lg:gap-10 lg:pt-14 lg:pb-16">
                {/* Left: heading with line two on a chunky yellow block. On
                    phones only the heading shows — the food wins. */}
                <div className="max-w-xl">
                    <h1 className="font-site-display text-3xl leading-[1.08] font-extrabold text-site-text sm:text-5xl xl:text-6xl">
                        {site.hero.heading_line_1}
                        <span className="mt-3 block w-fit -rotate-1 rounded-2xl bg-site-cream px-3 py-1 text-site-text shadow-[3px_4px_0_0_rgba(58,36,16,0.15)]">
                            {site.hero.heading_line_2}
                        </span>
                    </h1>
                    <div className="hidden sm:block">
                        <div
                            aria-hidden="true"
                            className="mt-5 h-1.5 w-14 rounded-full bg-site-accent"
                        />
                        <p className="mt-4 text-xs font-extrabold tracking-[0.28em] text-site-accent-strong uppercase">
                            {site.tagline}
                        </p>
                        <p className="mt-3 max-w-md text-base leading-relaxed text-site-muted sm:text-lg">
                            {site.hero.intro}
                        </p>
                    </div>
                </div>

                {/* Right: one big tilted circular plate with citrus
                    decorations and a sticker badge — no switching. */}
                {featured && (
                    <div className="flex flex-col items-center">
                        <div className="relative">
                            <FruitSlice className="absolute -top-5 -left-8 z-10 size-18 rotate-12 text-site-accent/60" />
                            <FruitSlice className="absolute -right-6 -bottom-4 z-10 size-14 -rotate-12 text-site-accent-strong/50" />
                            <p
                                aria-hidden="true"
                                className="absolute -top-3 right-0 z-10 rotate-6 rounded-full border-2 border-dashed border-site-text/50 bg-white px-3 py-1 text-[10px] font-extrabold tracking-widest text-site-text uppercase shadow-md"
                            >
                                ★ Fresh daily ★
                            </p>
                            <div className="-rotate-3">
                                <div className="aspect-square w-[min(72vw,18rem)] sm:w-[min(55vw,21rem)] lg:w-full lg:max-w-[24rem]">
                                    <div
                                        className="h-full w-full rounded-full bg-white p-2.5"
                                        style={{ boxShadow: plateShadow }}
                                    >
                                        <DishImage
                                            dish={featured}
                                            shape="circle"
                                            eager
                                            className="h-full w-full"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </section>
    );
}
