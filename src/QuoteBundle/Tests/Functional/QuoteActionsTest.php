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

namespace SolidInvoice\QuoteBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\ClientBundle\Test\Factory\ClientFactory;
use SolidInvoice\ClientBundle\Test\Factory\ContactFactory;
use SolidInvoice\CoreBundle\Company\CompanySelector;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\QuoteBundle\Email\QuoteEmail;
use SolidInvoice\QuoteBundle\Entity\Quote;
use SolidInvoice\QuoteBundle\Enum\QuoteStatus;
use SolidInvoice\QuoteBundle\Test\Factory\QuoteFactory;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\RawMessage;

/**
 * Workflow transitions, sending and cloning change data, so they only run from the buttons
 * on the quote's own page: a POST with that page's token.
 *
 * @see \SolidInvoice\QuoteBundle\Action\Transition
 * @see \SolidInvoice\QuoteBundle\Action\Transition\Send
 * @see \SolidInvoice\QuoteBundle\Action\CloneQuote
 */
final class QuoteActionsTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private KernelBrowser $browser;

    protected function setUp(): void
    {
        parent::setUp();

        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        self::getContainer()->get(CompanySelector::class)->switchCompany($this->company->getId());

        $user = UserFactory::createOne(['companies' => [$this->company]]);
        self::assertInstanceOf(User::class, $user);
        $this->browser->loginUser($user);
    }

    #[DataProvider('actionProvider')]
    public function testActionNeedsAPost(string $path): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);

        $this->browser->request(Request::METHOD_GET, sprintf($path, $quote->getId()));

        self::assertSame([QuoteStatus::Pending], $this->quoteStatuses());
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        self::assertSame(0, $this->rowCount('invoices'));
    }

    #[DataProvider('actionProvider')]
    public function testActionNeedsAValidToken(string $path): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);

        $this->browser->request(Request::METHOD_POST, sprintf($path, $quote->getId()), ['_token' => 'wrong']);

        self::assertResponseRedirects('/quotes/view/' . $quote->getId());
        self::assertSame(0, $this->quoteEmailCount());
        self::assertSame([QuoteStatus::Pending], $this->quoteStatuses());
        self::assertSame(0, $this->rowCount('invoices'));

        $this->browser->followRedirect();
        self::assertSelectorTextContains('body', 'Invalid CSRF token');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actionProvider(): iterable
    {
        yield 'accept' => ['/quotes/action/accept/%s'];
        yield 'send' => ['/quotes/action/send/%s'];
        yield 'clone' => ['/quotes/clone/%s'];
    }

    #[DataProvider('buttonProvider')]
    public function testButtonAppliesTheTransition(QuoteStatus $from, string $action, QuoteStatus $to): void
    {
        $quote = $this->createQuote($from);

        $this->press($quote, '/quotes/action/' . $action . '/' . $quote->getId());

        self::assertResponseRedirects();
        self::assertSame([$to], $this->quoteStatuses());
        self::assertSame($to === QuoteStatus::Accepted ? 1 : 0, $this->rowCount('invoices'));
    }

    /**
     * @return iterable<string, array{QuoteStatus, string, QuoteStatus}>
     */
    public static function buttonProvider(): iterable
    {
        yield 'publish' => [QuoteStatus::Draft, 'publish', QuoteStatus::Pending];
        yield 'publish and send' => [QuoteStatus::Draft, 'send', QuoteStatus::Pending];
        yield 'accept' => [QuoteStatus::Pending, 'accept', QuoteStatus::Accepted];
        yield 'decline' => [QuoteStatus::Pending, 'decline', QuoteStatus::Declined];
        yield 'cancel' => [QuoteStatus::Pending, 'cancel', QuoteStatus::Cancelled];
        yield 'reopen' => [QuoteStatus::Cancelled, 'reopen', QuoteStatus::Draft];
        yield 'archive' => [QuoteStatus::Cancelled, 'archive', QuoteStatus::Archived];
    }

    public function testSendButton(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);

        $this->press($quote, '/quotes/action/send/' . $quote->getId());

        self::assertResponseRedirects('/quotes/view/' . $quote->getId());
        self::assertSame(1, $this->quoteEmailCount());
    }

    public function testCloneButton(): void
    {
        $quote = $this->createQuote(QuoteStatus::Pending);

        $this->press($quote, '/quotes/clone/' . $quote->getId());

        self::assertResponseRedirects();
        self::assertSame(2, $this->rowCount('quotes'));
    }

    private function press(Quote $quote, string $action): void
    {
        $crawler = $this->browser->request(Request::METHOD_GET, '/quotes/view/' . $quote->getId());
        self::assertResponseIsSuccessful();

        $form = $crawler->filter(sprintf('button[formaction="%s"]', $action))->form();
        self::assertSame(Request::METHOD_POST, $form->getMethod());

        $this->browser->submit($form);
    }

    private function createQuote(QuoteStatus $status): Quote
    {
        $client = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'USD']);

        return QuoteFactory::createOne([
            'company' => $this->company,
            'client' => $client,
            'status' => $status,
            'users' => [ContactFactory::createOne(['client' => $client, 'company' => $this->company])],
        ]);
    }

    /**
     * @return list<QuoteStatus>
     */
    private function quoteStatuses(): array
    {
        return array_map(
            QuoteStatus::from(...),
            self::getContainer()->get('doctrine')->getConnection()->fetchFirstColumn('SELECT status FROM quotes'),
        );
    }

    private function quoteEmailCount(): int
    {
        return count(array_filter(self::getMailerMessages(), static fn (RawMessage $message): bool => $message instanceof QuoteEmail));
    }

    private function rowCount(string $table): int
    {
        return (int) self::getContainer()->get('doctrine')->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }
}
