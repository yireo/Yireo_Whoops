<?php declare(strict_types=1);

namespace Yireo\Whoops\Test\Unit\Exception;

use Error;
use Exception;
use PHPUnit\Framework\TestCase;
use TypeError;
use Yireo\Whoops\Exception\WrappedError;

class WrappedErrorTest extends TestCase
{
    public function testErrorIsWrappedInException(): void
    {
        $error = new TypeError('original type error', 42);

        $wrapped = WrappedError::fromThrowable($error);

        $this->assertInstanceOf(Exception::class, $wrapped);
        $this->assertSame('original type error', $wrapped->getMessage());
        $this->assertSame(42, $wrapped->getCode());
        $this->assertSame($error, $wrapped->getPrevious());
    }

    public function testErrorWithoutCodeIsWrapped(): void
    {
        $error = new Error('no code');

        $wrapped = WrappedError::fromThrowable($error);

        $this->assertSame(0, $wrapped->getCode());
        $this->assertSame($error, $wrapped->getPrevious());
    }
}
