<?php

namespace App\Services\Ordering;

use App\Enums\MealSelection;
use App\Enums\MealSlot;
use App\Models\BusinessClosure;
use App\Support\SettingsRepository;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use RuntimeException;

/**
 * Builds delivery schedules on the server. Kitchen-closed days are skipped:
 * weekday closures from the "closed_weekdays" setting plus business_closures
 * rows (global ones and the site's own). Weekends are open unless the
 * settings or a closure say otherwise.
 */
final readonly class DeliverySchedule
{
    private const DEFAULT_CUTOFF_TIME = '17:00';

    /**
     * Cap on scanned days, so a kitchen that never opens raises instead of
     * looping forever. The multiplier still allows for schedules where only
     * one day a week is open (e.g. a 30-day plan over 210 candidates).
     */
    private const SCAN_MULTIPLIER = 8;

    private const SCAN_GRACE_DAYS = 30;

    public function __construct(private SettingsRepository $settings = new SettingsRepository) {}

    /**
     * The earliest start date for an order placed now: tomorrow when the
     * Manila cutoff (default 5 PM) has not passed yet, otherwise the day
     * after tomorrow.
     */
    public static function suggestStartDate(): CarbonImmutable
    {
        return (new self)->suggestFrom(CarbonImmutable::now('Asia/Manila'));
    }

    /**
     * The same cut-off rule, measured from an explicit moment.
     */
    public function suggestFrom(CarbonImmutable $now): CarbonImmutable
    {
        return $now->lt($this->cutoffOn($now)) ? $now->addDay() : $now->addDays(2);
    }

    /**
     * Plan every delivery for an order: exactly $days kitchen-open dates
     * starting from $startDate, one entry per meal slot per date. Dates
     * the kitchen is closed are skipped, scanning forward as needed.
     *
     * @return list<DeliveryPlan>
     *
     * @throws InvalidArgumentException when $days is below 1
     * @throws RuntimeException when not enough open days can be found
     */
    public function generate(CarbonImmutable $startDate, int $days, MealSelection $meals, ?string $storefront = null): array
    {
        if ($days < 1) {
            throw new InvalidArgumentException('An order needs at least one delivery day.');
        }

        $slots = MealSlot::slotsFor($meals);
        $closedWeekdays = $this->closedWeekdays($storefront);
        $closedDates = $this->closedDates($storefront);

        $dates = [];
        $candidate = $startDate;
        $scanned = 0;

        while (count($dates) < $days) {
            if ($scanned >= $days * self::SCAN_MULTIPLIER + self::SCAN_GRACE_DAYS) {
                throw new RuntimeException(sprintf(
                    'Could not schedule %d open delivery days from %s: the kitchen is closed too often.',
                    $days,
                    $startDate->toDateString(),
                ));
            }

            $scanned++;

            if (! $this->isClosed($candidate, $closedWeekdays, $closedDates)) {
                $dates[] = $candidate;
            }

            $candidate = $candidate->addDay();
        }

        $plans = [];

        foreach ($dates as $date) {
            foreach ($slots as $slot) {
                $plans[] = new DeliveryPlan($date, $slot);
            }
        }

        return $plans;
    }

    /**
     * Whether the kitchen is closed on the date for any reason.
     *
     * @param  list<int>  $closedWeekdays
     * @param  array<string, true>  $closedDates
     */
    private function isClosed(CarbonImmutable $date, array $closedWeekdays, array $closedDates): bool
    {
        if (in_array($date->dayOfWeek, $closedWeekdays, true)) {
            return true;
        }

        return isset($closedDates[$date->toDateString()]);
    }

    /**
     * Weekday numbers closed for the site (0 = Sunday .. 6 = Saturday).
     *
     * @return list<int>
     */
    private function closedWeekdays(?string $storefront): array
    {
        $value = $this->settings->get('closed_weekdays', $storefront, []);

        if (! is_array($value)) {
            return [];
        }

        return array_map(intval(...), array_values($value));
    }

    /**
     * Dates the kitchen is closed: global closures plus this site's own.
     *
     * @return array<string, true>
     */
    private function closedDates(?string $storefront): array
    {
        $closures = BusinessClosure::query()
            ->where(function (Builder $query) use ($storefront): void {
                $query->whereNull('storefront');

                if ($storefront !== null) {
                    $query->orWhere('storefront', $storefront);
                }
            })
            ->get();

        $closedDates = [];

        foreach ($closures as $closure) {
            $closedDates[CarbonImmutable::parse($closure->date)->toDateString()] = true;
        }

        return $closedDates;
    }

    /**
     * The cutoff moment on the given day, from the "cutoff_time" setting.
     */
    private function cutoffOn(CarbonImmutable $day): CarbonImmutable
    {
        $time = $this->settings->string('cutoff_time', null, self::DEFAULT_CUTOFF_TIME)
            ?? self::DEFAULT_CUTOFF_TIME;

        try {
            return CarbonImmutable::createFromFormat('H:i', $time, 'Asia/Manila')
                ->setDateFrom($day);
        } catch (InvalidFormatException) {
            return CarbonImmutable::createFromFormat('H:i', self::DEFAULT_CUTOFF_TIME, 'Asia/Manila')
                ->setDateFrom($day);
        }
    }
}
