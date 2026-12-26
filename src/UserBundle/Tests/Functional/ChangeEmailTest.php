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

namespace SolidInvoice\UserBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Group('functional')]
final class ChangeEmailTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function passwords(): iterable
    {
        yield 'no password' => ['', 'old@solidinvoice.co'];
        yield 'wrong password' => ['wrong', 'old@solidinvoice.co'];
        yield 'current password' => ['password', 'new@solidinvoice.co'];
    }

    /**
     * /profile/edit is the platform's page, which wins over the one in this bundle.
     */
    #[DataProvider('passwords')]
    public function testChangingTheEmailAddressNeedsTheCurrentPassword(string $password, string $expectedEmail): void
    {
        $user = UserFactory::createOne([
            'companies' => [$this->company],
            'email' => 'old@solidinvoice.co',
            'password' => self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword(new User(), 'password'),
        ]);
        $id = $user->getId();

        self::ensureKernelShutdown();
        $browser = self::createClient();
        $browser->loginUser($user);

        $form = $browser->request(Request::METHOD_GET, '/profile/edit')->filter('form[name="profile"]')->form([
            'profile[firstName]' => 'Ada',
            'profile[lastName]' => 'Lovelace',
            'profile[email]' => 'new@solidinvoice.co',
            'profile[currentPassword]' => $password,
            'profile[mobile]' => '+27821234567',
        ]);
        $browser->submit($form);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        self::assertSame($expectedEmail, $entityManager->find(User::class, $id)?->getEmail());

        $browser->request(Request::METHOD_GET, '/profile/edit');
        self::assertResponseIsSuccessful('The user stays signed in');
    }
}
