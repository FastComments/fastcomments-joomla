<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Api;

\defined('_JEXEC') or die;

use FastComments\Library\Settings;
use Joomla\Http\Http;
use Psr\Http\Message\ResponseInterface;

/**
 * Client for the FastComments Pages API, used to keep page titles and URLs in sync.
 *
 * Every method throws PagesApiException when the API cannot be reached or
 * answers with an unexpected status.
 */
final class PagesApi
{
    private const TIMEOUT = 10;

    private Settings $settings;

    private Http $http;

    public function __construct(Settings $settings, Http $http)
    {
        $this->settings = $settings;
        $this->http     = $http;
    }

    public function isConfigured(): bool
    {
        return $this->settings->tenantId() !== '' && $this->settings->apiSecret() !== '';
    }

    /**
     * @return array<string, mixed>|null  The page, or null when FastComments has none for this identifier.
     */
    public function getPageByUrlId(string $urlId): ?array
    {
        $path     = '/api/v1/pages/by-url-id';
        $response = $this->send('GET', $path, ['urlId' => $urlId]);
        $status   = $response->getStatusCode();

        if ($status === 404) {
            return null;
        }
        if ($status !== 200) {
            throw PagesApiException::fromStatus('GET', $path, $status);
        }

        $data = json_decode((string) $response->getBody(), true);
        if (!\is_array($data)) {
            throw new PagesApiException(\sprintf('FastComments API GET %s returned a non-JSON body.', $path));
        }

        if (isset($data['page']) && \is_array($data['page']) && !empty($data['page']['id'])) {
            return $data['page'];
        }

        return null;
    }

    /**
     * @param  array{title?: string, url?: string}  $data
     */
    public function updatePage(string $pageId, array $data): void
    {
        $path     = '/api/v1/pages/' . rawurlencode($pageId);
        $response = $this->send('PATCH', $path, [], json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($response->getStatusCode() !== 200) {
            throw PagesApiException::fromStatus('PATCH', $path, $response->getStatusCode());
        }
    }

    public function deletePage(string $pageId): void
    {
        $path     = '/api/v1/pages/' . rawurlencode($pageId);
        $response = $this->send('DELETE', $path);
        if ($response->getStatusCode() !== 200) {
            throw PagesApiException::fromStatus('DELETE', $path, $response->getStatusCode());
        }
    }

    /**
     * The API secret travels in a header, so it never appears in a URL or a logged error.
     *
     * @param  array<string, string>  $query
     */
    private function send(string $method, string $path, array $query = [], ?string $json = null): ResponseInterface
    {
        if (!$this->isConfigured()) {
            throw new PagesApiException('The FastComments Tenant ID and API Secret must be set before calling the API.');
        }

        $url     = $this->settings->siteUrl() . $path . '?' . http_build_query(['tenantId' => $this->settings->tenantId()] + $query, '', '&', PHP_QUERY_RFC3986);
        $headers = ['x-api-key' => $this->settings->apiSecret(), 'Accept' => 'application/json'];

        try {
            switch ($method) {
                case 'GET':
                    return $this->http->get($url, $headers, self::TIMEOUT);
                case 'PATCH':
                    return $this->http->patch($url, (string) $json, $headers + ['Content-Type' => 'application/json'], self::TIMEOUT);
                case 'DELETE':
                    return $this->http->delete($url, $headers, self::TIMEOUT);
            }
        } catch (\Throwable $e) {
            throw new PagesApiException(\sprintf('FastComments API %s %s failed: %s', $method, $path, $e->getMessage()), 0, $e);
        }

        throw new \InvalidArgumentException('Unsupported method ' . $method);
    }
}
