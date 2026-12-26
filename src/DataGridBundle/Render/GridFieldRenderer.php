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

namespace SolidInvoice\DataGridBundle\Render;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use SolidInvoice\DataGridBundle\GridBuilder\Column\Column;
use SolidInvoice\DataGridBundle\GridBuilder\Formatter\ColumnFormatter;
use Symfony\Component\PropertyAccess\Exception\NoSuchPropertyException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\SyntaxError;
use Twig\Markup;

class GridFieldRenderer
{
    public function __construct(
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly ColumnFormatter $columnFormatter,
        private readonly TranslatorInterface $translator,
        private readonly RouterInterface $router,
        private readonly Environment $twig,
    ) {
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws LoaderError
     * @throws SyntaxError
     */
    public function render(Column $column, object $entity): Markup
    {
        try {
            $value = $this->propertyAccessor->getValue($entity, $column->getField());
        } catch (NoSuchPropertyException) {
            $value = $entity;
        }

        $value = $this->columnFormatter->format($column, $column->getFormatValue()($value, $entity));

        if ($value instanceof TranslatableInterface) {
            return $this->escape($value->trans($this->translator));
        }

        if ($column->getLink() === null && $column->getLinkRoute() === null) {
            return $value instanceof Markup ? $value : $this->escape($value);
        }

        return $this->renderLink($column, $entity, $value);
    }

    /**
     * Existing entities are kept: forms with sanitize_html store "&" as "&amp;".
     */
    private function escape(string $value): Markup
    {
        return new Markup(htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false), 'UTF-8');
    }

    /**
     * @throws SyntaxError
     * @throws LoaderError
     */
    private function renderLink(Column $column, object $entity, string | Markup $value): Markup
    {
        $url = $column->getLink();

        if ($route = $column->getLinkRoute()) {
            $parameters = [];

            foreach ($column->getLinkParameters() as $key => $field) {
                try {
                    $parameters[$key] = $this->propertyAccessor->getValue($entity, $field);
                } catch (NoSuchPropertyException | UnexpectedTypeException) {
                    $parameters[$key] = $field;
                }
            }

            $url = $this->router->generate($route, $parameters);
        }

        return new Markup($this->twig->createTemplate('<a href="{{ url }}" target="_blank">{{ value }}</a>')->render(['url' => $url, 'value' => $value]), 'UTF-8');
    }
}
