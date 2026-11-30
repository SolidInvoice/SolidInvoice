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

namespace SolidInvoice\MailerBundle\Transport;

use Mailkube\Client;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use SolidInvoice\CoreBundle\SolidInvoiceCoreBundle;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;
use Symfony\Component\Mailer\Transport\AbstractTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * @see \SolidInvoice\MailerBundle\Tests\Transport\MailkubeTransportFactoryTest
 */
final class MailkubeTransportFactory extends AbstractTransportFactory
{
    public function __construct(
        ?EventDispatcherInterface $dispatcher = null,
        ?HttpClientInterface $client = null,
        ?LoggerInterface $logger = null,
        private readonly string $userAgentSuffix = 'solidinvoice/' . SolidInvoiceCoreBundle::VERSION,
    ) {
        parent::__construct($dispatcher, $client, $logger);
    }

    public function create(Dsn $dsn): TransportInterface
    {
        if ('mailkube+api' !== $dsn->getScheme()) {
            throw new UnsupportedSchemeException($dsn, 'mailkube', $this->getSupportedSchemes());
        }

        $http = new Psr18Client($this->client);

        return new MailkubeApiTransport(
            new Client(
                apiKey: $this->getUser($dsn),
                httpClient: $http,
                requestFactory: $http,
                streamFactory: $http,
                logger: $this->logger,
                userAgentSuffix: $this->userAgentSuffix,
            ),
            $this->dispatcher,
            $this->logger,
        );
    }

    /**
     * @return list<string>
     */
    protected function getSupportedSchemes(): array
    {
        return ['mailkube+api'];
    }
}
