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

namespace SolidInvoice\UserBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

#[Group('functional')]
final class PreferencesTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testAUserSavesTheirTimezoneAndLanguage(): void
    {
        $user = UserFactory::createOne([
            'companies' => [$this->company],
            'email' => 'jane@solidinvoice.co',
            'firstName' => 'Test',
            'lastName' => 'User',
        ]);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);

        $crawler = $client->request(Request::METHOD_GET, '/profile/preferences');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.swp-settings-nav a.active[href="/profile/preferences"]');

        $form = $crawler->filter('form[name="preferences"]')->form([
            'preferences[timezone]' => 'America/New_York',
            'preferences[locale]' => 'en',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/profile/preferences');

        $saved = self::getContainer()->get('doctrine')->getRepository(User::class)->findOneBy(['email' => 'jane@solidinvoice.co']);

        self::assertInstanceOf(User::class, $saved);
        self::assertSame('America/New_York', $saved->getTimezone());
        self::assertSame('en', $saved->getLocale());
    }
}
