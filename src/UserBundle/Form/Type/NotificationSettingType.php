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

namespace SolidInvoice\UserBundle\Form\Type;

use SolidInvoice\NotificationBundle\Repository\TransportSettingRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<array{event: string, transports: list<string>}>
 */
final class NotificationSettingType extends AbstractType
{
    public const string EMAIL_NOTIFICATION = 'fb4b16ae-6b76-4124-a706-0cb1419c780a';

    public function __construct(
        private readonly TransportSettingRepository $transportSettingRepository,
        private readonly Security $security,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $integrations = ['Email' => self::EMAIL_NOTIFICATION];

        foreach ($this->transportSettingRepository->findBy(['user' => $this->security->getUser()]) as $setting) {
            $integrations[$setting->getName()] = $setting->getId()->toString();
        }

        $builder->add(
            'event',
            HiddenType::class,
            [
                'data' => $options['event'],
            ]
        );

        $builder->add(
            'transports',
            ChoiceType::class,
            [
                'label' => false,
                'choices' => $integrations,
                'multiple' => true,
                'expanded' => true,
                'attr' => [
                    'class' => 'notification-channels-list',
                ],
                'label_attr' => [
                    'class' => 'channel-checkbox-label',
                ],
            ]
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // $resolver->setDefault('data_class', UserNotification::class);
        $resolver->setRequired('event');
        $resolver->setAllowedTypes('event', 'string');
    }
}
