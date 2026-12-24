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

namespace SolidInvoice\CoreBundle\Tests\Functional;

use const JSON_THROW_ON_ERROR;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use SolidInvoice\CoreBundle\Repository\BillingTemplateRepository;
use SolidInvoice\CoreBundle\Templates\BillingDocumentType;
use SolidInvoice\CoreBundle\Templates\BillingTemplateChannel;
use SolidInvoice\CoreBundle\Templates\BillingTemplateResolver;
use SolidInvoice\CoreBundle\Templates\PreviewInvoiceFactory;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\InvoiceBundle\Email\InvoiceEmail;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\QuoteBundle\Email\QuoteEmail;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use function json_decode;

#[Group('functional')]
final class BillingTemplateEditorTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string BASE = '/settings/billing-templates';

    private const string DESIGN = '/settings?section=design';

    /**
     * @param list<string> $roles
     */
    private function login(bool $owner = true, array $roles = []): KernelBrowser
    {
        $user = UserFactory::createOne(['companies' => [$this->company], 'roles' => $roles]);
        if ($owner) {
            $this->company->setOwner($user);
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }

        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($user);

        return $client;
    }

    public function testEveryStarterPreviewsWithoutSaving(): void
    {
        $client = $this->login();
        $client->request('GET', self::BASE);
        self::assertResponseRedirects(self::DESIGN);
        $gallery = $client->followRedirect();
        self::assertSelectorExists('.template-picker > .row button[data-bs-target="#new-billing-template"]');

        foreach (BillingDocumentType::cases() as $type) {
            foreach (BillingTemplateChannel::cases() as $channel) {
                $path = self::BASE . '/' . $type->value . '/' . $channel->value . '/edit';
                $page = $client->click($gallery->filter('#new-billing-template a[href="' . $path . '"]')->link());
                self::assertResponseIsSuccessful();
                self::assertSelectorExists('textarea[data-controller="code-editor"][data-action="input->billing-template-preview#schedule"]');
                self::assertSelectorCount(BillingTemplateChannel::Pdf === $channel ? 1 : 0, 'button[data-action="billing-template-preview#previewPdf"]');
                $data = $page->filter('form[name="billing_template"]')->form()->getPhpValues();
                $client->request('POST', $path, $data + ['preview' => 'html']);
                self::assertResponseIsSuccessful();
                $html = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['html'];
                self::assertStringContainsString('Acme Studios', (string) $html);
                self::assertStringContainsString(BillingDocumentType::Invoice === $type ? 'INV-2025-0042' : 'QUO-2025-0042', (string) $html);

                if (BillingTemplateChannel::Pdf === $channel) {
                    $client->request('POST', $path, $data + ['preview' => 'pdf']);
                    self::assertResponseHeaderSame('Content-Type', 'application/pdf');
                    self::assertStringStartsWith('%PDF-', (string) $client->getResponse()->getContent());
                }
            }
        }

        self::assertSame(0, self::getContainer()->get(BillingTemplateRepository::class)->count([]));
    }

    public function testCreateEditActivateRestoreAndDelete(): void
    {
        $client = $this->login();
        $page = $client->request('GET', self::BASE . '/invoice/view/edit');
        $source = "<h1>{{ invoice.client.name|default('Client') }}</h1>\n";
        $client->submit($page->filter('form[name="billing_template"]')->form([
            'billing_template[name]' => 'Letterhead',
            'billing_template[content]' => $source,
        ]));
        self::assertResponseRedirects(self::DESIGN);
        $page = $client->followRedirect();
        self::assertSelectorTextContains('.template-picker-custom', 'Letterhead');
        self::assertSelectorTextContains('.template-picker-custom', 'Browser view');
        $client->request('GET', $page->filter('.template-picker-custom iframe')->attr('src'));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Acme Studios');
        $editor = $client->click($page->selectLink('Letterhead')->link());
        $form = $editor->filter('form[name="billing_template"]')->form();
        self::assertSame($source, $form['billing_template[content]']->getValue());
        $client->submit($form, ['billing_template[content]' => '<h2>{{ invoice.invoiceId }}</h2>']);
        self::assertResponseRedirects(self::DESIGN);
        $page = $client->followRedirect();
        $delete = $page->filter('form[action$="/delete"]')->form();
        self::assertSelectorExists('.template-picker-custom button[data-bs-toggle="modal"]');
        $client->submit($page->filter('form[action$="/activate"]')->form());
        self::assertResponseRedirects(self::DESIGN);
        $page = $client->followRedirect();
        self::assertSelectorTextContains('.template-picker-custom .badge', 'Active');
        self::assertSelectorNotExists('.template-picker-custom button[data-bs-toggle="modal"]');
        $client->submit($delete);
        self::assertResponseStatusCodeSame(409);
        $client->submit($page->filter('form[action$="/deactivate"]')->form());
        self::assertResponseRedirects(self::DESIGN);
        $page = $client->followRedirect();
        $client->submit($page->filter('form[action$="/delete"]')->form());
        self::assertResponseRedirects(self::DESIGN);
        $client->followRedirect();
        self::assertSelectorTextNotContains('.settings-page', 'Letterhead');
    }

    public function testInvalidSourceAndInvalidCsrfCannotBePreviewedOrSaved(): void
    {
        $client = $this->login();
        $path = self::BASE . '/quote/email/edit';
        $page = $client->request('GET', $path);
        $form = $page->filter('form[name="billing_template"]')->form([
            'billing_template[name]' => 'Bad template',
            'billing_template[content]' => '{{ file("private") }}',
        ]);
        $client->request('POST', $path, $form->getPhpValues() + ['preview' => 'html']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Line 1', (string) json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['error']);
        $client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="billing_template"]', 'Line 1');

        $form['billing_template[_token]'] = 'invalid';
        $form['billing_template[content]'] = '<p>Sample</p>';
        $client->request('POST', $path, $form->getPhpValues() + ['preview' => 'html']);
        self::assertResponseStatusCodeSame(422);
        $client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, self::getContainer()->get(BillingTemplateRepository::class)->count([]));
    }

    public function testMemberWithInheritedAdminRoleCanEdit(): void
    {
        $client = $this->login(false, ['ROLE_SUPER_ADMIN']);
        $client->request('GET', self::BASE . '/invoice/view/edit');
        self::assertResponseIsSuccessful();
    }

    public function testOrdinaryMemberCannotEditOrPreview(): void
    {
        $client = $this->login(false);
        $client->request('GET', self::DESIGN);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#new-billing-template');
        $client->request('GET', self::BASE);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', self::BASE . '/' . $this->company->getId()->toBase58() . '/preview');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', self::BASE . '/invoice/pdf/edit', ['preview' => 'pdf']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testOtherCompanyTemplatesAreInvisibleEvenById(): void
    {
        $other = CompanyFactory::createOne();
        $template = new BillingTemplate(BillingDocumentType::Invoice, BillingTemplateChannel::View, 'Private', '<p>Other company</p>');
        $this->inCompany($other, static fn () => self::getContainer()->get(BillingTemplateRepository::class)->save($template));
        $id = $template->getId()?->toBase58();
        $client = $this->login();
        $client->request('GET', self::DESIGN);
        self::assertSelectorTextNotContains('.settings-page', 'Private');
        $client->request('GET', self::BASE . '/' . $id . '/preview');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', self::BASE . '/invoice/view/edit/' . $id);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', self::BASE . '/' . $id . '/activate');
        self::assertResponseStatusCodeSame(404);
    }

    public function testEachOutputUsesOnlyItsOwnActiveTemplate(): void
    {
        $container = self::getContainer();
        $templates = $container->get(BillingTemplateRepository::class);
        $resolver = $container->get(BillingTemplateResolver::class);
        $samples = $container->get(PreviewInvoiceFactory::class);
        $twig = $container->get(Environment::class);
        foreach (BillingDocumentType::cases() as $type) {
            foreach (BillingTemplateChannel::cases() as $channel) {
                $template = new BillingTemplate($type, $channel, 'Sample', '<strong>' . $type->value . '-' . $channel->value . '</strong>');
                $templates->save($template);
                $templates->activate($template);
            }
        }

        foreach (BillingDocumentType::cases() as $type) {
            $document = BillingDocumentType::Invoice === $type ? $samples->create() : $samples->createQuote();
            $document->setCompany($this->company);
            $view = $resolver->viewContext($document);
            self::assertNotNull($view['documentTemplate']);
            self::assertStringContainsString('<strong>' . $type->value . '-view</strong>', (string) $twig->render($view['documentTemplate'], $view));
            self::assertStringContainsString('<strong>' . $type->value . '-pdf</strong>', (string) $resolver->renderPdf($twig, $document));

            $email = $document instanceof Invoice ? new InvoiceEmail($document) : new QuoteEmail($document);
            $resolver->applyToEmail($email, $document);
            self::assertNotNull($email->getHtmlTemplate());
            self::assertStringContainsString($type->value . '-email', (string) $twig->render($email->getHtmlTemplate(), $email->getContext()));
        }

        $next = new BillingTemplate(BillingDocumentType::Invoice, BillingTemplateChannel::View, 'Next', '<p>Replacement</p>');
        $templates->save($next);
        $templates->activate($next);
        $templates->activate($next);
        self::assertSame(6, $templates->count(['active' => true]));
        self::assertSame($next, $templates->findActive($this->company, BillingDocumentType::Invoice, BillingTemplateChannel::View));
    }
}
