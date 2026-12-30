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

namespace SolidInvoice\CoreBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use function sprintf;

#[Group('functional')]
final class PageHeaderTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    #[DataProvider('listPages')]
    public function testListPageHeader(string $url, string $title, string $button, string $buttonUrl): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);
        $client->request(Request::METHOD_GET, $url);

        self::assertResponseIsSuccessful();
        self::assertPageTitleSame($title . ' · SolidInvoice');
        self::assertSelectorTextSame('.page-header .page-title', $title);
        self::assertSelectorTextSame(sprintf('.page-header .btn-list a[href="%s"]', $buttonUrl), $button);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function listPages(): iterable
    {
        yield 'clients' => ['/clients/', 'Clients', 'Create Client', '/clients/add'];
        yield 'invoices' => ['/invoices/', 'Invoices', 'Create Invoice', '/invoices/create'];
        yield 'recurring invoices' => ['/invoices/recurring', 'Recurring Invoices', 'Create Recurring Invoice', '/invoices/recurring/create'];
        yield 'quotes' => ['/quotes/', 'Quotes', 'Create Quote', '/quotes/create'];
        yield 'products' => ['/products/', 'Products', 'Add Product', '/products/add'];
        yield 'tax rates' => ['/tax/rates', 'Tax Rates', 'Add Tax Rate', '/tax/rates/add'];
        yield 'users' => ['/users', 'Users', 'Invite User', '/users/invite'];
        yield 'custom fields' => ['/settings/custom-fields', 'Custom fields', 'Add field', '/settings/custom-fields/new'];
    }
}
