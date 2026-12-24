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

namespace SolidInvoice\CoreBundle\Templates;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Node\Expression\Binary\MatchesBinary;
use Twig\Node\ForNode;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;

/** The output byte limit alone cannot bound loops or expressions that emit nothing. */
final class BillingTemplateLimits implements NodeVisitorInterface
{
    private bool $inLoop = false;

    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function enterNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ModuleNode) {
            $this->inLoop = false;
        }

        if ($node instanceof MatchesBinary || ($node instanceof ForNode && $this->inLoop)) {
            throw new SyntaxError($this->translator->trans('billing_template.error.complexity'), $node->getTemplateLine());
        }

        if ($node instanceof ForNode) {
            $this->inLoop = true;
        }

        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($node instanceof ForNode) {
            $this->inLoop = false;
        }

        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }
}
