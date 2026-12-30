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

namespace SolidInvoice\McpBundle\Tests\Functional;

use Mcp\Capability\Registry;
use Mcp\Capability\Registry\ReferenceHandler;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Handler\Request\CallToolHandler;
use Mcp\Server\Session\InMemorySessionStore;
use Mcp\Server\Session\Session;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\CronBundle\Enum\ScheduleEndType;
use SolidInvoice\CronBundle\Enum\ScheduleRecurringType;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Entity\RecurringInvoice;
use SolidInvoice\InvoiceBundle\Enum\PaymentTerms;
use SolidInvoice\InvoiceBundle\Mcp\RecurringInvoiceReadTools;
use SolidInvoice\InvoiceBundle\Mcp\RecurringInvoiceWriteTools;
use SolidInvoice\McpBundle\Security\McpOAuthAuthenticator;
use SolidInvoice\McpBundle\Security\McpScope;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Ulid;

#[Group('functional')]
final class RecurringInvoiceCreateTest extends KernelTestCase
{
    use EnsureApplicationInstalled;

    public function testCreateMonthlyRecurringInvoice(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $client = ClientFactory::createOne([
            'company' => $this->company,
            'currencyCode' => 'USD',
            'paymentTerms' => PaymentTerms::Net45,
        ]);

        $tool = self::getContainer()->get(RecurringInvoiceWriteTools::class);
        self::assertInstanceOf(RecurringInvoiceWriteTools::class, $tool);

        $result = $tool->createRecurringInvoice(
            client_id: $client->getId()
                ->toBase58(),
            lines: [['description' => 'Monthly retainer', 'price' => '2500', 'qty' => 1]],
            date_start: '2026-05-01',
            schedule: [
                'type' => 'monthly',
                'end_type' => 'after',
                'end_occurrence' => 12,
            ],
            terms: 'Monthly billing',
        );

        self::assertSame('2500.00', $result->total);
        self::assertSame(ScheduleRecurringType::MONTHLY, $result->schedule->type);
        // No payment_terms passed, so the client's own terms apply.
        self::assertSame(PaymentTerms::Net45, $result->payment_terms);
        self::assertSame(ScheduleEndType::AFTER, $result->schedule->end_type);
        self::assertSame(12, $result->schedule->end_occurrence);
        self::assertSame('2026-05-01', substr((string) $result->date_start, 0, 10));

        $recurring = self::getContainer()->get('doctrine')->getRepository(RecurringInvoice::class)->find(Ulid::fromString((string) $result->id));
        self::assertInstanceOf(RecurringInvoice::class, $recurring);
        self::assertSame($this->company->getId()->toBase58(), $recurring->getCompany()->getId()->toBase58());
    }

    public function testCreateRecurringWithEndTypeNever(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $client = ClientFactory::createOne(['company' => $this->company]);

        $tool = self::getContainer()->get(RecurringInvoiceWriteTools::class);
        self::assertInstanceOf(RecurringInvoiceWriteTools::class, $tool);

        $result = $tool->createRecurringInvoice(
            client_id: $client->getId()
                ->toBase58(),
            lines: [['description' => 'Weekly cleanup', 'price' => '50', 'qty' => 1]],
            date_start: '2026-04-30',
            schedule: ['type' => 'weekly', 'end_type' => 'never'],
        );

        self::assertSame(ScheduleRecurringType::WEEKLY, $result->schedule->type);
        self::assertSame(ScheduleEndType::NEVER, $result->schedule->end_type);
        self::assertNull($result->schedule->end_date);
        self::assertNull($result->schedule->end_occurrence);
    }

    public function testCreateRecurringRejectsInvalidScheduleType(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $client = ClientFactory::createOne(['company' => $this->company]);

        $tool = self::getContainer()->get(RecurringInvoiceWriteTools::class);
        self::assertInstanceOf(RecurringInvoiceWriteTools::class, $tool);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('Invalid schedule.type');

        $tool->createRecurringInvoice(
            client_id: $client->getId()
                ->toBase58(),
            lines: [['description' => 'Bad', 'price' => '0.01', 'qty' => 1]],
            date_start: '2026-05-01',
            schedule: ['type' => 'hourly'],
        );
    }

    public function testCreateRecurringRequiresEndDateWhenEndTypeIsOn(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $client = ClientFactory::createOne(['company' => $this->company]);

        $tool = self::getContainer()->get(RecurringInvoiceWriteTools::class);
        self::assertInstanceOf(RecurringInvoiceWriteTools::class, $tool);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('end_date');

        $tool->createRecurringInvoice(
            client_id: $client->getId()
                ->toBase58(),
            lines: [['description' => 'Lines', 'price' => '1', 'qty' => 1]],
            date_start: '2026-05-01',
            schedule: ['type' => 'monthly', 'end_type' => 'on'],
        );
    }

    public function testListRecurringInvoicesReturnsEmptyByDefault(): void
    {
        $this->activateScopes([McpScope::Read->value]);

        $tool = self::getContainer()->get(RecurringInvoiceReadTools::class);
        self::assertInstanceOf(RecurringInvoiceReadTools::class, $tool);

        $result = $tool->listRecurringInvoices();

        self::assertSame([], $result->results);
        self::assertSame(0, $result->total);
        self::assertSame('{"results":[],"page":1,"items_per_page":25,"total":0}', json_encode($result));
    }

    public function testCreateRecurringReadOnlyRejected(): void
    {
        $this->activateScopes([McpScope::Read->value]);

        $client = ClientFactory::createOne(['company' => $this->company]);

        $tool = self::getContainer()->get(RecurringInvoiceWriteTools::class);
        self::assertInstanceOf(RecurringInvoiceWriteTools::class, $tool);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessageIsOrContains('mcp:write');

        $tool->createRecurringInvoice(
            client_id: $client->getId()
                ->toBase58(),
            lines: [['description' => 'x', 'price' => '0.01', 'qty' => 1]],
            date_start: '2026-05-01',
            schedule: ['type' => 'monthly'],
        );
    }

    /**
     * Goes through the SDK's handler, which checks the arguments against the published input schema.
     *
     * @see https://github.com/SolidInvoice/SolidInvoice/issues/3264
     *
     * @param array<string, mixed> $schedule
     */
    #[TestWith([['type' => 'daily']])]
    #[TestWith([['type' => 'weekly', 'days' => [0, 4], 'end_type' => 'never']])]
    #[TestWith([['type' => 'monthly', 'days' => [1, 15], 'end_type' => 'after', 'end_occurrence' => 12]])]
    #[TestWith([['type' => 'yearly', 'days' => [6], 'end_type' => 'on', 'end_date' => '2099-06-30']])]
    public function testToolCallAcceptsAScheduleObject(array $schedule): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $response = $this->callTool($schedule);

        self::assertInstanceOf(Response::class, $response, $response instanceof Error ? $response->message : '');
        self::assertInstanceOf(CallToolResult::class, $response->result);
        self::assertFalse($response->result->isError, json_encode($response->result, JSON_THROW_ON_ERROR));
        self::assertSame($schedule['type'], $response->result->structuredContent['schedule']['type'] ?? null);
    }

    public function testToolCallRejectsAScheduleList(): void
    {
        $this->activateScopes([McpScope::Write->value]);

        $response = $this->callTool([['type' => 'monthly']]);

        self::assertInstanceOf(Error::class, $response);
        self::assertStringContainsString('/schedule', $response->message);
    }

    /**
     * @param array<mixed> $schedule
     *
     * @return Response<mixed>|Error
     */
    private function callTool(array $schedule): Response | Error
    {
        self::getContainer()->get('mcp.server.solidinvoice');
        $registry = self::getContainer()->get('mcp.server.solidinvoice.registry');
        self::assertInstanceOf(Registry::class, $registry);

        $request = CallToolRequest::fromArray(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'create_recurring_invoice',
            'arguments' => [
                'client_id' => ClientFactory::createOne(['company' => $this->company])->getId()->toBase58(),
                'lines' => [['description' => 'Retainer', 'price' => '50', 'qty' => 1]],
                'date_start' => '2026-05-01',
                'schedule' => $schedule,
            ],
        ]]);

        return new CallToolHandler($registry, new ReferenceHandler(self::getContainer()))
            ->handle($request, new Session(new InMemorySessionStore()));
    }

    /**
     * @param list<string> $scopes
     */
    private function activateScopes(array $scopes): void
    {
        $container = self::getContainer();

        $stack = $container->get(RequestStack::class);
        self::assertInstanceOf(RequestStack::class, $stack);

        while ($stack->getMainRequest() instanceof Request) {
            $stack->pop();
        }

        $request = new Request();
        $request->attributes->set(McpOAuthAuthenticator::ATTR_SCOPES, $scopes);

        $stack->push($request);

        $selector = $container->get(CompanySelector::class);
        self::assertInstanceOf(CompanySelector::class, $selector);
        $selector->switchCompany($this->company->getId());
    }
}
