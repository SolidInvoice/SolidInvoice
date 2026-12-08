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

namespace SolidInvoice\SettingsBundle\Tests\Action\CustomField;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidInvoice\CoreBundle\Repository\CustomFieldRepository;
use SolidInvoice\CoreBundle\Repository\CustomFieldValueRepository;
use SolidInvoice\SaasBundle\Feature\Feature;
use SolidInvoice\SettingsBundle\Action\CustomField\IndexAction;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

#[CoversClass(IndexAction::class)]
final class IndexActionTest extends TestCase
{
    public function testRendersGatedTemplateWhenCustomFieldsFeatureIsDisabled(): void
    {
        $featureGate = $this->createMock(FeatureGate::class);
        $featureGate->method('isEnabled')
            ->with(Feature::CustomFields->value)
            ->willReturn(false);

        $fields = $this->createStub(CustomFieldRepository::class);
        $values = $this->createStub(CustomFieldValueRepository::class);

        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())
            ->method('render')
            ->with('@SolidInvoiceSettings/CustomField/gated.html.twig')
            ->willReturn('');

        $container = new Container();
        $container->set('twig', $twig);

        $action = new IndexAction($fields, $values, $featureGate);
        $action->setContainer($container);

        $response = $action();

        self::assertInstanceOf(Response::class, $response);
    }

    public function testRendersIndexTemplateWhenCustomFieldsFeatureIsEnabled(): void
    {
        $featureGate = $this->createMock(FeatureGate::class);
        $featureGate->method('isEnabled')
            ->with(Feature::CustomFields->value)
            ->willReturn(true);

        $fields = $this->createStub(CustomFieldRepository::class);
        $fields->method('findByTargetOrdered')->willReturn([]);

        $values = $this->createStub(CustomFieldValueRepository::class);

        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())
            ->method('render')
            ->with('@SolidInvoiceSettings/CustomField/index.html.twig', $this->isType('array'))
            ->willReturn('');

        $container = new Container();
        $container->set('twig', $twig);

        $action = new IndexAction($fields, $values, $featureGate);
        $action->setContainer($container);

        $response = $action();

        self::assertInstanceOf(Response::class, $response);
    }

    public function testIndexTemplateDataIncludesAllCustomFieldTargets(): void
    {
        $featureGate = $this->createMock(FeatureGate::class);
        $featureGate->method('isEnabled')
            ->with(Feature::CustomFields->value)
            ->willReturn(true);

        $fields = $this->createStub(CustomFieldRepository::class);
        $fields->method('findByTargetOrdered')->willReturn([]);

        $values = $this->createStub(CustomFieldValueRepository::class);

        $capturedData = null;
        $twig = $this->createMock(Environment::class);
        $twig->method('render')
            ->with('@SolidInvoiceSettings/CustomField/index.html.twig', $this->callback(static function (array $data) use (&$capturedData): bool {
                $capturedData = $data;

                return true;
            }))
            ->willReturn('');

        $container = new Container();
        $container->set('twig', $twig);

        $action = new IndexAction($fields, $values, $featureGate);
        $action->setContainer($container);

        $action();

        self::assertIsArray($capturedData);
        self::assertArrayHasKey('client', $capturedData);
        self::assertArrayHasKey('contact', $capturedData);
        self::assertArrayHasKey('invoice', $capturedData);
        self::assertArrayHasKey('quote', $capturedData);
    }
}
