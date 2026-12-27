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

namespace SolidInvoice\McpBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidInvoice\CoreBundle\Entity\Company;
use SolidInvoice\CoreBundle\Test\Factory\CompanyFactory;
use SolidInvoice\InstallBundle\Test\EnsureApplicationInstalled;
use SolidInvoice\McpBundle\Entity\McpAccessToken;
use SolidInvoice\McpBundle\Entity\OAuthClient;
use SolidInvoice\McpBundle\OAuth\KeyManager;
use SolidInvoice\McpBundle\Repository\ConsentGrantRepository;
use SolidInvoice\McpBundle\Repository\McpAccessTokenRepository;
use SolidInvoice\McpBundle\Repository\OAuthClientRepository;
use SolidInvoice\UserBundle\Entity\User;
use SolidInvoice\UserBundle\Test\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Connects one OAuth client to two companies of the same user through the real authorize and
 * token endpoints.
 */
#[CoversClass(McpAccessTokenRepository::class)]
#[Group('functional')]
final class TokenCompanyBindingTest extends WebTestCase
{
    use EnsureApplicationInstalled;

    private const string REDIRECT_URI = 'http://localhost/cb';

    private const string CODE_VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private KernelBrowser $browser;

    private Company $otherCompany;

    private OAuthClient $oauthClient;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        self::getContainer()->get(KeyManager::class)->generate();

        $this->otherCompany = CompanyFactory::createOne();

        $user = UserFactory::createOne(['companies' => [$this->company, $this->otherCompany]]);
        self::assertInstanceOf(User::class, $user);

        $this->oauthClient = new OAuthClient();
        $this->oauthClient->setName('Two company agent')
            ->setRedirectUris([self::REDIRECT_URI])
            ->setGrantTypes(['authorization_code', 'refresh_token'])
            ->setScopes(['mcp:read'])
            ->setTokenEndpointAuthMethod('none');
        self::getContainer()->get(OAuthClientRepository::class)->save($this->oauthClient);

        $this->browser->loginUser($user);
    }

    public function testTokenBelongsToTheCompanyItWasAuthorizedFor(): void
    {
        $code = $this->authorize($this->company);
        $otherCode = $this->authorize($this->otherCompany);

        $tokens = $this->exchange($code);
        $otherTokens = $this->exchange($otherCode);

        $this->assertBoundTo($this->company, $tokens);
        $this->assertBoundTo($this->otherCompany, $otherTokens);
    }

    public function testAnotherCompanyThanTheActiveOneCanBeAuthorized(): void
    {
        $this->switchTo($this->company);

        $this->assertBoundTo($this->otherCompany, $this->exchange($this->approve($this->otherCompany)));
    }

    public function testRefreshedTokensKeepTheirCompany(): void
    {
        $tokens = $this->exchange($this->authorize($this->company));
        $otherTokens = $this->exchange($this->authorize($this->otherCompany));

        for ($rotation = 0; $rotation < 2; ++$rotation) {
            $tokens = $this->refresh($tokens);
            $otherTokens = $this->refresh($otherTokens);

            $this->assertBoundTo($this->company, $tokens);
            $this->assertBoundTo($this->otherCompany, $otherTokens);
        }
    }

    public function testRevokingARefreshTokenDisconnectsTheApp(): void
    {
        $tokens = $this->exchange($this->authorize($this->company));
        $otherTokens = $this->exchange($this->authorize($this->otherCompany));

        $this->revoke(['token' => $tokens['refresh_token'], 'token_type_hint' => 'refresh_token']);

        self::assertTrue($this->accessToken($tokens)->isRevoked());
        self::assertSame('invalid_grant', $this->requestToken($this->refreshParameters($tokens))['error']);

        self::assertFalse($this->accessToken($otherTokens)->isRevoked());
        $this->refresh($otherTokens);
    }

    public function testTheTokenTypeHintIsOnlyAHint(): void
    {
        $tokens = $this->exchange($this->authorize($this->company));

        $this->revoke(['token' => $tokens['access_token'], 'token_type_hint' => 'refresh_token']);
        self::assertTrue($this->accessToken($tokens)->isRevoked());

        $this->revoke(['token' => $tokens['refresh_token'], 'token_type_hint' => 'access_token']);
        self::assertSame('invalid_grant', $this->requestToken($this->refreshParameters($tokens))['error']);
    }

    public function testRevokingAnUnknownTokenSucceeds(): void
    {
        // Ends the login of setUp(), which the first request would still use.
        $this->authorize($this->company);

        $this->revoke(['token' => 'unknown']);
        $this->revoke(['token' => 'def50200' . str_repeat('ab', 100)]);
    }

    public function testNoTokenIsIssuedOnceTheConsentForItsCompanyIsGone(): void
    {
        $code = $this->authorize($this->company);
        $this->authorize($this->otherCompany);

        $this->inCompany($this->company, static function (): void {
            $grants = self::getContainer()->get(ConsentGrantRepository::class);

            foreach ($grants->findAll() as $grant) {
                $grants->remove($grant);
            }
        });

        $response = $this->requestToken($this->codeParameters($code));

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame('invalid_grant', $response['error']);
    }

    private function switchTo(Company $company): void
    {
        $crawler = $this->browser->request(Request::METHOD_GET, '/tenant/select');
        $this->browser->request(Request::METHOD_POST, '/tenant/select', [
            '_token' => $crawler->filter('input[name="_token"]')->attr('value'),
            'tenant' => $company->getId()->toBase58(),
        ]);
        self::assertResponseRedirects();
    }

    private function authorize(Company $company): string
    {
        $this->switchTo($company);

        return $this->approve($company);
    }

    private function approve(Company $company): string
    {
        $crawler = $this->browser->request(Request::METHOD_GET, '/oauth/authorize', [
            'response_type' => 'code',
            'client_id' => $this->oauthClient->getIdentifier(),
            'redirect_uri' => self::REDIRECT_URI,
            'scope' => 'mcp:read',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::CODE_VERIFIER, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button[value="approve"]')->form();
        $form['company_id'] = (string) $company->getId();
        $this->browser->submit($form);

        self::assertResponseRedirects();
        parse_str((string) parse_url((string) $this->browser->getResponse()->headers->get('Location'), PHP_URL_QUERY), $query);
        self::assertIsString($query['code'] ?? null);

        return $query['code'];
    }

    /**
     * @return array<string, mixed>
     */
    private function exchange(string $code): array
    {
        $tokens = $this->requestToken($this->codeParameters($code));
        self::assertResponseIsSuccessful();

        return $tokens;
    }

    /**
     * @param array<string, mixed> $tokens
     *
     * @return array<string, mixed>
     */
    private function refresh(array $tokens): array
    {
        $tokens = $this->requestToken($this->refreshParameters($tokens));
        self::assertResponseIsSuccessful();

        return $tokens;
    }

    /**
     * @param array<string, mixed> $tokens
     *
     * @return array<string, string>
     */
    private function refreshParameters(array $tokens): array
    {
        return [
            'grant_type' => 'refresh_token',
            'client_id' => $this->oauthClient->getIdentifier(),
            'refresh_token' => $tokens['refresh_token'],
        ];
    }

    /**
     * @param array<string, string> $parameters
     */
    private function revoke(array $parameters): void
    {
        $this->post('/oauth/revoke', $parameters);
        self::assertResponseIsSuccessful();
    }

    /**
     * @return array<string, string>
     */
    private function codeParameters(string $code): array
    {
        return [
            'grant_type' => 'authorization_code',
            'client_id' => $this->oauthClient->getIdentifier(),
            'redirect_uri' => self::REDIRECT_URI,
            'code_verifier' => self::CODE_VERIFIER,
            'code' => $code,
        ];
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return array<string, mixed>
     */
    private function requestToken(array $parameters): array
    {
        $this->post('/oauth/token', $parameters);

        return json_decode((string) $this->browser->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The connected app calls these endpoints itself, without the user's browser session.
     *
     * @param array<string, string> $parameters
     */
    private function post(string $path, array $parameters): void
    {
        $cookieJar = $this->browser->getCookieJar();
        $cookies = $cookieJar->all();
        $cookieJar->clear();

        $this->browser->request(Request::METHOD_POST, $path, $parameters);

        foreach ($cookies as $cookie) {
            $cookieJar->set($cookie);
        }
    }

    /**
     * @param array<string, mixed> $tokens
     */
    private function assertBoundTo(Company $company, array $tokens): void
    {
        self::assertSame((string) $company->getId(), (string) $this->accessToken($tokens)->getCompany()->getId());
    }

    /**
     * @param array<string, mixed> $tokens
     */
    private function accessToken(array $tokens): McpAccessToken
    {
        $claims = json_decode((string) base64_decode(strtr(explode('.', $tokens['access_token'])[1], '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);

        $token = self::getContainer()->get(McpAccessTokenRepository::class)->findByJti($claims['jti']);
        self::assertInstanceOf(McpAccessToken::class, $token);

        return $token;
    }
}
