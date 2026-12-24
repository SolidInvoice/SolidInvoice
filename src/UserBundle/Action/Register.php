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

namespace SolidInvoice\UserBundle\Action;

use SolidInvoice\UserBundle\DTO\Registration;
use SolidInvoice\UserBundle\Enum\SignupMethod;
use SolidInvoice\UserBundle\Form\Type\RegisterType;
use SolidInvoice\UserBundle\Registration\UserRegistrar;
use SolidWorx\Toggler\ToggleInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use function assert;

final class Register extends AbstractController
{
    public function __construct(
        private readonly UserRegistrar $userRegistrar,
        private readonly Security $security,
        private readonly ToggleInterface $toggle,
        #[Autowire(env: 'SOLIDINVOICE_TURNSTILE_SITE_KEY')]
        private readonly ?string $turnstileSiteKey = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (! $this->toggle->isActive('allow_registration')) {
            throw $this->createNotFoundException('Registration is disabled');
        }

        $form = $this->createForm(RegisterType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            assert($data instanceof Registration);

            $user = $this->userRegistrar->register((string) $data->email, (string) $data->plainPassword, SignupMethod::Registration);

            // The platform's scope guard then sends them to create their company.
            return $this->security->login($user, 'security.authenticator.form_login.main', 'main');
        }

        return $this->render('@SolidInvoiceUser/Security/register.html.twig', ['form' => $form, 'turnstile_site_key' => $this->turnstileSiteKey]);
    }
}
