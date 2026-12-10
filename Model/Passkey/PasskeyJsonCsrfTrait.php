<?php

declare(strict_types=1);

namespace M2Oidc\OAuth\Model\Passkey;

use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;

/**
 * CsrfAwareActionInterface implementation for the AJAX-driven passkey login endpoints.
 *
 * Keeps Magento's standard form-key validation (validateForCsrf() returns null),
 * but replaces the core failure response with a JSON error the login button's JS
 * can display. In adminhtml, BackendValidator otherwise answers a rejected AJAX
 * POST with an empty 401 body, which made the button fail with "Unexpected end
 * of JSON input". The typical trigger is an admin login page left open until its
 * session (and thus its form key) has expired.
 *
 * On the frontend, core CsrfValidator skips the form-key check for XHR requests,
 * so this only fires there if that core behaviour changes; it's applied to the
 * customer endpoints too so both areas behave the same.
 *
 * The using class must have a `$jsonFactory` property
 * (Magento\Framework\Controller\Result\JsonFactory).
 */
trait PasskeyJsonCsrfTrait
{
    /**
     * Defer to Magento's default form-key validation.
     *
     * @param RequestInterface $request
     */
    #[\Override]
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return null;
    }

    /**
     * Return a JSON error instead of Magento's empty-body/redirect response.
     *
     * @param RequestInterface $request
     */
    #[\Override]
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode(403);
        $result->setData([
            'success' => false,
            'reload' => true,
            'error' => (string) __('Your session has expired. Please reload the page and try again.'),
        ]);

        return new InvalidRequestException($result);
    }
}
