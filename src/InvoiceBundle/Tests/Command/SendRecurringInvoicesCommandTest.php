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

namespace SolidInvoice\InvoiceBundle\Tests\Command;

use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\CoreBundle\Test\Traits\ConsoleTesterTrait;
use SolidInvoice\CronBundle\Enum\ScheduleEndType;
use SolidInvoice\CronBundle\Enum\ScheduleRecurringType;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Command\SendRecurringInvoicesCommand;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\InvoiceBundle\Entity\RecurringOptions;
use SolidInvoice\InvoiceBundle\Enum\InvoiceStatus;
use SolidInvoice\InvoiceBundle\Enum\RecurringInvoiceStatus;
use SolidInvoice\InvoiceBundle\Test\Factory\InvoiceFactory;
use SolidInvoice\InvoiceBundle\Test\Factory\RecurringInvoiceFactory;
use SolidWorx\Platform\PlatformBundle\Console\IO;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Tester\Constraint\CommandIsSuccessful;
use Symfony\Component\Messenger\MessageBusInterface;
use function array_map;
use function rewind;
use function str_replace;
use function stream_get_contents;

#[CoversClass(SendRecurringInvoicesCommand::class)]
final class SendRecurringInvoicesCommandTest extends KernelTestCase
{
    use EnsureApplicationInstalled;
    use ClockSensitiveTrait;
    use ConsoleTesterTrait;

    public function testCommandExecutesSuccessfully(): void
    {
        $company1 = CompanyFactory::createOne();
        $company2 = CompanyFactory::createOne();

        // Create active recurring invoices
        $this->inCompany($company1, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $company1,
            'client' => ClientFactory::createOne(['company' => $company1]),
        ]));

        $this->inCompany($company2, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $company2,
            'client' => ClientFactory::createOne(['company' => $company2]),
        ]));

        // Create inactive recurring invoice (should not be processed)
        $this->inCompany($company1, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Complete,
            'company' => $company1,
            'client' => ClientFactory::createOne(['company' => $company1]),
        ]));

        $this->runTestCommand();
        self::assertThat($this->statusCode, new CommandIsSuccessful());
    }

    public function testCommandHandlesNoActiveRecurringInvoices(): void
    {
        // No active recurring invoices
        $company = CompanyFactory::createOne();

        $this->inCompany($company, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Complete,
            'company' => $company,
            'client' => ClientFactory::createOne(['company' => $company]),
        ]));

        $this->runTestCommand();
        self::assertThat($this->statusCode, new CommandIsSuccessful());
    }

    public function testCommandProcessesInvoicesFromMultipleCompanies(): void
    {
        $company1 = CompanyFactory::createOne();
        $company2 = CompanyFactory::createOne();
        $company3 = CompanyFactory::createOne();

        // Create one active recurring invoice per company
        $this->inCompany($company1, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $company1,
            'client' => ClientFactory::createOne(['company' => $company1]),
        ]));

        $this->inCompany($company2, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $company2,
            'client' => ClientFactory::createOne(['company' => $company2]),
        ]));

        $this->inCompany($company3, static fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $company3,
            'client' => ClientFactory::createOne(['company' => $company3]),
        ]));

        $this->runTestCommand();
        self::assertThat($this->statusCode, new CommandIsSuccessful());
    }

    #[DataProvider('getYearlyScheduleProvider')]
    public function testYearlyInvoiceIsCreatedOnceInItsMonth(string $dateStart, ?int $endOccurrence): void
    {
        $this->inCompany($this->company, fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $this->company,
            'client' => ClientFactory::createOne(['company' => $this->company]),
            'dateStart' => CarbonImmutable::parse($dateStart),
            'recurringOptions' => new RecurringOptions()
                ->setType(ScheduleRecurringType::YEARLY)
                ->setDays([1])
                ->setEndType($endOccurrence === null ? ScheduleEndType::NEVER : ScheduleEndType::AFTER)
                ->setEndOccurrence($endOccurrence),
        ]));

        try {
            for ($now = CarbonImmutable::parse('2027-01-01 09:00'); $now->year === 2027 && $now->month === 1; $now = $now->addDay()) {
                self::mockTime($now);
                CarbonImmutable::setTestNow($now);

                $this->runTestCommand();
                self::assertThat($this->statusCode, new CommandIsSuccessful());
            }
        } finally {
            CarbonImmutable::setTestNow();
        }

        $invoiceDates = $this->inCompany($this->company, static fn () => array_map(
            static fn (Invoice $invoice): string => $invoice->getInvoiceDate()->format('Y-m-d'),
            InvoiceFactory::all(),
        ));

        self::assertSame(['2027-01-15'], $invoiceDates);
    }

    /**
     * @return iterable<array{string, int | null}>
     */
    public static function getYearlyScheduleProvider(): iterable
    {
        yield 'never ends' => ['2026-01-15', null];
        yield 'starts after its month and ends after one occurrence' => ['2026-03-15', 1];
    }

    public function testLastInvoiceIsTriedAgainOnTheSameDay(): void
    {
        $recurringInvoice = $this->inCompany($this->company, fn () => RecurringInvoiceFactory::createOne([
            'status' => RecurringInvoiceStatus::Active,
            'company' => $this->company,
            'client' => ClientFactory::createOne(['company' => $this->company]),
            'dateStart' => CarbonImmutable::parse('2027-01-15'),
            'recurringOptions' => new RecurringOptions()
                ->setType(ScheduleRecurringType::YEARLY)
                ->setDays([1])
                ->setEndType(ScheduleEndType::AFTER)
                ->setEndOccurrence(1),
        ]));

        $failingBus = $this->createStub(MessageBusInterface::class);
        $failingBus->method('dispatch')->willThrowException(new RuntimeException('Unable to create the invoice'));

        try {
            foreach (['09:00' => $failingBus, '10:00' => null, '11:00' => null] as $time => $bus) {
                $now = CarbonImmutable::parse('2027-01-15 ' . $time);
                self::mockTime($now);
                CarbonImmutable::setTestNow($now);

                $this->runTestCommand($bus);
                self::assertThat($this->statusCode, new CommandIsSuccessful());
            }
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->inCompany($this->company, static function () use ($recurringInvoice): void {
            self::assertCount(1, InvoiceFactory::all());
            self::assertSame(RecurringInvoiceStatus::Complete, RecurringInvoiceFactory::find($recurringInvoice->getId())->getStatus());
        });
    }

    /**
     * @param list<int> $months
     */
    #[DataProvider('getEndingScheduleProvider')]
    public function testScheduleThatEndsDoesNotStopTheNextCompany(array $months, int $expectedInvoices): void
    {
        $nextCompany = CompanyFactory::createOne();
        $schedules = [
            [$this->company, new RecurringOptions()->setType(ScheduleRecurringType::YEARLY)->setDays($months)->setEndType(ScheduleEndType::ON)->setEndDate(CarbonImmutable::parse('2027-01-15'))],
            [$nextCompany, new RecurringOptions()->setType(ScheduleRecurringType::YEARLY)->setDays([1])->setEndType(ScheduleEndType::NEVER)],
        ];

        foreach ($schedules as [$company, $recurringOptions]) {
            $this->inCompany($company, static fn () => RecurringInvoiceFactory::createOne([
                'status' => RecurringInvoiceStatus::Active,
                'company' => $company,
                'client' => ClientFactory::createOne(['company' => $company]),
                'dateStart' => CarbonImmutable::parse('2026-01-15'),
                'recurringOptions' => $recurringOptions,
            ]));
        }

        $now = CarbonImmutable::parse('2027-01-15 09:00');
        self::mockTime($now);
        CarbonImmutable::setTestNow($now);

        try {
            $this->runTestCommand();
        } finally {
            CarbonImmutable::setTestNow();
        }

        $invoices = $this->inCompany($this->company, static fn () => InvoiceFactory::all());
        self::assertCount($expectedInvoices, $invoices);

        $nextInvoices = $this->inCompany($nextCompany, static fn () => InvoiceFactory::all());
        self::assertCount(1, $nextInvoices);
        self::assertSame(InvoiceStatus::Pending, $nextInvoices[0]->getStatus());
    }

    /**
     * @return iterable<array{list<int>, int}>
     */
    public static function getEndingScheduleProvider(): iterable
    {
        yield 'last invoice is due' => [[1], 1];
        yield 'no invoice is due' => [[7], 0];
    }

    private function runTestCommand(?MessageBusInterface $bus = null): string
    {
        $application = new Application(self::bootKernel());

        if ($bus instanceof MessageBusInterface) {
            self::getContainer()->set('messenger.bus.default', $bus);
        }

        /** @var LazyCommand $lazyCommand */
        $lazyCommand = $application->find('solidinvoice:recurring:send-invoices');

        /** @var SendRecurringInvoicesCommand $command */
        $command = $lazyCommand->getCommand();
        $this->initOutput([]);
        $this->input = new ArrayInput([]);
        $this->input->setStream(self::createStream([]));

        $command->setIo(new IO($this->input, $this->output));

        $this->statusCode = $command->run($this->input, $this->output);

        rewind($this->output->getStream());

        $display = stream_get_contents($this->output->getStream());
        return str_replace(\PHP_EOL, "\n", $display);
    }
}
