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

namespace SolidInvoice\MailerBundle\Tests\DependencyInjection\CompilerPass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\MailerBundle\DependencyInjection\CompilerPass\AccountMailerCompilerPass;
use SolidInvoice\MailerBundle\Mailer\AccountMailer;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(AccountMailerCompilerPass::class)]
final class AccountMailerCompilerPassTest extends TestCase
{
    public function testVerificationLinksUseTheAccountMailer(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('solidworx_platform.security.email_verification.enabled', true);
        $container->register(ResetPasswordMailer::class);
        $container->register(EmailVerifier::class);
        $container->register(InvitationMailer::class);
        $container->register('scheb_two_factor.security.email.symfony_auth_code_mailer')->setArguments([new Reference('mailer.mailer')]);

        new AccountMailerCompilerPass()->process($container);

        $expected = new Reference(AccountMailer::class);
        self::assertEquals($expected, $container->getDefinition(EmailVerifier::class)->getArgument('$mailer'));
        self::assertEquals($expected, $container->getDefinition(ResetPasswordMailer::class)->getArgument('$mailer'));
        self::assertEquals($expected, $container->getDefinition('scheb_two_factor.security.email.symfony_auth_code_mailer')->getArgument(0));
    }
}
