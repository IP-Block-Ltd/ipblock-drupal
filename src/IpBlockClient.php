<?php

declare(strict_types=1);

namespace Drupal\ipblock_protection;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;

/**
 * Thin HTTP transport around the ip-block.com REST endpoint.
 *
 * Implements the shared IP Block API contract:
 *   POST {api_url}
 *   Body: {"api_key","site_id","ip","user_agent","referrer"}
 *   Response: {"action":"allow"|"block"}
 *
 * The API key travels in the JSON body (not a header). A 1 second timeout
 * is enforced; any error, timeout, non-2xx status or missing "action" is
 * surfaced to the caller as NULL so the fail mode can be applied.
 */
class IpBlockClient {

  /**
   * Hard request timeout, in seconds, mandated by the API contract.
   */
  protected const TIMEOUT = 1.0;

  public function __construct(
    protected ClientInterface $httpClient,
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Ask ip-block.com whether a request should be blocked.
   *
   * @param string $ip
   *   The resolved client IP address.
   * @param string $userAgent
   *   The request User-Agent header.
   * @param string $referrer
   *   The request Referer header.
   *
   * @return string|null
   *   The action string ("allow" or "block"), or NULL when the service
   *   could not give a definitive answer (so the fail mode should apply).
   */
  public function check(string $ip, string $userAgent, string $referrer): ?string {
    $config = $this->configFactory->get('ipblock_protection.settings');
    $apiUrl = $config->get('api_url') ?: 'https://api.ip-block.com/v1/check';

    try {
      $response = $this->httpClient->request('POST', $apiUrl, [
        'headers' => [
          'Content-Type' => 'application/json',
        ],
        'json' => [
          'api_key' => (string) $config->get('api_key'),
          'site_id' => (string) $config->get('site_id'),
          'ip' => $ip,
          'user_agent' => $userAgent,
          'referrer' => $referrer,
        ],
        // Connection + transfer timeout: fail fast, never block the page.
        'timeout' => self::TIMEOUT,
        'connect_timeout' => self::TIMEOUT,
        // Do not throw on 4xx/5xx; we inspect the status ourselves.
        'http_errors' => FALSE,
      ]);

      $status = $response->getStatusCode();
      if ($status < 200 || $status >= 300) {
        $this->logger->warning('ip-block.com returned HTTP @status.', ['@status' => $status]);
        return NULL;
      }

      $data = json_decode((string) $response->getBody(), TRUE);
      if (!is_array($data) || !isset($data['action']) || !is_string($data['action'])) {
        $this->logger->warning('ip-block.com response missing "action" field.');
        return NULL;
      }

      return $data['action'];
    }
    catch (\Throwable $e) {
      // Timeouts, DNS failures, TLS errors, malformed JSON, etc.
      $this->logger->warning('ip-block.com request failed: @message', ['@message' => $e->getMessage()]);
      return NULL;
    }
  }

}
