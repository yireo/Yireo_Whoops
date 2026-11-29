<?php declare(strict_types=1);

namespace Yireo\Whoops\Test\Unit\Model\Config\Source;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Whoops\Handler\PrettyPageHandler;
use Yireo\Whoops\Model\Config\Source\Editor;

class EditorTest extends TestCase
{
    public function testFirstOptionIsNone(): void
    {
        $options = (new Editor())->toOptionArray();

        $this->assertSame('', $options[0]['value']);
    }

    public function testValuesAreUnique(): void
    {
        $values = array_column((new Editor())->toOptionArray(), 'value');

        $this->assertSame(array_values(array_unique($values)), $values);
    }

    #[DataProvider('getEditorValues')]
    public function testEditorIsSupportedByWhoops(string $editor): void
    {
        $handler = new PrettyPageHandler();
        $handler->setEditor($editor);

        $this->assertIsString($handler->getEditorHref('/foo.php', 42));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function getEditorValues(): array
    {
        $editors = [];
        foreach ((new Editor())->toOptionArray() as $option) {
            if (in_array($option['value'], ['', 'xdebug'], true)) {
                continue;
            }

            $editors[$option['value']] = [$option['value']];
        }

        return $editors;
    }
}
