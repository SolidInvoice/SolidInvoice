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

namespace SolidInvoice\MailerBundle\Tests\DependencyInjection;

use Matthias\SymfonyDependencyInjectionTest\PhpUnit\AbstractExtensionTestCase;
use SolidInvoice\MailerBundle\DependencyInjection\SolidInvoiceMailerExtension;
use SolidInvoice\MailerBundle\Transport\MailkubeTransportFactory;
use Symfony\Component\DependencyInjection\Reference;

final class SolidInvoiceMailerExtensionTest extends AbstractExtensionTestCase
{
    /**
     * @return SolidInvoiceMailerExtension[]
     */
    protected function getContainerExtensions(): array
    {
        return [new SolidInvoiceMailerExtension()];
    }

    public function testTheMailkubeFactoryIsAMailerTransportFactory(): void
    {
        $this->load();

        $this->assertContainerBuilderHasServiceDefinitionWithTag(MailkubeTransportFactory::class, 'mailer.transport_factory');
        $this->assertContainerBuilderHasServiceDefinitionWithTag(MailkubeTransportFactory::class, 'monolog.logger', ['channel' => 'mailer']);
        $this->assertContainerBuilderHasServiceDefinitionWithArgument(MailkubeTransportFactory::class, 0, new Reference('event_dispatcher'));
        $this->assertContainerBuilderHasServiceDefinitionWithArgument(MailkubeTransportFactory::class, 3, '%env(SOLIDINVOICE_MAILKUBE_USER_AGENT)%');
    }
}
