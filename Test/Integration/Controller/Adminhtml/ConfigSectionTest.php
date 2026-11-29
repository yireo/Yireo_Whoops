<?php declare(strict_types=1);

namespace Yireo\Whoops\Test\Integration\Controller\Adminhtml;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class ConfigSectionTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        $this->resource = 'Yireo_Whoops::config';
        $this->uri = 'backend/admin/system_config/edit/section/yireo_whoops';
        $this->httpMethod = HttpRequest::METHOD_GET;
        $this->expectedNoAccessResponseCode = 302;
        parent::setUp();
    }

    public function testAclNoAccess(): void
    {
        parent::testAclNoAccess();

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $location = $response->getHeader('Location');
        $this->assertInstanceOf(HeaderInterface::class, $location, 'Redirect location');
        $this->assertStringNotContainsString('section/yireo_whoops', $location->getFieldValue());
    }

    public function testSectionShowsEditorField(): void
    {
        $this->dispatch($this->uri);

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $body = (string)$response->getBody();
        $this->assertStringContainsString('groups[settings][fields][editor][value]', $body);
        $this->assertStringContainsString('value="phpstorm"', $body);
        $this->assertStringContainsString('value="cursor"', $body);
        $this->assertStringContainsString('Whoops is only used in the Developer Mode.', $body);
    }
}
