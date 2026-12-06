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
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Self-hosted mode: the picker and its previews no longer live in the SaaS bundle.
 */
#[Group('functional')]
final class TemplatePickerTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    public function testPreviewRouteRendersSelfHosted(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);

        $client->request(Request::METHOD_GET, '/templates/preview/modern');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('INV-2025-0042', (string) $client->getResponse()->getContent());
    }

    public function testSettingsShowsThePickerSelfHosted(): void
    {
        $user = UserFactory::createOne(['companies' => [$this->company]]);

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);

        $client->request(Request::METHOD_GET, '/settings?section=design');

        self::assertResponseIsSuccessful();
        // The default plus the eight shipped designs.
        self::assertSelectorCount(9, '.template-picker input[type="radio"]');
    }
}
