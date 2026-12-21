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

use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Money\Money;
use Psr\Log\LoggerInterface;
use SolidInvoice\ClientBundle\Entity\Address;
use SolidInvoice\CoreBundle\Entity\BillingTemplate;
use SolidInvoice\CoreBundle\Repository\BillingTemplateRepository;
use SolidInvoice\InvoiceBundle\Entity\Invoice;
use SolidInvoice\MoneyBundle\Calculator;
use SolidInvoice\MoneyBundle\Formatter\MoneyFormatterInterface;
use SolidInvoice\QuoteBundle\Entity\Quote;
use SolidInvoice\SettingsBundle\SystemConfig;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\Sandbox\Sandbox;
use Twig\Sandbox\SecurityPolicy;
use function array_map;
use function is_array;
use function json_decode;
use function str_replace;
use function strip_tags;
use function strlen;
use function trim;

/**
 * Only the document body is editable. The trusted application templates own the
 * surrounding page, branding, payment actions, and email and PDF layouts.
 * @see \SolidInvoice\CoreBundle\Tests\Templates\BillingTemplateRendererTest
 */
class BillingTemplateRenderer
{
    public const int MAX_SOURCE_BYTES = 32_768;

    private const int MAX_OUTPUT_BYTES = 1_000_000;

    private readonly Sandbox $sandbox;

    private readonly HtmlSanitizer $sanitizer;

    public function __construct(
        private readonly BillingTemplateRepository $templates,
        private readonly MoneyFormatterInterface $formatter,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        private readonly SystemConfig $config,
        private readonly Calculator $calculator,
    ) {
        $policy = new SecurityPolicy(
            allowedTags: ['if', 'for'],
            allowedFilters: ['escape', 'e', 'default', 'length', 'upper', 'lower', 'capitalize', 'title', 'trim', 'nl2br'],
        );
        $policy->setStrict(true);

        $twig = new Environment(new ArrayLoader(), ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addNodeVisitor(new BillingTemplateLimits($translator));

        $this->sandbox = new Sandbox($twig, $policy);

        // Twig escaping protects field values. Literal HTML also needs filtering, including
        // resource-loading elements and attributes that would make the PDF engine fetch URLs.
        $config = new HtmlSanitizerConfig()->withMaxInputLength(self::MAX_OUTPUT_BYTES);
        foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'hr', 'div', 'span', 'strong', 'b', 'em', 'i', 'small', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td'] as $element) {
            $config = $config->allowElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config
            ->allowAttribute('align', ['td', 'th', 'p', 'div'])
            ->allowElement('a', ['href'])
            ->allowAttribute('style', '*')
            ->withAttributeSanitizer(new BillingTemplateStyleSanitizer())
            ->allowLinkSchemes(['https', 'mailto']));
    }

    public function starter(BillingDocumentType $type, BillingTemplateChannel $channel): string
    {
        $source = BillingTemplateChannel::Email === $channel ? <<<'TWIG'
            <p>{{ document.client.name }},</p>
            <p>{{ labels.document }} #{{ document.number }} · {{ company.name }}</p>
            <p><strong>{{ labels.total }}: {{ document.total }}</strong></p>
            TWIG : <<<'TWIG'
            <h2>{{ labels.document }} #{{ document.number }}</h2>
            <p><strong>{{ company.name }}</strong><br>{{ company.address|nl2br }}</p>
            <p>{{ document.client.name }}</p>
            {% for address in document.client.addresses %}
                <p>{{ address|nl2br }}</p>
            {% endfor %}
            <table style="width: 100%">
                <tbody>
                {% for line in document.lines %}
                    <tr>
                        <td style="padding: 6px">{{ line.name }}</td>
                        <td>{{ line.qty }} × {{ line.price }}</td>
                        <td align="right">{{ line.total }}</td>
                    </tr>
                {% endfor %}
                </tbody>
            </table>
            <hr>
            <p align="right"><strong>{{ labels.total }}: {{ document.total }}</strong></p>
            {% if document.terms %}
                <p>{{ document.terms|nl2br }}</p>
            {% endif %}
            TWIG;

        return str_replace(['document.number', 'document.'], [$type->value . '.' . $type->value . 'Id', $type->value . '.'], $source);
    }

    public function renderActive(Invoice | Quote $document, BillingTemplateChannel $channel): ?Markup
    {
        $template = $this->templates->findActive($document->getCompany(), BillingDocumentType::forDocument($document), $channel);
        if (! $template instanceof BillingTemplate) {
            return null;
        }

        try {
            return $this->render($template->getContent(), $document);
        } catch (Throwable $error) {
            // A branch not exercised by the sample document must not stop real documents going out.
            $this->logger->warning('Billing template failed; using the selected design.', [
                'template' => $template->getId()?->toBase58(),
                'exception' => $error,
            ]);

            return null;
        }
    }

    public function render(string $source, Invoice | Quote $document): Markup
    {
        if (strlen($source) > self::MAX_SOURCE_BYTES) {
            throw new RuntimeError($this->translator->trans('billing_template.error.too_large'));
        }

        $html = '';
        foreach ($this->sandbox->createTemplate($source)->stream($this->context($document)) as $chunk) {
            $html .= $chunk;
            if (strlen($html) > self::MAX_OUTPUT_BYTES) {
                throw new RuntimeError($this->translator->trans('billing_template.error.too_large'));
            }
        }

        $html = $this->sanitizer->sanitize($html);
        if ('' === trim(strip_tags($html))) {
            throw new RuntimeError($this->translator->trans('billing_template.error.empty'));
        }

        return new Markup($html, 'UTF-8');
    }

    /**
     * Expose only client-visible, scalar data. No entities, Twig globals or internal notes.
     *
     * @return array<string, mixed>
     */
    private function context(Invoice | Quote $document): array
    {
        $currency = $document->getCurrency();
        $money = fn (BigNumber $amount): string => $this->formatter->format(new Money(
            (string) $amount->toBigDecimal()->toScale(0, RoundingMode::HalfEven),
            $currency,
        ));

        $lines = [];
        foreach ($document->getLines() as $line) {
            $lines[] = [
                'name' => $line->getName(),
                'description' => $line->getDescription(),
                'qty' => (string) $line->getQty(),
                'price' => $money($line->getPrice()),
                'total' => $money($line->getTotal()),
            ];
        }

        $type = BillingDocumentType::forDocument($document);
        $client = $document->getClient();
        $company = $document->getCompany();
        $address = json_decode((string) $this->config->get('system/company/contact_details/address', $company), true);
        $fields = [
            'client' => [
                'name' => $client?->getName(),
                'addresses' => array_map(strval(...), $client?->getAddresses()->toArray() ?? []),
            ],
            'currency' => $currency->getCode(),
            'status' => $document->getStatus()?->value,
            'due' => $document->getDue()?->format('Y-m-d'),
            'terms' => $document->getTerms(),
            'lines' => $lines,
            'baseTotal' => $money($document->getBaseTotal()),
            'discount' => $money($this->calculator->calculateDiscount($document)),
            'tax' => $money($document->getTax()),
            'withholdingAmount' => $money($document->getWithholdingAmount()),
            'total' => $money($document->getTotal()),
        ];

        if ($document instanceof Invoice) {
            $fields['invoiceId'] = $document->getInvoiceId();
            $fields['invoiceDate'] = $document->getInvoiceDate()->format('Y-m-d');
            $fields['balance'] = $money($document->getBalance());
        } else {
            $fields['quoteId'] = $document->getQuoteId();
            $fields['created'] = $document->getCreated()?->format('Y-m-d');
        }

        return [
            $type->value => $fields,
            'company' => [
                'name' => $company->getName(),
                'address' => is_array($address) ? (string) Address::fromArray($address) : '',
                'email' => $this->config->get('system/company/contact_details/email', $company),
                'phone' => $this->config->get('system/company/contact_details/phone_number', $company),
            ],
            'labels' => [
                'document' => $this->translator->trans($document instanceof Invoice ? 'label.invoice' : 'label.quote'),
                'total' => $this->translator->trans('billing.total'),
            ],
        ];
    }
}
