<?php

declare(strict_types=1);

namespace M2Oidc\OAuth\Test\Unit\Controller\Passkey;

use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use M2Oidc\OAuth\Controller\Actions\Passkey\LoginOptions as CustomerLoginOptions;
use M2Oidc\OAuth\Controller\Actions\Passkey\LoginVerify as CustomerLoginVerify;
use M2Oidc\OAuth\Controller\Adminhtml\Actions\Passkey\LoginOptions as AdminLoginOptions;
use M2Oidc\OAuth\Controller\Adminhtml\Actions\Passkey\LoginVerify as AdminLoginVerify;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regression test: when the login page sits open until its session/form key
 * expires, Magento rejects the passkey AJAX POST before the controller runs.
 * Core's default failure response in adminhtml (an empty 401 body) made the
 * button's `response.json()` throw "Unexpected end of JSON input". The passkey
 * login endpoints must instead answer with a JSON error, while still deferring
 * to Magento's form-key check.
 */
class LoginCsrfResponseTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function controllerProvider(): array
    {
        return [
            'admin LoginOptions' => [AdminLoginOptions::class],
            'admin LoginVerify' => [AdminLoginVerify::class],
            'customer LoginOptions' => [CustomerLoginOptions::class],
            'customer LoginVerify' => [CustomerLoginVerify::class],
        ];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('controllerProvider')]
    public function testKeepsDefaultFormKeyValidation(string $class): void
    {
        $controller = $this->buildController($class, $this->createMock(JsonFactory::class));

        self::assertInstanceOf(CsrfAwareActionInterface::class, $controller);
        self::assertNull($controller->validateForCsrf($this->createMock(RequestInterface::class)));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('controllerProvider')]
    public function testCsrfFailureReturnsJsonError(string $class): void
    {
        $json = $this->createMock(Json::class);
        $json->expects(self::once())->method('setHttpResponseCode')->with(403)->willReturnSelf();
        $json->expects(self::once())->method('setData')->with(self::callback(
            static fn (array $data): bool => $data['success'] === false
                && $data['reload'] === true
                && str_contains($data['error'], 'session has expired')
        ))->willReturnSelf();

        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $controller = $this->buildController($class, $jsonFactory);
        $exception = $controller->createCsrfValidationException($this->createMock(RequestInterface::class));

        self::assertInstanceOf(InvalidRequestException::class, $exception);
        self::assertSame($json, $exception->getReplaceResult());
    }

    /**
     * Instantiate a controller with mocks for every constructor dependency.
     *
     * @param class-string $class
     */
    private function buildController(string $class, JsonFactory $jsonFactory): CsrfAwareActionInterface
    {
        $args = [];
        $constructor = (new \ReflectionClass($class))->getConstructor();
        self::assertNotNull($constructor);
        foreach ($constructor->getParameters() as $param) {
            $type = $param->getType();
            self::assertInstanceOf(\ReflectionNamedType::class, $type);
            $typeName = $type->getName();
            if (!class_exists($typeName) && !interface_exists($typeName)) {
                self::fail(sprintf('Unexpected constructor dependency type "%s" in %s', $typeName, $class));
            }
            $args[] = $typeName === JsonFactory::class ? $jsonFactory : $this->createMock($typeName);
        }

        return new $class(...$args);
    }
}
