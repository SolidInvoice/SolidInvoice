<?php

declare(strict_types=1);

/*
 * This file is part of SolidInvoice project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidInvoice\InvoiceBundle\Recurring;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\Unit;
use Carbon\WeekDay;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use Illuminate\Support\Arr;
use NumberFormatter;
use Psr\Clock\ClockInterface;
use SolidInvoice\CronBundle\Enum\ScheduleRecurringType;
use SolidInvoice\InvoiceBundle\Entity\RecurringOptions;
use Symfony\Contracts\Translation\TranslatorInterface;
use function array_slice;
use function array_sum;
use function max;
use function min;

/**
 * @see \SolidInvoice\InvoiceBundle\Tests\Recurring\RecurringScheduleTest
 */
readonly class RecurringSchedule
{
    public function __construct(
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return iterable<CarbonInterface>
     * @throws Exception
     */
    public function getNextOccurrences(RecurringOptions $options, int $limit = 10): iterable
    {
        yield from $this->getOccurrences($options, $this->clock->now(), $limit);
    }

    /**
     * @return iterable<CarbonInterface>
     * @throws Exception
     */
    public function getOccurrences(RecurringOptions $options, ?DateTimeInterface $startDate = null, int $limit = 10): iterable
    {
        $start = CarbonImmutable::instance($startDate ?? $options->getRecurringInvoice()->getDateStart());
        $totalOccurrence = 0;

        $dates = match ($options->getType()) {
            ScheduleRecurringType::DAILY => $start->range($start->addDays($options->getEndOccurrence() ?? $limit), Unit::Day->interval()),
            ScheduleRecurringType::WEEKLY => $start->range($start->addWeeks($options->getEndOccurrence() ?? $limit)),
            ScheduleRecurringType::MONTHLY => $start->range($start->addMonths($options->getEndOccurrence() ?? $limit)),
            ScheduleRecurringType::YEARLY => $this->getMonthlyDates($options, $start, $options->getEndOccurrence() ?? $limit),
        };

        $endDate = $this->getEndDate($options);
        // For the other types, the end date after a number of occurrences is only an estimate
        $stopsAtEndDate = $options->getEndType()->isOn() || $options->getType()->isYearly();

        foreach ($dates as $date) {
            if ($stopsAtEndDate && $endDate instanceof CarbonInterface && $date->toDateString() > $endDate->toDateString()) {
                break;
            }

            if (match ($options->getType()) {
                ScheduleRecurringType::DAILY => true,
                ScheduleRecurringType::WEEKLY => in_array($date->dayOfWeekIso - 1, $options->getDays(), true),
                ScheduleRecurringType::MONTHLY => in_array($date->day, $options->getDays(), true),
                ScheduleRecurringType::YEARLY => in_array($date->month, $options->getDays(), true),
            }) {
                yield $date;

                ++$totalOccurrence;
            }

            if ($totalOccurrence === $limit && $options->getEndType()->isNever()) {
                break;
            }

            if (($totalOccurrence === $options->getEndOccurrence() || $totalOccurrence === $limit) && $options->getEndType()->isAfter()) {
                break;
            }
        }
    }

    /**
     * One date per month, on the day of the month the schedule started. A month without that day uses its last day.
     *
     * @return iterable<CarbonImmutable>
     */
    private function getMonthlyDates(RecurringOptions $options, CarbonImmutable $from, int $years): iterable
    {
        $scheduleStart = CarbonImmutable::instance($options->getRecurringInvoice()->getDateStart() ?? $from);
        $from = $from->max($scheduleStart)->startOfDay();

        for ($i = 0; $i <= $years * 12; ++$i) {
            $date = $this->onDayOfMonth($from->startOfMonth()->addMonths($i), $scheduleStart->day);

            if ($date->greaterThanOrEqualTo($from)) {
                yield $date;
            }
        }
    }

    /**
     * The date of the last invoice of a yearly schedule that ends after a number of occurrences.
     */
    private function getLastYearlyDate(RecurringOptions $options, CarbonImmutable $start): CarbonImmutable
    {
        // The chosen months as a number of months after the start month, so that they are in the order they are due
        $offsets = array_unique(array_map(static fn ($month): int => ((int) $month - $start->month + 12) % 12, $options->getDays())) ?: [0];
        sort($offsets);

        $previousOccurrences = max(1, (int) $options->getEndOccurrence()) - 1;
        $years = intdiv($previousOccurrences, count($offsets));

        return $this->onDayOfMonth($start->startOfMonth()->addMonths($years * 12 + $offsets[$previousOccurrences % count($offsets)]), $start->day);
    }

    private function onDayOfMonth(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->setDay(min($day, $month->daysInMonth));
    }

    /**
     * @throws Exception
     */
    public function getNextRunDate(RecurringOptions $options): ?CarbonInterface
    {
        foreach ($this->getNextOccurrences($options) as $occurrence) {
            return $occurrence;
        }

        return null;
    }

    public function getEndDate(RecurringOptions $options): ?CarbonInterface
    {
        $scheduleEndType = $options->getEndType();

        if ($scheduleEndType->isNever()) {
            return null;
        }

        if ($scheduleEndType->isOn()) {
            if (! $options->getEndDate() instanceof DateTimeImmutable) {
                return null;
            }

            // @TODO: Calculate the last day that the schedule needs to run
            // E.G The schedule is set to run weekly on Wednesday, but the end date is set to a Sunday.
            // This should then return the last Wednesday that the schedule should run
            return CarbonImmutable::instance($options->getEndDate());
        }

        $start = CarbonImmutable::instance($options->getRecurringInvoice()->getDateStart());

        $scheduleType = $options->getType();
        $days = $options->getDays();
        $totalDays = count($days) ?: 1;
        $totalOccurrences = $options->getEndOccurrence();
        $scheduleOccurrences = (int) ceil(($totalOccurrences ?: 1) / $totalDays) - 1;

        $totalDaysElapsed = $scheduleOccurrences * $totalDays;
        $daysLeft = array_sum(array_slice($days, 0, $totalOccurrences - $totalDaysElapsed));

        return match ($scheduleType) {
            ScheduleRecurringType::DAILY => $start->addDays($totalOccurrences),
            ScheduleRecurringType::WEEKLY => $start->addWeeks($scheduleOccurrences)->startOf(Unit::Week)->addDays($daysLeft),
            ScheduleRecurringType::MONTHLY => $start->addMonths($scheduleOccurrences)->startOf(Unit::Month)->addDays($daysLeft > 0 ? $daysLeft - 1 : 0),
            ScheduleRecurringType::YEARLY => $this->getLastYearlyDate($options, $start),
        };
    }

    public function getFrequency(RecurringOptions $options): string
    {
        if (! $options->hasType()) {
            return '';
        }

        $type = $options->getType();
        $days = $options->getDays();

        if (! $type->isDaily() && [] === $days) {
            return '';
        }

        $locale = $this->translator->getLocale();
        // These languages write a day of the month as a plain number: 毎月1日, not 毎月第1日.
        $plainNumbers = in_array(explode('_', $locale)[0], ['bn', 'hi', 'id', 'ja', 'ko', 'ru', 'uk', 'vi', 'zh'], true);
        $formatter = new NumberFormatter($locale, $plainNumbers ? NumberFormatter::DECIMAL : NumberFormatter::ORDINAL);
        $join = fn (array $items): string => Arr::join(
            $items,
            $this->translator->trans('invoice.recurring.frequency_summary.list_separator'),
            $this->translator->trans('invoice.recurring.frequency_summary.list_last_separator'),
        );

        return match ($type) {
            ScheduleRecurringType::DAILY => $this->translator->trans('invoice.recurring.frequency_summary.daily'),
            ScheduleRecurringType::WEEKLY => $this->translator->trans('invoice.recurring.frequency_summary.weekly', [
                '%days%' => $join(array_map(fn (int $day): string => $this->translator->trans('invoice.recurring.days.' . strtolower(WeekDay::from(($day + 1) % 7)->name)), $days)),
            ]),
            ScheduleRecurringType::MONTHLY => $this->translator->trans('invoice.recurring.frequency_summary.monthly', [
                '%days%' => $join(array_map(static fn ($day): string => (string) $formatter->format((int) $day), $days)),
            ]),
            ScheduleRecurringType::YEARLY => $this->translator->trans('invoice.recurring.frequency_summary.yearly', [
                '%months%' => $join(array_map(fn ($month): string => $this->translator->trans('invoice.recurring.months.' . strtolower((string) CarbonImmutable::create(null, (int) $month)?->format('F'))), $days)),
            ]),
        };
    }
}
