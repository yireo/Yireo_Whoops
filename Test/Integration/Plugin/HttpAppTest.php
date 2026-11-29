<?php declare(strict_types=1);

namespace Yireo\Whoops\Test\Integration\Plugin;

use Exception;
use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Bootstrap as AppBootstrap;
use Magento\Framework\App\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Framework\Interception\DefinitionInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Whoops\Handler\PrettyPageHandler;
use Whoops\Run as WhoopsRunner;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertInterceptorPluginIsRegistered;
use Yireo\Whoops\Handler\SafeJsonResponseHandler;
use Yireo\Whoops\Plugin\HttpApp as HttpAppPlugin;

class HttpAppTest extends TestCase
{
    use AssertInterceptorPluginIsRegistered;

    private WhoopsRunner $whoopsRunner;

    protected function setUp(): void
    {
        $this->whoopsRunner = new WhoopsRunner();
        $this->whoopsRunner->allowQuit(false);
        $this->whoopsRunner->writeToOutput(false);
        $this->whoopsRunner->sendHttpCode(false);
    }

    public function testPluginIsRegistered(): void
    {
        $this->assertInterceptorPluginIsRegistered(Http::class, HttpAppPlugin::class, 'Yireo_Whoops::HttpApp');
    }

    public function testWhoopsIsNotUsedOutsideDeveloperMode(): void
    {
        $this->getPlugin()->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(false),
            new Exception('Whoops integration test')
        );

        $this->assertSame([], $this->whoopsRunner->getHandlers());
    }

    public function testPrettyPageHandlerIsUsedInDeveloperModeAndHidesSensitiveKeys(): void
    {
        $this->getPlugin()->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $handlers = $this->whoopsRunner->getHandlers();
        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(PrettyPageHandler::class, $handlers[0]);

        $masked = (new ReflectionMethod(PrettyPageHandler::class, 'masked'))->invoke(
            $handlers[0],
            ['HTTP_AUTHORIZATION' => 'Bearer secret', 'HTTP_COOKIE' => 'admin=secret', 'HTTP_HOST' => 'example.com'],
            '_SERVER'
        );

        $this->assertNotSame('Bearer secret', $masked['HTTP_AUTHORIZATION']);
        $this->assertNotSame('admin=secret', $masked['HTTP_COOKIE']);
        $this->assertSame('example.com', $masked['HTTP_HOST']);

        $maskedEnv = (new ReflectionMethod(PrettyPageHandler::class, 'masked'))->invoke(
            $handlers[0],
            ['HTTP_AUTHORIZATION' => 'Bearer secret', 'HTTP_COOKIE' => 'admin=secret'],
            '_ENV'
        );

        $this->assertNotSame('Bearer secret', $maskedEnv['HTTP_AUTHORIZATION']);
        $this->assertNotSame('admin=secret', $maskedEnv['HTTP_COOKIE']);
    }

    public function testDiConfigurationHidesCredentials(): void
    {
        $request = Bootstrap::getObjectManager()->get(HttpRequest::class);
        $request->getServer()->set('MYSQL_PASSWORD', 'secret');
        try {
            $this->getPlugin()->beforeCatchException(
                $this->createStub(Http::class),
                $this->getAppBootstrap(true),
                new Exception('Whoops integration test')
            );
        } finally {
            $request->getServer()->offsetUnset('MYSQL_PASSWORD');
        }

        $handler = $this->whoopsRunner->getHandlers()[0];
        $masked = new ReflectionMethod(PrettyPageHandler::class, 'masked');

        $server = $masked->invoke(
            $handler,
            ['MYSQL_PASSWORD' => 'secret', 'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer secret', 'HTTP_HOST' => 'example.com'],
            '_SERVER'
        );
        $this->assertNotSame('secret', $server['MYSQL_PASSWORD']);
        $this->assertNotSame('Bearer secret', $server['REDIRECT_HTTP_AUTHORIZATION']);
        $this->assertSame('example.com', $server['HTTP_HOST']);

        $post = $masked->invoke(
            $handler,
            ['login' => ['username' => 'jane', 'password' => 'secret'], 'form_key' => 'abc', 'qty' => '1'],
            '_POST'
        );
        $this->assertSame('***', $post['login']);
        $this->assertNotSame('abc', $post['form_key']);
        $this->assertSame('1', $post['qty']);

        $session = $masked->invoke($handler, ['admin' => ['user' => 'admin']], '_SESSION');
        $this->assertSame('***', $session['admin']);
    }

    /**
     * @magentoConfigFixture default/dev/restrict/allow_ips 192.0.2.1
     */
    public function testWhoopsIsNotUsedForClientOutsideAllowedIps(): void
    {
        $this->getPlugin()->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $this->assertSame([], $this->whoopsRunner->getHandlers());
    }

    public function testPluginHooksIntoLaunchAndCatchException(): void
    {
        $methods = Bootstrap::getObjectManager()->get(DefinitionInterface::class)->getMethodList(HttpAppPlugin::class);

        $this->assertSame(DefinitionInterface::LISTENER_AROUND, $methods['launch'] ?? null);
        $this->assertSame(DefinitionInterface::LISTENER_BEFORE, $methods['catchException'] ?? null);
    }

    public function testJsonHandlerIsUsedForAjaxRequests(): void
    {
        $request = $this->createRequest();
        $request->getHeaders()->addHeaderLine('X-Requested-With', 'XMLHttpRequest');

        $this->getPlugin($request)->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $handlers = $this->whoopsRunner->getHandlers();
        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(SafeJsonResponseHandler::class, $handlers[0]);
    }

    public function testJsonHandlerIsUsedWhenJsonIsAccepted(): void
    {
        $request = $this->createRequest();
        $request->getHeaders()->addHeaderLine('Accept', 'application/json');

        $this->getPlugin($request)->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $this->assertInstanceOf(SafeJsonResponseHandler::class, $this->whoopsRunner->getHandlers()[0]);
    }

    /**
     * @magentoConfigFixture default/dev/restrict/allow_ips 192.0.2.1, 127.0.0.1
     */
    public function testWhoopsIsUsedForClientInsideAllowedIps(): void
    {
        $request = $this->createRequest(['REMOTE_ADDR' => '127.0.0.1']);

        $this->getPlugin($request)->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $this->assertInstanceOf(PrettyPageHandler::class, $this->whoopsRunner->getHandlers()[0]);
    }

    /**
     * @magentoConfigFixture default/yireo_whoops/settings/editor vscode
     */
    public function testEditorIsReadFromConfig(): void
    {
        $this->getPlugin()->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $handler = $this->whoopsRunner->getHandlers()[0];
        $this->assertInstanceOf(PrettyPageHandler::class, $handler);
        $this->assertStringStartsWith('vscode://', (string)$handler->getEditorHref('/foo.php', 42));
    }

    public function testDiConfigurationHidesEnvironmentCredentials(): void
    {
        $request = $this->createRequest();
        $request->setEnv(new Parameters(['APP_SECRET' => 'secret', 'PATH' => '/usr/bin']));

        $this->getPlugin($request)->beforeCatchException(
            $this->createStub(Http::class),
            $this->getAppBootstrap(true),
            new Exception('Whoops integration test')
        );

        $masked = (new ReflectionMethod(PrettyPageHandler::class, 'masked'))->invoke(
            $this->whoopsRunner->getHandlers()[0],
            ['APP_SECRET' => 'secret', 'PATH' => '/usr/bin'],
            '_ENV'
        );

        $this->assertNotSame('secret', $masked['APP_SECRET']);
        $this->assertSame('/usr/bin', $masked['PATH']);
    }

    private function getPlugin(?HttpRequest $request = null): HttpAppPlugin
    {
        $arguments = [
            'whoopsRunner' => $this->whoopsRunner,
            'pageHandler' => Bootstrap::getObjectManager()->create(PrettyPageHandler::class),
            'jsonHandler' => Bootstrap::getObjectManager()->create(SafeJsonResponseHandler::class),
        ];

        if ($request !== null) {
            $arguments['request'] = $request;
            $arguments['remoteAddress'] = Bootstrap::getObjectManager()->create(
                RemoteAddress::class,
                ['httpRequest' => $request]
            );
        }

        return Bootstrap::getObjectManager()->create(HttpAppPlugin::class, $arguments);
    }

    /**
     * @param array<string, string> $server
     */
    private function createRequest(array $server = []): HttpRequest
    {
        $request = Bootstrap::getObjectManager()->create(HttpRequest::class);
        $request->setServer(new Parameters($server));
        $request->setEnv(new Parameters());

        return $request;
    }

    private function getAppBootstrap(bool $developerMode): AppBootstrap
    {
        $bootstrap = $this->createStub(AppBootstrap::class);
        $bootstrap->method('isDeveloperMode')->willReturn($developerMode);
        return $bootstrap;
    }
}
