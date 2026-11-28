<?php
declare(strict_types=1);

namespace Yireo\AdditionalEndpointsGraphQlTestFixture\Service;

use Loki\FunctionalTests\Service\ConfigureAction\ConfigureActionInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Cms\Block\Widget\Block as CmsBlockWidget;
use Magento\Cms\Model\BlockFactory;
use Magento\Cms\Model\PageFactory;
use Magento\Cms\Model\ResourceModel\Block as BlockResource;
use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Area;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Widget\Model\ResourceModel\Widget\Instance as WidgetInstanceResource;
use Magento\Widget\Model\ResourceModel\Widget\Instance\CollectionFactory as WidgetInstanceCollectionFactory;
use Magento\Widget\Model\Widget\InstanceFactory as WidgetInstanceFactory;
use Throwable;

class TestDataConfigureAction implements ConfigureActionInterface
{
    public const REQUEST_KEY = 'additional_endpoints_graphql';

    private const DEFAULT_THEME = 'Magento/luma';
    private const OTHER_THEME = 'Magento/blank';
    private const WIDGET_TITLE = 'Yireo AEG Widget';
    private const CATEGORY_NAME = 'Yireo AEG Category';

    public function __construct(
        private readonly ProductInterfaceFactory $productFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly EavConfig $eavConfig,
        private readonly CategoryFactory $categoryFactory,
        private readonly CategoryResource $categoryResource,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly BlockFactory $blockFactory,
        private readonly BlockResource $blockResource,
        private readonly PageFactory $pageFactory,
        private readonly PageResource $pageResource,
        private readonly WidgetInstanceFactory $widgetInstanceFactory,
        private readonly WidgetInstanceResource $widgetInstanceResource,
        private readonly WidgetInstanceCollectionFactory $widgetInstanceCollectionFactory,
        private readonly ThemeProviderInterface $themeProvider,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function execute(array $requestData): array
    {
        if (empty($requestData[self::REQUEST_KEY])) {
            return [];
        }

        try {
            return [self::REQUEST_KEY => $this->createTestData($this->getThemeCode($requestData))];
        } catch (Throwable $exception) {
            return [self::REQUEST_KEY => ['errors' => [$exception->getMessage()]]];
        }
    }

    private function createTestData(string $themeCode): array
    {
        $activeBlockId = $this->saveBlock('yireo-aeg-active-block', true, 'Yireo AEG block {{store url="foobar"}}');
        $this->saveBlock('yireo-aeg-inactive-block', false, 'Yireo AEG inactive block');
        $this->savePage('yireo-aeg-active-page', true);
        $this->savePage('yireo-aeg-inactive-page', false);

        $this->deleteWidgets();

        return [
            'products' => [
                'enabled' => $this->saveProduct('yireo-aeg-enabled', Status::STATUS_ENABLED, Visibility::VISIBILITY_BOTH),
                'disabled' => $this->saveProduct('yireo-aeg-disabled', Status::STATUS_DISABLED, Visibility::VISIBILITY_BOTH),
                'invisible' => $this->saveProduct(
                    'yireo-aeg-invisible',
                    Status::STATUS_ENABLED,
                    Visibility::VISIBILITY_NOT_VISIBLE
                ),
            ],
            'category_id' => $this->saveCategory(),
            'widget_id' => $this->createWidget($this->getThemeId($themeCode), $activeBlockId),
            'other_theme_widget_id' => $this->createWidget($this->getThemeId(self::OTHER_THEME), $activeBlockId),
        ];
    }

    private function getThemeCode(array $requestData): string
    {
        $themeCode = is_string($requestData['theme'] ?? null) ? $requestData['theme'] : '';
        $themeCode = trim(trim($themeCode, " \f\n\r\t\v\x00"), '/');
        if (str_starts_with($themeCode, Area::AREA_FRONTEND . '/')) {
            $themeCode = substr($themeCode, strlen(Area::AREA_FRONTEND) + 1);
        }

        return $themeCode ?: self::DEFAULT_THEME;
    }

    private function getThemeId(string $themeCode): int
    {
        $themeId = (int)$this->themeProvider->getThemeByFullPath(Area::AREA_FRONTEND . '/' . $themeCode)->getId();
        if ($themeId < 1) {
            throw new NoSuchEntityException(__('Theme "%1" not found', $themeCode));
        }

        return $themeId;
    }

    private function saveProduct(string $sku, int $status, int $visibility): array
    {
        try {
            $product = $this->productRepository->get($sku, true, Store::DEFAULT_STORE_ID);
        } catch (NoSuchEntityException) {
            /** @var Product $product */
            $product = $this->productFactory->create();
            $product->setSku($sku);
            $product->setTypeId(Type::TYPE_SIMPLE);
            $product->setAttributeSetId(
                (int)$this->eavConfig->getEntityType(Product::ENTITY)->getDefaultAttributeSetId()
            );
            $product->setPrice(10);
            $product->setUrlKey($sku);
        }

        $product->setStoreId(Store::DEFAULT_STORE_ID);
        $product->setName(ucwords(str_replace('-', ' ', $sku)));
        $product->setStatus($status);
        $product->setVisibility($visibility);
        $product->setWebsiteIds([(int)$this->storeManager->getDefaultStoreView()->getWebsiteId()]);

        /** @var ProductInterface $product */
        $product = $this->productRepository->save($product);

        return ['id' => (int)$product->getId(), 'sku' => $product->getSku()];
    }

    private function saveCategory(): int
    {
        $rootCategoryId = (int)$this->storeManager->getDefaultStoreView()->getRootCategoryId();
        $collection = $this->categoryCollectionFactory->create();
        $collection->addAttributeToFilter('name', self::CATEGORY_NAME);
        $collection->addFieldToFilter('parent_id', $rootCategoryId);
        $existingCategory = $collection->getFirstItem();
        if ($existingCategory->getId()) {
            return (int)$existingCategory->getId();
        }

        $parentCategory = $this->categoryFactory->create();
        $this->categoryResource->load($parentCategory, $rootCategoryId);

        $category = $this->categoryFactory->create();
        $category->setData([
            'name' => self::CATEGORY_NAME,
            'url_key' => 'yireo-aeg-category',
            'parent_id' => $rootCategoryId,
            'path' => $parentCategory->getPath(),
            'is_active' => 1,
            'include_in_menu' => 0,
            'is_anchor' => 1,
            'available_sort_by' => ['position'],
            'default_sort_by' => 'position',
            'store_id' => Store::DEFAULT_STORE_ID,
        ]);
        $this->categoryResource->save($category);

        return (int)$category->getId();
    }

    private function saveBlock(string $identifier, bool $active, string $content): int
    {
        $block = $this->blockFactory->create();
        $this->blockResource->load($block, $identifier, 'identifier');
        $block->addData([
            'identifier' => $identifier,
            'title' => $identifier,
            'content' => $content,
            'is_active' => (int)$active,
            'stores' => [Store::DEFAULT_STORE_ID],
        ]);
        $this->blockResource->save($block);

        return (int)$block->getId();
    }

    private function savePage(string $identifier, bool $active): void
    {
        $page = $this->pageFactory->create();
        $this->pageResource->load($page, $identifier, 'identifier');
        $page->addData([
            'identifier' => $identifier,
            'title' => $identifier,
            'content' => '<p>Yireo AEG page {{store url="foobar"}}</p>',
            'page_layout' => '1column',
            'is_active' => (int)$active,
            'stores' => [Store::DEFAULT_STORE_ID],
        ]);
        $this->pageResource->save($page);
    }

    private function deleteWidgets(): void
    {
        $collection = $this->widgetInstanceCollectionFactory->create();
        $collection->addFieldToFilter('title', self::WIDGET_TITLE);
        foreach ($collection as $widgetInstance) {
            $this->widgetInstanceResource->delete($widgetInstance);
        }
    }

    private function createWidget(int $themeId, int $blockId): int
    {
        $widgetInstance = $this->widgetInstanceFactory->create();
        $widgetInstance->setData([
            'instance_type' => CmsBlockWidget::class,
            'theme_id' => $themeId,
            'title' => self::WIDGET_TITLE,
            'store_ids' => [Store::DEFAULT_STORE_ID],
            'widget_parameters' => [
                'block_id' => (string)$blockId,
                'secret_parameter' => 'secret',
            ],
            'sort_order' => 0,
            'page_groups' => [],
        ]);
        $this->widgetInstanceResource->save($widgetInstance);

        return (int)$widgetInstance->getId();
    }
}
