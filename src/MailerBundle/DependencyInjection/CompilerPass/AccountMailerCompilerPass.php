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

namespace SolidInvoice\MailerBundle\DependencyInjection\CompilerPass;

use SolidInvoice\MailerBundle\Mailer\AccountMailer;
use SolidInvoice\MailerBundle\Mailer\InvitationMailer;
use SolidWorx\Platform\PlatformBundle\Security\EmailVerification\EmailVerifier;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordMailer;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationMailer as PlatformInvitationMailer;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * @see \SolidInvoice\MailerBundle\Tests\DependencyInjection\CompilerPass\AccountMailerCompilerPassTest
 */
final class AccountMailerCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        $mailer = new Reference(AccountMailer::class);

        // Not checked for existence: if one is renamed, the build has to fail instead of using the company's server.
        $container->getDefinition(ResetPasswordMailer::class)->setArgument('$mailer', $mailer);
        $container->getDefinition('scheb_two_factor.security.email.symfony_auth_code_mailer')->replaceArgument(0, $mailer);

        $container->getDefinition(PlatformInvitationMailer::class)->setArgument('$mailer', new Reference(InvitationMailer::class));

        // The platform removes it while email verification is off.
        if ($container->getParameter('solidworx_platform.security.email_verification.enabled') === true) {
            $container->getDefinition(EmailVerifier::class)->setArgument('$mailer', $mailer);
        }
    }
}
