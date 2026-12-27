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

namespace SolidInvoice\MailerBundle\Email;

/**
 * An email that opens or proves an account, but needs the company in scope to render. It is sent through the mail
 * server of the instance, with its sender. An email that doesn't need the company is sent with the AccountMailer.
 *
 * @see \SolidInvoice\MailerBundle\Mailer\AccountMailer
 */
interface AccountEmailInterface
{
}
