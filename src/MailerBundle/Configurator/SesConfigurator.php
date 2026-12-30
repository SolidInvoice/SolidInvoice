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

namespace SolidInvoice\MailerBundle\Configurator;

use SolidInvoice\MailerBundle\Form\Type\TransportConfig\SesTransportConfigType;
use Symfony\Component\Mailer\Transport\Dsn;

/**
 * @see \SolidInvoice\MailerBundle\Tests\Configurator\SesConfiguratorTest
 */
final class SesConfigurator implements ConfiguratorInterface
{
    public function getForm(): string
    {
        return SesTransportConfigType::class;
    }

    public function getName(): string
    {
        return 'Amazon SES';
    }

    /**
     * @param array<string, mixed> $config
     */
    public function configure(array $config): Dsn
    {
        $options = isset($config['region']) ? ['region' => $config['region']] : [];

        return new Dsn('ses+api', 'default', $config['accessKey'], $config['accessSecret'], options: $options);
    }
}
