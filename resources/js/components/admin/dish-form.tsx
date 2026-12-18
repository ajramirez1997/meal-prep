import { Form, Link, router } from '@inertiajs/react';
import {
    Archive,
    Check,
    ChefHat,
    LoaderCircle,
    TriangleAlert,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    AdminCategory,
    AdminDish,
    DeactivateCheck,
} from '@/components/admin/types';
import { cn } from '@/lib/utils';

type FormErrors = Partial<Record<string, string>>;

/** Allergen allowlist (server-enforced too — StoreDishRequest). */
const ALLERGENS = [
    'eggs',
    'milk',
    'fish',
    'shellfish',
    'peanuts',
    'soy',
    'wheat',
    'tree nuts',
] as const;

/** Diet tag allowlist (server-enforced too — StoreDishRequest). */
const DIET_TAGS = [
    'vegetarian',
    'high-protein',
    'low-carb',
    'spicy',
    'comfort',
] as const;

const MEAL_SLOTS = [
    { value: 'lunch', label: 'Lunch' },
    { value: 'dinner', label: 'Dinner' },
] as const;

/** Nutrition number fields: name, label, max, step, current value. */
const NUTRITION_FIELDS = [
    { field: 'calories', label: 'Calories (kcal)', max: 5000, step: '1', required: true },
    { field: 'protein', label: 'Protein (g)', max: 500, step: '0.1', required: true },
    { field: 'carbs', label: 'Carbs (g)', max: 500, step: '0.1', required: true },
    { field: 'fat', label: 'Fat (g)', max: 500, step: '0.1', required: true },
    { field: 'fiber', label: 'Fiber (g)', max: 500, step: '0.1', required: false },
] as const;

/** First error message for an array field ("allergens.0" → the group). */
function arrayError(errors: FormErrors, field: string): string | undefined {
    const key = Object.keys(errors).find(
        (candidate) => candidate === field || candidate.startsWith(`${field}.`),
    );

    return key === undefined ? undefined : errors[key];
}

/**
 * One toggle chip used for allergens, diet tags and meal availability: a
 * 44px-tall button plus the hidden input Inertia's <Form> collects.
 */
function ToggleChip({
    label,
    value,
    name,
    checked,
    onToggle,
}: {
    label: string;
    value: string;
    name: string;
    checked: boolean;
    onToggle: () => void;
}) {
    return (
        <>
            <button
                type="button"
                role="checkbox"
                aria-checked={checked}
                onClick={onToggle}
                className={cn(
                    'inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full border px-4 text-sm font-medium capitalize transition-colors',
                    checked
                        ? 'border-slate-900 bg-slate-900 text-white dark:border-slate-700 dark:bg-slate-800'
                        : 'border-slate-300 bg-white text-slate-600 hover:border-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300',
                )}
            >
                {checked && <Check className="size-3.5" aria-hidden="true" />}
                {label}
            </button>
            {checked && <input type="hidden" name={`${name}[]`} value={value} />}
        </>
    );
}

/**
 * A labeled switch row (featured / active): one 44px-tall button toggles it.
 * The hidden input that submits "1"/"0" is rendered by the caller, so an
 * unchecked switch still submits an explicit value.
 */
function SwitchRow({
    label,
    description,
    checked,
    onChange,
    disabled,
}: {
    label: string;
    description: string;
    checked: boolean;
    onChange: () => void;
    disabled?: boolean;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            onClick={onChange}
            disabled={disabled}
            className="flex min-h-11 w-full cursor-pointer items-center justify-between gap-4 rounded-xl px-1 py-1 text-left transition-colors hover:opacity-90 disabled:cursor-wait disabled:opacity-60"
        >
            <span className="min-w-0">
                <span className="block text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {label}
                </span>
                <span className="mt-0.5 block text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    {description}
                </span>
            </span>
            <span
                aria-hidden="true"
                className={cn(
                    'flex h-6 w-11 shrink-0 items-center rounded-full p-0.5 transition-colors',
                    checked ? 'bg-slate-900 dark:bg-slate-100' : 'bg-slate-300 dark:bg-slate-700',
                )}
            >
                <span
                    className={cn(
                        'size-5 rounded-full bg-white shadow transition-transform',
                        checked && 'translate-x-5',
                    )}
                />
            </span>
        </button>
    );
}

type Props = {
    categories: AdminCategory[];
    /** Null on the create page; the dish being edited otherwise. */
    dish: AdminDish | null;
};

/**
 * The shared create/edit dish form for the admin Menu List. Submissions go
 * through Inertia's <Form> (multipart is handled automatically for the
 * photo). Toggle state lives in React and is submitted via hidden inputs.
 *
 * In edit mode, switching Active off triggers the deactivation flow: the
 * server is asked how many upcoming deliveries reference the dish, and a
 * replacement must be chosen before the dish can go inactive.
 */
export default function DishForm({ categories, dish }: Props) {
    const isEdit = dish !== null;

    const [categoryId, setCategoryId] = useState<string>(
        dish?.category_id != null ? String(dish.category_id) : '',
    );
    const [allergens, setAllergens] = useState<string[]>(dish?.allergens ?? []);
    const [dietTags, setDietTags] = useState<string[]>(dish?.diet_tags ?? []);
    const [availableFor, setAvailableFor] = useState<string[]>(
        dish?.available_for ?? [],
    );
    const [featured, setFeatured] = useState(dish?.featured ?? false);
    const [active, setActive] = useState(dish?.active ?? true);
    const [removeImage, setRemoveImage] = useState(false);
    const [newImageName, setNewImageName] = useState<string | null>(null);
    const [newImagePreview, setNewImagePreview] = useState<string | null>(null);

    const [check, setCheck] = useState<DeactivateCheck | null>(null);
    const [replacementId, setReplacementId] = useState<number | null>(null);
    const [replacementDialogOpen, setReplacementDialogOpen] = useState(false);
    const [checkingDeliveries, setCheckingDeliveries] = useState(false);

    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);

    const fileRef = useRef<HTMLInputElement>(null);

    // Object URLs must be revoked when replaced or on unmount.
    useEffect(() => {
        return () => {
            if (newImagePreview !== null) {
                URL.revokeObjectURL(newImagePreview);
            }
        };
    }, [newImagePreview]);

    const pickImage = (file: File | null) => {
        if (newImagePreview !== null) {
            URL.revokeObjectURL(newImagePreview);
        }

        if (file === null) {
            setNewImageName(null);
            setNewImagePreview(null);

            return;
        }

        setNewImageName(file.name);
        setNewImagePreview(URL.createObjectURL(file));
        setRemoveImage(false);
    };

    const clearImage = () => {
        if (fileRef.current !== null) {
            fileRef.current.value = '';
        }
        pickImage(null);
        setRemoveImage(true);
    };

    /**
     * The Active switch. Deactivating (edit mode only) consults the server
     * first: when the dish is in upcoming deliveries, the replacement
     * dialog opens and a choice becomes required to submit.
     */
    const toggleActive = async () => {
        const next = !active;

        if (next || dish === null) {
            setActive(next);
            setCheck(null);
            setReplacementId(null);

            return;
        }

        setCheckingDeliveries(true);

        try {
            const response = await fetch(
                `/admin/menu/${dish.id}/deactivate-check`,
                { headers: { Accept: 'application/json' } },
            );
            const data = (await response.json()) as DeactivateCheck;

            setActive(false);
            setCheck(data);

            if (data.upcoming > 0) {
                setReplacementId(null);
                setReplacementDialogOpen(true);
            }
        } catch {
            // Network hiccup: still deactivate; the server validates the
            // replacement requirement authoritatively on submit.
            setActive(false);
            setCheck(null);
            setReplacementId(null);
        } finally {
            setCheckingDeliveries(false);
        }
    };

    const dishHasUpcoming = dish?.has_upcoming_deliveries ?? false;
    const deactivating = dish !== null && dish.active && !active;
    const needsReplacement = deactivating && dishHasUpcoming;
    const upcomingCount = check?.upcoming ?? null;
    const replacement = check?.suggestions.find(
        (suggestion) => suggestion.id === replacementId,
    );

    const previewUrl = (() => {
        if (newImagePreview !== null) {
            return newImagePreview;
        }

        if (removeImage || dish === null || dish.image_url == null) {
            return null;
        }

        return dish.image_url;
    })();

    return (
        <div className="grid gap-6">
            <Form
                action={isEdit ? `/admin/menu/${dish.id}` : '/admin/menu'}
                method={isEdit ? 'put' : 'post'}
                className="grid gap-6"
            >
                {({ processing, errors, progress }) => (
                    <>
                        {/* Basics */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Basics
                            </h2>

                            <div className="mt-4 grid gap-4">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="dish-name">Name</Label>
                                    <Input
                                        id="dish-name"
                                        name="name"
                                        type="text"
                                        required
                                        maxLength={120}
                                        defaultValue={dish?.name ?? ''}
                                        className="h-11"
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="dish-category">Category</Label>
                                    <input
                                        type="hidden"
                                        name="category_id"
                                        value={categoryId}
                                    />
                                    <Select
                                        value={
                                            categoryId === '' ? undefined : categoryId
                                        }
                                        onValueChange={setCategoryId}
                                    >
                                        <SelectTrigger
                                            id="dish-category"
                                            aria-label="Category"
                                            className="h-11 w-full rounded-xl border-slate-300 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                        >
                                            <SelectValue placeholder="Choose a category" />
                                        </SelectTrigger>
                                        <SelectContent className="border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                                            {categories.map((category) => (
                                                <SelectItem
                                                    key={category.id}
                                                    value={String(category.id)}
                                                >
                                                    {category.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.category_id} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="dish-description">
                                        Description
                                    </Label>
                                    <textarea
                                        id="dish-description"
                                        name="description"
                                        required
                                        rows={3}
                                        maxLength={1000}
                                        defaultValue={dish?.description ?? ''}
                                        className="border-input placeholder:text-muted-foreground flex w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] dark:bg-slate-900 dark:text-slate-100"
                                    />
                                    <InputError message={errors.description} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="dish-ingredients">
                                        Ingredients
                                    </Label>
                                    <textarea
                                        id="dish-ingredients"
                                        name="ingredients"
                                        required
                                        rows={3}
                                        maxLength={1000}
                                        defaultValue={dish?.ingredients ?? ''}
                                        placeholder="Comma-separated, e.g. chicken, soy sauce, vinegar"
                                        className="border-input placeholder:text-muted-foreground flex w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] dark:bg-slate-900 dark:text-slate-100"
                                    />
                                    <InputError message={errors.ingredients} />
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="dish-serving">
                                            Serving size
                                        </Label>
                                        <Input
                                            id="dish-serving"
                                            name="serving_size"
                                            type="text"
                                            required
                                            maxLength={50}
                                            defaultValue={dish?.serving_size ?? ''}
                                            placeholder="350g"
                                            className="h-11"
                                        />
                                        <InputError message={errors.serving_size} />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="dish-price">Price</Label>
                                        <div className="relative">
                                            <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm font-semibold text-slate-500 dark:text-slate-400">
                                                ₱
                                            </span>
                                            <Input
                                                id="dish-price"
                                                name="price"
                                                type="number"
                                                required
                                                min={0}
                                                max={99999}
                                                step="0.01"
                                                inputMode="decimal"
                                                defaultValue={dish?.price ?? ''}
                                                className="h-11 pl-8"
                                            />
                                        </div>
                                        <InputError message={errors.price} />
                                    </div>
                                </div>
                            </div>
                        </section>

                        {/* Nutrition */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Nutrition
                            </h2>

                            <div className="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3">
                                {NUTRITION_FIELDS.map((nutrition) => (
                                    <div
                                        key={nutrition.field}
                                        className="grid gap-1.5"
                                    >
                                        <Label htmlFor={`dish-${nutrition.field}`}>
                                            {nutrition.label}
                                        </Label>
                                        <Input
                                            id={`dish-${nutrition.field}`}
                                            name={nutrition.field}
                                            type="number"
                                            required={nutrition.required}
                                            min={0}
                                            max={nutrition.max}
                                            step={nutrition.step}
                                            inputMode="decimal"
                                            defaultValue={
                                                dish?.[nutrition.field] ?? ''
                                            }
                                            className="h-11"
                                        />
                                        <InputError
                                            message={
                                                errors[nutrition.field] as
                                                    | string
                                                    | undefined
                                            }
                                        />
                                    </div>
                                ))}
                            </div>
                        </section>

                        {/* Photo */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Photo
                            </h2>

                            <div className="mt-4 flex flex-col items-start gap-4 sm:flex-row">
                                <div
                                    className={cn(
                                        'flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-dashed bg-slate-50 dark:bg-slate-950',
                                        removeImage
                                            ? 'border-red-300 dark:border-red-500/40'
                                            : 'border-slate-300 dark:border-slate-700',
                                    )}
                                >
                                    {previewUrl !== null ? (
                                        <img
                                            src={previewUrl}
                                            alt={
                                                dish?.name ?? 'New dish photo'
                                            }
                                            className="size-full object-cover"
                                        />
                                    ) : (
                                        <ChefHat
                                            className="size-8 text-slate-300 dark:text-slate-600"
                                            aria-hidden="true"
                                        />
                                    )}
                                </div>

                                <div className="min-w-0 flex-1">
                                    <Label htmlFor="dish-image" className="sr-only">
                                        Dish photo
                                    </Label>
                                    <input
                                        ref={fileRef}
                                        id="dish-image"
                                        name="image"
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.webp"
                                        onChange={(event) =>
                                            pickImage(
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        className="block w-full text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-slate-900 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-white hover:file:bg-slate-700 dark:text-slate-400 dark:file:bg-slate-800 dark:hover:file:bg-slate-700"
                                    />
                                    <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                        JPG, PNG or WebP, up to 2 MB.
                                        {newImageName !== null &&
                                            ` Selected: ${newImageName}`}
                                    </p>

                                    {dish?.image_url != null &&
                                        dish.image_url !== '' && (
                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant="outline"
                                                    className="border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-400"
                                                >
                                                    Current photo shown
                                                </Badge>
                                                {!removeImage && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={clearImage}
                                                        className="min-h-11 text-red-600 hover:text-red-700 md:min-h-9 dark:text-red-400 dark:hover:text-red-300"
                                                    >
                                                        <X
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        Remove photo
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    {removeImage && (
                                        <p className="mt-1 text-xs font-semibold text-red-600 dark:text-red-400">
                                            Current photo will be removed on save.
                                        </p>
                                    )}
                                    <input
                                        type="hidden"
                                        name="remove_image"
                                        value={removeImage ? '1' : '0'}
                                    />
                                    <InputError message={errors.image} />
                                </div>
                            </div>

                            {progress != null && progress.percentage != null && (
                                <div className="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div
                                        className="h-full rounded-full bg-slate-900 transition-all dark:bg-slate-100"
                                        style={{
                                            width: `${progress.percentage}%`,
                                        }}
                                    />
                                </div>
                            )}
                        </section>

                        {/* Allergens, diet tags and availability */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Allergens, tags &amp; availability
                            </h2>

                            <fieldset className="mt-4">
                                <legend className="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    Allergens
                                </legend>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {ALLERGENS.map((allergen) => (
                                        <ToggleChip
                                            key={allergen}
                                            name="allergens"
                                            label={allergen}
                                            value={allergen}
                                            checked={allergens.includes(allergen)}
                                            onToggle={() =>
                                                setAllergens((current) =>
                                                    current.includes(allergen)
                                                        ? current.filter(
                                                              (entry) =>
                                                                  entry !==
                                                                  allergen,
                                                          )
                                                        : [...current, allergen],
                                                )
                                            }
                                        />
                                    ))}
                                </div>
                                <InputError
                                    className="mt-2"
                                    message={arrayError(errors, 'allergens')}
                                />
                            </fieldset>

                            <fieldset className="mt-5">
                                <legend className="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    Diet tags
                                </legend>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {DIET_TAGS.map((tag) => (
                                        <ToggleChip
                                            key={tag}
                                            name="diet_tags"
                                            label={tag.replaceAll('-', ' ')}
                                            value={tag}
                                            checked={dietTags.includes(tag)}
                                            onToggle={() =>
                                                setDietTags((current) =>
                                                    current.includes(tag)
                                                        ? current.filter(
                                                              (entry) =>
                                                                  entry !== tag,
                                                          )
                                                        : [...current, tag],
                                                )
                                            }
                                        />
                                    ))}
                                </div>
                                <InputError
                                    className="mt-2"
                                    message={arrayError(errors, 'diet_tags')}
                                />
                            </fieldset>

                            <fieldset className="mt-5">
                                <legend className="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                    Available for
                                </legend>
                                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    Leave both off and the dish is treated as
                                    available for every slot.
                                </p>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {MEAL_SLOTS.map((slot) => (
                                        <ToggleChip
                                            key={slot.value}
                                            name="available_for"
                                            label={slot.label}
                                            value={slot.value}
                                            checked={availableFor.includes(
                                                slot.value,
                                            )}
                                            onToggle={() =>
                                                setAvailableFor((current) =>
                                                    current.includes(slot.value)
                                                        ? current.filter(
                                                              (entry) =>
                                                                  entry !==
                                                                  slot.value,
                                                          )
                                                        : [...current, slot.value],
                                                )
                                            }
                                        />
                                    ))}
                                </div>
                                <InputError
                                    className="mt-2"
                                    message={arrayError(errors, 'available_for')}
                                />
                            </fieldset>
                        </section>

                        {/* Visibility */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Visibility
                            </h2>

                            <div className="mt-4 grid gap-3">
                                <div className="rounded-xl border border-slate-200 px-4 py-2 dark:border-slate-800">
                                    <SwitchRow
                                        label="Featured"
                                        description="Fills the best-seller slots on the storefronts."
                                        checked={featured}
                                        onChange={() =>
                                            setFeatured((value) => !value)
                                        }
                                    />
                                    <input
                                        type="hidden"
                                        name="featured"
                                        value={featured ? '1' : '0'}
                                    />
                                </div>
                                {featured && (
                                    <div className="grid gap-1.5 sm:max-w-48">
                                        <Label htmlFor="dish-featured-sort">
                                            Featured order (1 = first)
                                        </Label>
                                        <Input
                                            id="dish-featured-sort"
                                            name="featured_sort"
                                            type="number"
                                            min={1}
                                            max={99}
                                            step="1"
                                            inputMode="numeric"
                                            defaultValue={
                                                dish?.featured_sort ?? ''
                                            }
                                            className="h-11"
                                        />
                                        <InputError
                                            message={errors.featured_sort}
                                        />
                                    </div>
                                )}

                                <div
                                    className={cn(
                                        'rounded-xl border px-4 py-2',
                                        deactivating
                                            ? 'border-amber-300 bg-amber-50 dark:border-amber-500/30 dark:bg-amber-500/10'
                                            : 'border-slate-200 dark:border-slate-800',
                                    )}
                                >
                                    <SwitchRow
                                        label="Active"
                                        description="Only active dishes appear on the storefronts."
                                        checked={active}
                                        onChange={() => {
                                            void toggleActive();
                                        }}
                                        disabled={checkingDeliveries}
                                    />
                                    <input
                                        type="hidden"
                                        name="active"
                                        value={active ? '1' : '0'}
                                    />

                                    {needsReplacement && (
                                        <div className="mt-3 grid gap-2 border-t border-amber-200 pt-3 dark:border-amber-500/20">
                                            <p className="flex items-start gap-2 text-sm font-medium text-amber-800 dark:text-amber-300">
                                                <TriangleAlert
                                                    className="mt-0.5 size-4 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                {upcomingCount === null
                                                    ? 'This dish is in upcoming deliveries — choose a replacement before deactivating.'
                                                    : `This dish is in ${upcomingCount} upcoming ${
                                                        upcomingCount === 1
                                                            ? 'delivery'
                                                            : 'deliveries'
                                                    } — choose a replacement before deactivating.`}
                                            </p>
                                            {replacement != null && (
                                                <p className="text-sm text-amber-800 dark:text-amber-300">
                                                    Replacement:{' '}
                                                    <span className="font-bold">
                                                        {replacement.name}
                                                    </span>
                                                </p>
                                            )}
                                            <div>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setReplacementDialogOpen(
                                                            true,
                                                        )
                                                    }
                                                    className="min-h-11 md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                                >
                                                    {replacement != null
                                                        ? 'Change replacement'
                                                        : 'Choose a replacement'}
                                                </Button>
                                            </div>
                                            <InputError
                                                message={
                                                    errors.replacement_dish_id
                                                }
                                            />
                                        </div>
                                    )}
                                </div>
                            </div>
                        </section>

                        <div className="flex flex-col gap-3 sm:flex-row">
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    (needsReplacement && replacementId === null)
                                }
                                className="h-10 rounded-full bg-slate-900 px-5 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                            >
                                {processing && (
                                    <LoaderCircle
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                )}
                                {isEdit ? 'Save changes' : 'Add dish'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="h-10 rounded-full px-5 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                            >
                                <Link href="/admin/menu">Cancel</Link>
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            {dish !== null && (
                <>
                    {/* Archive-vs-delete: depends on order history. */}
                    <section className="rounded-2xl border border-red-200 bg-red-50 p-5 md:p-6 dark:border-red-500/30 dark:bg-red-500/10">
                        <h2 className="flex items-center gap-2 text-sm font-bold text-red-800 dark:text-red-300">
                            <Archive className="size-4" aria-hidden="true" />
                            Danger zone
                        </h2>
                        <p className="mt-2 text-sm leading-relaxed text-red-700 dark:text-red-300">
                            {dish.has_order_history
                                ? 'This dish has order history. Removing it archives it: it becomes inactive and leaves the public menu, but its row stays so past orders keep their story.'
                                : 'This dish has no order history. Removing it deletes it permanently, including its photo.'}
                        </p>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => setDeleteDialogOpen(true)}
                            className="mt-4 min-h-11 rounded-full dark:bg-red-700 dark:hover:bg-red-600"
                        >
                            {dish.has_order_history
                                ? 'Archive dish'
                                : 'Delete dish'}
                        </Button>
                    </section>

                    {/* Deactivation flow: pick a replacement for upcoming deliveries. */}
                    <Dialog
                        open={replacementDialogOpen}
                        onOpenChange={setReplacementDialogOpen}
                    >
                        <DialogContent className="max-h-[85dvh] overflow-y-auto border-slate-200 bg-white sm:max-w-lg dark:border-slate-800 dark:bg-slate-900">
                            <DialogHeader>
                                <DialogTitle className="flex items-center gap-2 text-left">
                                    <TriangleAlert
                                        className="size-5 text-amber-500"
                                        aria-hidden="true"
                                    />
                                    Choose a replacement
                                </DialogTitle>
                                <DialogDescription className="text-left">
                                    This dish is in{' '}
                                    {upcomingCount === null
                                        ? 'upcoming'
                                        : upcomingCount}{' '}
                                    upcoming{' '}
                                    {upcomingCount === 1
                                        ? 'delivery'
                                        : 'deliveries'}
                                    . Pick an active dish to take its place —
                                    those deliveries will carry the
                                    replacement&apos;s name, price and nutrition
                                    instead.
                                </DialogDescription>
                            </DialogHeader>

                            <fieldset className="grid gap-2">
                                <legend className="sr-only">
                                    Replacement dish
                                </legend>
                                {check !== null &&
                                    check.suggestions.length === 0 && (
                                        <p className="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">
                                            No other active dishes in this
                                            category yet. Activate another dish
                                            in this category first, then try
                                            again.
                                        </p>
                                    )}
                                {check?.suggestions.map((suggestion) => (
                                    <label
                                        key={suggestion.id}
                                        className={cn(
                                            'flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border px-4 py-2.5 transition-colors',
                                            replacementId === suggestion.id
                                                ? 'border-slate-900 bg-slate-50 dark:border-slate-200 dark:bg-slate-800'
                                                : 'border-slate-200 hover:border-slate-400 dark:border-slate-800 dark:hover:border-slate-600',
                                        )}
                                    >
                                        <input
                                            type="radio"
                                            name="replacement_choice"
                                            value={suggestion.id}
                                            checked={
                                                replacementId === suggestion.id
                                            }
                                            onChange={() =>
                                                setReplacementId(suggestion.id)
                                            }
                                            className="size-4 accent-slate-900"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                {suggestion.name}
                                            </span>
                                            <span className="block text-xs text-slate-500 dark:text-slate-400">
                                                ₱{suggestion.price.toFixed(2)} ·{' '}
                                                {suggestion.calories} kcal
                                            </span>
                                        </span>
                                    </label>
                                ))}
                            </fieldset>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setReplacementDialogOpen(false)
                                    }
                                    className="min-h-11 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="button"
                                    disabled={replacementId === null}
                                    onClick={() =>
                                        setReplacementDialogOpen(false)
                                    }
                                    className="min-h-11 rounded-full bg-slate-900 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                                >
                                    Use as replacement
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>

                    {/* Delete/archive confirmation. */}
                    <Dialog
                        open={deleteDialogOpen}
                        onOpenChange={setDeleteDialogOpen}
                    >
                        <DialogContent className="border-slate-200 bg-white sm:max-w-md dark:border-slate-800 dark:bg-slate-900">
                            <DialogHeader>
                                <DialogTitle>
                                    {dish.has_order_history
                                        ? 'Archive this dish?'
                                        : 'Delete this dish?'}
                                </DialogTitle>
                                <DialogDescription className="text-left">
                                    {dish.has_order_history
                                        ? `“${dish.name}” has order history, so it will be archived: deactivated, hidden from the menu, but kept so past orders stay intact. This cannot be undone from here.`
                                        : `“${dish.name}” has no order history, so it will be deleted permanently, including its photo. This cannot be undone.`}
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDeleteDialogOpen(false)}
                                    className="min-h-11 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    Keep dish
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    onClick={() =>
                                        router.delete(`/admin/menu/${dish.id}`, {
                                            onFinish: () =>
                                                setDeleteDialogOpen(false),
                                        })
                                    }
                                    className="min-h-11 rounded-full dark:bg-red-700 dark:hover:bg-red-600"
                                >
                                    {dish.has_order_history
                                        ? 'Archive dish'
                                        : 'Delete permanently'}
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </>
            )}
        </div>
    );
}
