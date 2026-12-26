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

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\Registration\UserRegistrar;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Opening a reset link verifies the account's address, so a link must not outlive the address it was sent to.
 */
final class ResetLinkAfterEmailChangeTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function changes(): iterable
    {
        yield 'another address' => ['someone.else@solidinvoice.co', false];
        yield 'same address' => ['owner@solidinvoice.co', true];
    }

    #[DataProvider('changes')]
    public function testAResetLinkOnlyWorksForTheAddressItWasSentTo(string $email, bool $works): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();

        $user = self::getContainer()->get(UserRegistrar::class)->register('owner@solidinvoice.co', 'password', SignupMethod::Registration);
        $token = self::getContainer()->get(ResetPasswordHelperInterface::class)->generateResetToken($user)->getToken();

        $user->setEmail($email)->setFirstName('Changed');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->followRedirects();
        $client->request('GET', '/reset-password/reset/' . $token);

        self::assertSame($works ? '/reset-password/reset' : '/reset-password', $client->getRequest()->getPathInfo());
    }
}
