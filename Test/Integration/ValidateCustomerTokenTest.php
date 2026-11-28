<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Integration;

use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\Integration\Api\AdminTokenServiceInterface;
use Magento\Integration\Api\CustomerTokenServiceInterface;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Api\OauthServiceInterface;
use Magento\Integration\Model\Integration;
use Magento\TestFramework\Bootstrap as TestFrameworkBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;

#[AppArea('graphql'), AppIsolation(true), DbIsolation(true)]
class ValidateCustomerTokenTest extends AbstractGraphQlTestCase
{
    public function testGuestIsNotValid(): void
    {
        $result = $this->query('{ validateCustomerToken }');
        $this->assertFalse($result['data']['validateCustomerToken'] ?? null, json_encode($result));
    }

    public function testTokenArgumentIsNoLongerAccepted(): void
    {
        $result = $this->query('{ validateCustomerToken(token: "abc") }');
        $this->assertArrayHasKey('errors', $result);
    }

    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testCustomerTokenIsValid(): void
    {
        $result = $this->queryWithToken($this->createCustomerToken());
        $this->assertTrue($result['data']['validateCustomerToken'] ?? null, json_encode($result));
    }

    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testRevokedCustomerTokenIsNotValid(): void
    {
        $token = $this->createCustomerToken();
        Bootstrap::getObjectManager()->get(CustomerTokenServiceInterface::class)
            ->revokeCustomerAccessToken((int)$this->getFixture('customer')->getId());

        $this->assertNotValid($this->queryWithToken($token));
    }

    public function testInvalidTokenIsNotValid(): void
    {
        $this->assertNotValid($this->queryWithToken('invalid-token'));
    }

    public function testAdminTokenIsNotValid(): void
    {
        $token = Bootstrap::getObjectManager()->get(AdminTokenServiceInterface::class)->createAdminAccessToken(
            TestFrameworkBootstrap::ADMIN_NAME,
            TestFrameworkBootstrap::ADMIN_PASSWORD
        );

        $this->assertNotValid($this->queryWithToken($token));
    }

    #[Config('oauth/consumer/enable_integration_as_bearer', 1)]
    public function testIntegrationTokenIsNotValid(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $integration = $objectManager->get(IntegrationServiceInterface::class)->create([
            'name' => 'Yireo test integration ' . uniqid(),
            'status' => Integration::STATUS_ACTIVE,
            'all_resources' => true,
        ]);

        $oauthService = $objectManager->get(OauthServiceInterface::class);
        $consumerId = (int)$integration->getConsumerId();
        $oauthService->createAccessToken($consumerId, true);
        $token = (string)$oauthService->getAccessToken($consumerId)->getToken();
        $this->assertNotEmpty($token);

        $this->assertNotValid($this->queryWithToken($token));
    }

    private function createCustomerToken(): string
    {
        return Bootstrap::getObjectManager()->get(CustomerTokenServiceInterface::class)->createCustomerAccessToken(
            $this->getFixture('customer')->getEmail(),
            'password'
        );
    }

    private function queryWithToken(string $token): array
    {
        return $this->query('{ validateCustomerToken }', ['Authorization' => 'Bearer ' . $token]);
    }

    private function assertNotValid(array $result): void
    {
        $this->assertNotTrue($result['data']['validateCustomerToken'] ?? null, (string)json_encode($result));
    }
}
