<?php declare(strict_types=1);

namespace Yireo\Whoops\Test\Integration\Config;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\Whoops\Config\Config;

class ConfigTest extends TestCase
{
    public function testEditorIsEmptyByDefault(): void
    {
        $this->assertSame('', Bootstrap::getObjectManager()->get(Config::class)->getEditor());
    }

    /**
     * @magentoConfigFixture default/yireo_whoops/settings/editor phpstorm
     */
    public function testEditorIsReadFromConfig(): void
    {
        $this->assertSame('phpstorm', Bootstrap::getObjectManager()->get(Config::class)->getEditor());
    }

    /**
     * @magentoConfigFixture default/yireo_whoops/settings/editor file_put_contents
     */
    public function testUnknownEditorIsIgnored(): void
    {
        $this->assertSame('', Bootstrap::getObjectManager()->get(Config::class)->getEditor());
    }

    public function testAllowedIpsAreEmptyByDefault(): void
    {
        $this->assertSame([], Bootstrap::getObjectManager()->get(Config::class)->getAllowedIps());
    }

    /**
     * @magentoConfigFixture default/dev/restrict/allow_ips 127.0.0.1, magento.test
     */
    public function testAllowedIpsAreReadFromConfig(): void
    {
        $this->assertSame(
            ['127.0.0.1', 'magento.test'],
            Bootstrap::getObjectManager()->get(Config::class)->getAllowedIps()
        );
    }
}
