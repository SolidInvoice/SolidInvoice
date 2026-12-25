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

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('functional')]
final class InterfaceLanguageTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    #[TestWith(['ar', 'ar', 'rtl', 'الفواتير'])]
    #[TestWith(['pt_BR', 'pt-BR', 'ltr', 'Faturas'])]
    #[TestWith(['zh_CN', 'zh-CN', 'ltr', '账单'])]
    public function testPagesFollowTheLanguagePreference(string $locale, string $tag, string $direction, string $invoices): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company], 'locale' => $locale]);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);

        $html = $client->request(Request::METHOD_GET, '/dashboard')->filter('html');

        self::assertResponseIsSuccessful();
        self::assertSame($tag, $html->attr('lang'));
        self::assertSame($direction, $html->attr('dir') ?? 'ltr');
        self::assertStringContainsString($invoices, $html->text());
    }
}
