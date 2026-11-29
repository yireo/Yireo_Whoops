<?php declare(strict_types=1);

namespace Yireo\Whoops\Test\Integration\Config;

use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\Whoops\Model\Config\Source\Editor;

/**
 * @magentoAppArea adminhtml
 */
class SystemConfigTest extends TestCase
{
    public function testEditorFieldUsesEditorSourceModel(): void
    {
        $structure = Bootstrap::getObjectManager()->get(Structure::class);
        $field = $structure->getElementByConfigPath('yireo_whoops/settings/editor');

        $this->assertInstanceOf(Field::class, $field);
        $this->assertSame(Editor::class, $field->getData()['source_model'] ?? null);
        $this->assertTrue($field->showInDefault());
        $this->assertFalse($field->showInWebsite());
        $this->assertFalse($field->showInStore());
    }
}
