<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQl\Test\Integration;

use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CategoryById;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CmsBlock;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CmsPages;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\CmsWidget;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\ProductById;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\ProductBySku;
use Yireo\AdditionalEndpointsGraphQl\Model\Resolver\ValidateCustomerToken;

#[AppArea('graphql')]
class SchemaTest extends AbstractGraphQlTestCase
{
    public function testQueriesAreDeclared(): void
    {
        $result = $this->query(
            '{ __type(name: "Query") { fields { name type { name } '
            . 'args { name type { kind ofType { name } } } } } }'
        );

        $fields = array_column($result['data']['__type']['fields'] ?? [], null, 'name');
        $this->assertNotEmpty($fields, json_encode($result));

        $expected = [
            'productById' => ['ProductInterface', ['id' => 'Int']],
            'productBySku' => ['ProductInterface', ['sku' => 'String']],
            'categoryById' => ['CategoryInterface', ['id' => 'Int']],
            'cmsBlock' => ['CmsBlock', ['identifier' => 'String']],
            'cmsWidget' => ['CmsWidget', ['id' => 'Int']],
            'cmsPages' => ['CmsPages', []],
            'validateCustomerToken' => ['Boolean', []],
        ];

        foreach ($expected as $name => [$type, $arguments]) {
            $this->assertArrayHasKey($name, $fields);
            $this->assertSame($type, $fields[$name]['type']['name'], $name);

            $actualArguments = [];
            foreach ($fields[$name]['args'] as $argument) {
                $this->assertSame('NON_NULL', $argument['type']['kind'], $name . '.' . $argument['name']);
                $actualArguments[$argument['name']] = $argument['type']['ofType']['name'];
            }

            $this->assertSame($arguments, $actualArguments, $name);
        }
    }

    /**
     * @dataProvider getResolverClasses
     */
    public function testResolverCanBeInstantiated(string $className): void
    {
        $this->assertInstanceOf(ResolverInterface::class, Bootstrap::getObjectManager()->create($className));
    }

    public static function getResolverClasses(): array
    {
        return [
            [ProductById::class],
            [ProductBySku::class],
            [CategoryById::class],
            [CmsBlock::class],
            [CmsWidget::class],
            [CmsPages::class],
            [ValidateCustomerToken::class],
        ];
    }
}
