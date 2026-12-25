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

namespace SolidInvoice\InvoiceBundle\Tests\Recurring;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use SolidInvoice\CronBundle\Enum\ScheduleEndType;
use SolidInvoice\CronBundle\Enum\ScheduleRecurringType;
use SolidInvoice\CronBundle\Form\Type\RecurringScheduleType;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use SolidInvoice\InvoiceBundle\Entity\RecurringOptions;
use SolidInvoice\InvoiceBundle\Recurring\RecurringSchedule;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\Forms;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;
use function is_int;
use function iterator_to_array;

final class RecurringScheduleTest extends TestCase
{
    #[DataProvider('getEndDateDataProvider')]
    public function testGetEndDate(RecurringOptions $options, ?string $expected): void
    {
        $scheduleFormatter = new RecurringSchedule($this->createStub(ClockInterface::class), new IdentityTranslator());

        self::assertEquals($expected, $scheduleFormatter->getEndDate($options)?->format('Y-m-d'));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('getOccurrencesProvider')]
    public function testGetOccurrences(RecurringOptions $options, array $expected): void
    {
        $scheduleFormatter = new RecurringSchedule(new MockClock('2024-01-01'), new IdentityTranslator());

        $occurrences = array_map(static fn (DateTimeInterface $date) => $date->format('Y-m-d'), iterator_to_array($scheduleFormatter->getOccurrences($options)));

        self::assertSame($expected, $occurrences);
    }

    /**
     * @param list<int> $months
     */
    #[DataProvider('getYearlyNextRunDateProvider')]
    public function testGetNextRunDateForYearlySchedule(string $dateStart, array $months, string $now, string $expected): void
    {
        $recurringInvoice = new RecurringInvoice();
        $recurringInvoice->setDateStart(CarbonImmutable::parse($dateStart));

        $options = new RecurringOptions();
        $options->setRecurringInvoice($recurringInvoice);
        $options->setType(ScheduleRecurringType::YEARLY);
        $options->setDays($months);
        $options->setEndType(ScheduleEndType::NEVER);

        $schedule = new RecurringSchedule('en', new MockClock($now), new IdentityTranslator());

        self::assertSame($expected, $schedule->getNextRunDate($options)?->format('Y-m-d'));
    }

    #[DataProvider('getYearlyNextRunDateWithEndProvider')]
    public function testGetNextRunDateForYearlyScheduleWithAnEnd(string | int $end, string $now, ?string $expected): void
    {
        $recurringInvoice = new RecurringInvoice();
        $recurringInvoice->setDateStart(CarbonImmutable::parse('2026-01-15'));

        $options = new RecurringOptions();
        $options->setRecurringInvoice($recurringInvoice);
        $options->setType(ScheduleRecurringType::YEARLY);
        $options->setDays([1]);

        if (is_int($end)) {
            $options->setEndType(ScheduleEndType::AFTER);
            $options->setEndOccurrence($end);
        } else {
            $options->setEndType(ScheduleEndType::ON);
            $options->setEndDate(CarbonImmutable::parse($end));
        }

        $schedule = new RecurringSchedule('en', new MockClock($now), new IdentityTranslator());

        self::assertSame($expected, $schedule->getNextRunDate($options)?->format('Y-m-d'));
    }

    /**
     * @return iterable<array{string | int, string, string | null}>
     */
    public static function getYearlyNextRunDateWithEndProvider(): iterable
    {
        yield 'end date before the day' => ['2027-01-10', '2027-01-08 09:00', null];
        yield 'end date on the day' => ['2027-01-15', '2027-01-08 09:00', '2027-01-15'];
        yield 'last run is today' => ['2027-01-15', '2027-01-15 09:00', '2027-01-15'];
        yield 'last occurrence is today' => [2, '2027-01-15 09:00', '2027-01-15'];
        yield 'after the last occurrence' => [2, '2027-01-16 09:00', null];
    }

    /**
     * @param list<int> $months
     */
    #[DataProvider('getYearlyEndDateProvider')]
    public function testGetEndDateForYearlySchedule(string $dateStart, array $months, int $occurrences, string $expected): void
    {
        $recurringInvoice = new RecurringInvoice();
        $recurringInvoice->setDateStart(CarbonImmutable::parse($dateStart));

        $options = new RecurringOptions();
        $options->setRecurringInvoice($recurringInvoice);
        $options->setType(ScheduleRecurringType::YEARLY);
        $options->setDays($months);
        $options->setEndType(ScheduleEndType::AFTER);
        $options->setEndOccurrence($occurrences);

        $schedule = new RecurringSchedule('en', new MockClock($dateStart), new IdentityTranslator());

        self::assertSame($expected, $schedule->getEndDate($options)?->format('Y-m-d'));
    }

    /**
     * @return iterable<array{string, list<int>, int, string}>
     */
    public static function getYearlyEndDateProvider(): iterable
    {
        yield 'month before the start month' => ['2026-03-15', [1], 1, '2027-01-15'];
        yield 'months before and after the start month' => ['2026-03-15', [1, 7], 2, '2027-01-15'];
        yield 'more occurrences than months' => ['2026-03-15', [1, 3, 7], 4, '2027-03-15'];
        yield 'day missing from a short month' => ['2026-03-31', [2], 2, '2028-02-29'];
    }

    /**
     * @return iterable<array{string, list<int>, string, string}>
     */
    public static function getYearlyNextRunDateProvider(): iterable
    {
        yield 'before the day' => ['2026-01-15', [1], '2027-01-14 09:00', '2027-01-15'];
        yield 'on the day' => ['2026-01-15', [1], '2027-01-15 09:00', '2027-01-15'];
        yield 'after the day' => ['2026-01-15', [1], '2027-01-16 09:00', '2028-01-15'];
        yield 'next chosen month' => ['2026-01-15', [1, 7], '2027-01-16 09:00', '2027-07-15'];
        yield 'before the start date' => ['2027-01-15', [1, 7], '2026-07-15 09:00', '2027-01-15'];
        yield 'day missing from a short month' => ['2026-01-31', [2], '2027-01-31 09:00', '2027-02-28'];
        yield 'day missing from a short month in a leap year' => ['2026-01-31', [2], '2028-02-01 09:00', '2028-02-29'];
    }

    /**
     * @param list<int> $days
     */
    #[DataProvider('getFrequencyProvider')]
    public function testGetFrequency(ScheduleRecurringType $type, array $days, string $expected): void
    {
        $translator = new Translator('en');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__ . '/../../../../translations/messages.en.yml', 'en');

        $options = new RecurringOptions();
        $options->setType($type);
        $options->setDays($days);

        self::assertSame($expected, new RecurringSchedule(new MockClock('2024-01-01'), $translator)->getFrequency($options));
    }

    public function testDaysOfTheMonthArePlainNumbersInJapanese(): void
    {
        $translator = new Translator('ja');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', __DIR__ . '/../../../../translations/messages.ja.yml', 'ja');

        $options = new RecurringOptions();
        $options->setType(ScheduleRecurringType::MONTHLY);
        $options->setDays([1, 15]);

        self::assertSame('毎月1、15日', new RecurringSchedule(new MockClock('2024-01-01'), $translator)->getFrequency($options));
    }

    #[DataProvider('getWeekDays')]
    public function testWeeklyScheduleRunsOnTheDayTickedInTheForm(string $day, string $expectedDate): void
    {
        $options = new RecurringOptions();
        $options->setType(ScheduleRecurringType::WEEKLY);
        $options->setEndType(ScheduleEndType::NEVER);

        $choices = Forms::createFormFactory()
            ->create(RecurringScheduleType::class, $options)
            ->get('days')
            ->getConfig()
            ->getOption('choices');
        $options->setDays([$choices['invoice.recurring.days.' . $day]]);

        // 2024-01-01 is a Monday
        $schedule = new RecurringSchedule(new MockClock('2024-01-01'), new IdentityTranslator());

        self::assertSame($expectedDate, $schedule->getNextRunDate($options)?->format('Y-m-d'));

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id, array $parameters = []): string => $parameters['%days%'] ?? $id);

        self::assertSame('invoice.recurring.days.' . $day, new RecurringSchedule(new MockClock('2024-01-01'), $translator)->getFrequency($options));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function getWeekDays(): iterable
    {
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $i => $day) {
            yield $day => [$day, '2024-01-0' . ($i + 1)];
        }
    }

    /**
     * @return iterable<array{ScheduleRecurringType, list<int>, string}>
     */
    public static function getFrequencyProvider(): iterable
    {
        yield 'daily' => [ScheduleRecurringType::DAILY, [], 'Every day'];
        yield 'weekly' => [ScheduleRecurringType::WEEKLY, [0, 2, 4], 'Every Monday, Wednesday and Friday'];
        yield 'monthly' => [ScheduleRecurringType::MONTHLY, [1, 15], 'Every 1st and 15th of the month'];
        yield 'yearly' => [ScheduleRecurringType::YEARLY, [1], 'Every January'];
        yield 'weekly without days' => [ScheduleRecurringType::WEEKLY, [], ''];
    }

    /**
     * @return iterable<array{options: RecurringOptions, expected: string|null}>
     */
    public static function getEndDateDataProvider(): iterable
    {
        // DAILY
        yield 'daily schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2024-01-11',
        ];
        yield 'daily schedule ending on specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];
        yield 'never ending daily schedule' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::NEVER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);

                return $recurringOptions;
            })(),
            'expected' => null,
        ];

        // WEEKLY
        yield 'weekly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2024-03-04',
        ];
        yield 'weekly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => '2024-01-29',
        ];
        yield 'weekly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([0, 2, 4]);

                return $recurringOptions;
            })(),
            'expected' => '2024-01-22',
        ];
        yield 'weekly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];

        // MONTHLY
        yield 'monthly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2024-10-01',
        ];
        yield 'monthly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => '2024-05-01',
        ];
        yield 'monthly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([5, 15, 25]);

                return $recurringOptions;
            })(),
            'expected' => '2024-04-05',
        ];
        yield 'monthly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];

        // YEARLY
        yield 'yearly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => '2033-01-01',
        ];
        yield 'yearly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => '2028-01-01',
        ];
        yield 'yearly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([3, 6, 9]);

                return $recurringOptions;
            })(),
            'expected' => '2027-03-01',
        ];
        yield 'yearly schedule ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => '2024-01-15',
        ];
    }

    /**
     * @return iterable<array{options: RecurringOptions, expected: list<string>}>
     */
    public static function getOccurrencesProvider(): iterable
    {
        // DAILY
        yield 'daily schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-02',
                '2024-01-03',
                '2024-01-04',
                '2024-01-05',
                '2024-01-06',
                '2024-01-07',
                '2024-01-08',
                '2024-01-09',
                '2024-01-10',
            ],
        ];
        yield 'daily schedule ending on specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-02',
                '2024-01-03',
                '2024-01-04',
                '2024-01-05',
                '2024-01-06',
                '2024-01-07',
                '2024-01-08',
                '2024-01-09',
                '2024-01-10',
                '2024-01-11',
            ],
        ];
        yield 'never ending daily schedule' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::NEVER);
                $recurringOptions->setType(ScheduleRecurringType::DAILY);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-02',
                '2024-01-03',
                '2024-01-04',
                '2024-01-05',
                '2024-01-06',
                '2024-01-07',
                '2024-01-08',
                '2024-01-09',
                '2024-01-10',
            ],
        ];

        // WEEKLY
        yield 'weekly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setDays([0]);
                $recurringOptions->setEndOccurrence(10);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-08',
                '2024-01-15',
                '2024-01-22',
                '2024-01-29',
                '2024-02-05',
                '2024-02-12',
                '2024-02-19',
                '2024-02-26',
                '2024-03-04',
            ],
        ];
        yield 'weekly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setDays([3]);
                $recurringOptions->setEndOccurrence(5);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-04',
                '2024-01-11',
                '2024-01-18',
                '2024-01-25',
                '2024-02-01',
            ],
        ];
        yield 'weekly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([0, 2, 4]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-03',
                '2024-01-05',
                '2024-01-08',
                '2024-01-10',
                '2024-01-12',
                '2024-01-15',
                '2024-01-17',
                '2024-01-19',
                '2024-01-22',
            ],
        ];
        yield 'weekly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::WEEKLY);
                $recurringOptions->setDays([0, 2, 4]);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-03',
                '2024-01-05',
                '2024-01-08',
                '2024-01-10',
                '2024-01-12',
                '2024-01-15',
            ],
        ];

        // MONTHLY
        yield 'monthly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([1, 3, 5]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-01',
                '2024-01-03',
                '2024-01-05',
                '2024-02-01',
                '2024-02-03',
                '2024-02-05',
                '2024-03-01',
                '2024-03-03',
                '2024-03-05',
                '2024-04-01',
            ],
        ];
        yield 'monthly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(5);
                $recurringOptions->setDays([12, 22]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-12',
                '2024-01-22',
                '2024-02-12',
                '2024-02-22',
                '2024-03-12',
            ],
        ];
        yield 'monthly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([5, 15, 25]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-05',
                '2024-01-15',
                '2024-01-25',
                '2024-02-05',
                '2024-02-15',
                '2024-02-25',
                '2024-03-05',
                '2024-03-15',
                '2024-03-25',
                '2024-04-05',
            ],
        ];
        yield 'monthly schedule running on specific days, ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::MONTHLY);
                $recurringOptions->setDays([5, 15, 25]);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-01-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-01-05',
                '2024-01-15',
            ],
        ];

        // YEARLY
        yield 'yearly schedule ending after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([3, 10]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-03-01',
                '2024-10-01',
                '2025-03-01',
                '2025-10-01',
                '2026-03-01',
                '2026-10-01',
                '2027-03-01',
                '2027-10-01',
                '2028-03-01',
                '2028-10-01',
            ],
        ];
        yield 'yearly schedule ending after 5 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(5);
                $recurringOptions->setDays([3, 10]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-03-01',
                '2024-10-01',
                '2025-03-01',
                '2025-10-01',
                '2026-03-01',
            ],
        ];
        yield 'yearly schedule running on specific days after 10 occurrences' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::AFTER);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setEndOccurrence(10);
                $recurringOptions->setDays([3, 6, 9]);

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-03-01',
                '2024-06-01',
                '2024-09-01',
                '2025-03-01',
                '2025-06-01',
                '2025-09-01',
                '2026-03-01',
                '2026-06-01',
                '2026-09-01',
                '2027-03-01',
            ],
        ];
        yield 'yearly schedule ending on a specific date' => [
            'options' => (static function () {
                $recurringInvoice = new RecurringInvoice();
                $recurringInvoice->setDateStart(CarbonImmutable::parse('2024-01-01'));

                $recurringOptions = new RecurringOptions();
                $recurringOptions->setRecurringInvoice($recurringInvoice);

                $recurringOptions->setEndType(ScheduleEndType::ON);
                $recurringOptions->setType(ScheduleRecurringType::YEARLY);
                $recurringOptions->setDays([4]);
                $recurringOptions->setEndDate(CarbonImmutable::parse('2024-05-15'));

                return $recurringOptions;
            })(),
            'expected' => [
                '2024-04-01',
            ],
        ];
    }
}
