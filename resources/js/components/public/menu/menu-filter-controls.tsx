import { Input } from '@/components/ui/input';
import {
    ALLERGENS,
    DIET_TAGS,
} from '@/components/public/menu/types';
import type { MenuFilterForm } from '@/components/public/menu/types';
import { cn } from '@/lib/utils';

type MenuFilterControlsProps = {
    /** The panel's draft state; empty string means "no filter". */
    form: MenuFilterForm;
    /** Called with the merged next draft on every control change. */
    onChange: (next: MenuFilterForm) => void;
    className?: string;
};

function toggleValue(list: string[], value: string): string[] {
    return list.includes(value)
        ? list.filter((entry) => entry !== value)
        : [...list, value];
}

function fieldLabel() {
    return 'mb-2 text-xs font-bold tracking-wide text-site-muted uppercase';
}

/**
 * A wrapping toggle chip: a real button with an aria-pressed state so it is
 * keyboard usable and announces its selection.
 */
function ToggleChip({
    label,
    selected,
    onClick,
    className,
}: {
    label: string;
    selected: boolean;
    onClick: () => void;
    className?: string;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={selected}
            className={cn(
                'min-h-11 cursor-pointer rounded-full border px-3.5 text-sm font-semibold capitalize transition-colors',
                selected
                    ? 'border-transparent bg-site-accent text-site-on-accent'
                    : 'border-site-muted/40 bg-site-bg text-site-muted hover:border-site-accent hover:text-site-accent',
                className,
            )}
        >
            {label}
        </button>
    );
}

/**
 * The filter panel's controls: price, calories, protein and the diet /
 * allergen toggle chips. Meal and category live in the toolbar above the
 * dishes, not here. Fully controlled: every change calls `onChange` with
 * the merged draft — nothing is applied until the panel's footer commits.
 */
export default function MenuFilterControls({
    form,
    onChange,
    className,
}: MenuFilterControlsProps) {
    const numberInputClass =
        'h-11 border-site-muted/30 bg-site-bg text-site-text';

    return (
        <div className={cn('flex flex-col gap-6', className)}>
            <div>
                <p className={fieldLabel()}>Price (₱)</p>
                <div className="grid grid-cols-2 gap-2">
                    <Input
                        type="number"
                        min={0}
                        inputMode="numeric"
                        placeholder="Min"
                        aria-label="Minimum price"
                        value={form.priceMin}
                        onChange={(event) =>
                            onChange({
                                ...form,
                                priceMin: event.target.value,
                            })
                        }
                        className={numberInputClass}
                    />
                    <Input
                        type="number"
                        min={0}
                        inputMode="numeric"
                        placeholder="Max"
                        aria-label="Maximum price"
                        value={form.priceMax}
                        onChange={(event) =>
                            onChange({
                                ...form,
                                priceMax: event.target.value,
                            })
                        }
                        className={numberInputClass}
                    />
                </div>
            </div>

            <div>
                <p className={fieldLabel()}>Calories (kcal)</p>
                <div className="grid grid-cols-2 gap-2">
                    <Input
                        type="number"
                        min={0}
                        inputMode="numeric"
                        placeholder="Min"
                        aria-label="Minimum calories"
                        value={form.calorieMin}
                        onChange={(event) =>
                            onChange({
                                ...form,
                                calorieMin: event.target.value,
                            })
                        }
                        className={numberInputClass}
                    />
                    <Input
                        type="number"
                        min={0}
                        inputMode="numeric"
                        placeholder="Max"
                        aria-label="Maximum calories"
                        value={form.calorieMax}
                        onChange={(event) =>
                            onChange({
                                ...form,
                                calorieMax: event.target.value,
                            })
                        }
                        className={numberInputClass}
                    />
                </div>
            </div>

            <div>
                <p className={fieldLabel()}>Minimum protein (g)</p>
                <Input
                    type="number"
                    min={0}
                    inputMode="numeric"
                    placeholder="e.g. 30"
                    aria-label="Minimum protein"
                    value={form.proteinMin}
                    onChange={(event) =>
                        onChange({ ...form, proteinMin: event.target.value })
                    }
                    className={numberInputClass}
                />
            </div>

            <fieldset>
                <legend className={fieldLabel()}>Diet tags</legend>
                <div className="flex flex-wrap gap-2">
                    {DIET_TAGS.map((tag) => (
                        <ToggleChip
                            key={tag}
                            label={tag}
                            selected={form.diet.includes(tag)}
                            onClick={() =>
                                onChange({
                                    ...form,
                                    diet: toggleValue(form.diet, tag),
                                })
                            }
                        />
                    ))}
                </div>
            </fieldset>

            <fieldset>
                <legend className={fieldLabel()}>Exclude allergens</legend>
                {/* Selected chips read as an exclusion: "No peanuts". */}
                <div className="flex flex-wrap gap-2">
                    {ALLERGENS.map((allergen) => {
                        const selected = form.allergensExclude.includes(allergen);

                        return (
                            <ToggleChip
                                key={allergen}
                                label={selected ? `No ${allergen}` : allergen}
                                selected={selected}
                                onClick={() =>
                                    onChange({
                                        ...form,
                                        allergensExclude: toggleValue(
                                            form.allergensExclude,
                                            allergen,
                                        ),
                                    })
                                }
                            />
                        );
                    })}
                </div>
            </fieldset>
        </div>
    );
}
