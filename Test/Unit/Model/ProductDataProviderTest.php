<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Api\AttributeInterface;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\AdditionalEndpointsGraphQl\Model\ProductDataProvider;

class ProductDataProviderTest extends TestCase
{
    public function testGetStoreId(): void
    {
        $this->assertSame(3, $this->getProductDataProvider(3, 1)->getStoreId());
    }

    public function testGetDataOfAvailableProduct(): void
    {
        $product = $this->getProduct(Status::STATUS_ENABLED, true, ['1']);
        $product->method('getData')->willReturn(['sku' => 'foo', 'color' => 'red']);
        $product->method('getCustomAttributes')->willReturn([
            $this->getAttribute('color', 'blue'),
            $this->getAttribute('size', 'XL'),
        ]);

        $data = $this->getProductDataProvider(1, 1)->getData($product);

        $this->assertSame('foo', $data['sku']);
        $this->assertSame('red', $data['color']);
        $this->assertSame('XL', $data['size']);
        $this->assertSame($product, $data['model']);
    }

    public function testGetDataWithoutCustomAttributes(): void
    {
        $product = $this->getProduct(Status::STATUS_ENABLED, true, [1]);
        $product->method('getData')->willReturn(['sku' => 'foo']);
        $product->method('getCustomAttributes')->willReturn(null);

        $data = $this->getProductDataProvider(1, 1)->getData($product);

        $this->assertSame(['sku' => 'foo', 'model' => $product], $data);
    }

    /**
     * @dataProvider getUnavailableProducts
     */
    public function testGetDataOfUnavailableProduct(int $status, bool $visible, array $websiteIds): void
    {
        $product = $this->getProduct($status, $visible, $websiteIds);

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('The requested product was not found');
        $this->getProductDataProvider(1, 1)->getData($product);
    }

    public static function getUnavailableProducts(): array
    {
        return [
            'disabled' => [Status::STATUS_DISABLED, true, [1]],
            'not visible' => [Status::STATUS_ENABLED, false, [1]],
            'other website' => [Status::STATUS_ENABLED, true, [2]],
            'no website' => [Status::STATUS_ENABLED, true, []],
        ];
    }

    private function getProductDataProvider(int $storeId, int $websiteId): ProductDataProvider
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn((string)$storeId);
        $store->method('getWebsiteId')->willReturn((string)$websiteId);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new ProductDataProvider($storeManager);
    }

    private function getProduct(int $status, bool $visible, array $websiteIds): Product&MockObject
    {
        $product = $this->createMock(Product::class);
        $product->method('getStatus')->willReturn((string)$status);
        $product->method('isVisibleInSiteVisibility')->willReturn($visible);
        $product->method('getWebsiteIds')->willReturn($websiteIds);

        return $product;
    }

    private function getAttribute(string $code, string $value): AttributeInterface
    {
        $attribute = $this->createMock(AttributeInterface::class);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getValue')->willReturn($value);

        return $attribute;
    }
}
