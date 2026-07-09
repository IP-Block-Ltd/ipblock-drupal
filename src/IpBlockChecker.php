<?php

declare(strict_types=1);

namespace Drupal\ipblock_protection;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Decision engine for IP Block Protection.
 *
 * Resolves the real client IP (honouring the behind_proxy setting), applies
 * the operator whitelist, consults a short-lived decision cache and finally
 * falls back to the ip-block.com service. Errors are resolved through the
 * configured fail mode (default: fail open = allow).
 */
class IpBlockChecker {

  public function __construct(
    protected IpBlockClient $client,
    protected ConfigFactoryInterface $configFactory,
    protected CacheBackendInterface $cache,
  ) {}

  /**
   * Decide whether the given request must be blocked.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The incoming front-end request.
   *
   * @return bool
   *   TRUE if the visitor should be blocked, FALSE to allow.
   */
  public function shouldBlock(Request $request): bool {
    $config = $this->configFactory->get('ipblock_protection.settings');

    $ip = $this->getClientIp($request);
    // Without a client IP there is nothing to screen: allow.
    if ($ip === '') {
      return FALSE;
    }

    // The operator whitelist is always honoured, ahead of any lookup.
    if ($this->isWhitelisted($ip, (string) $config->get('whitelist'))) {
      return FALSE;
    }

    $userAgent = (string) $request->headers->get('User-Agent', '');
    $referrer = (string) $request->headers->get('Referer', '');

    $failOpen = (bool) $config->get('fail_open');
    $ttl = (int) $config->get('cache_ttl');

    // Cache key is keyed on the exact contract inputs.
    $cid = 'ipblock_protection:' . md5($ip . '|' . $userAgent . '|' . $referrer);

    if ($ttl > 0 && ($cached = $this->cache->get($cid)) && isset($cached->data)) {
      return (bool) $cached->data;
    }

    $action = $this->client->check($ip, $userAgent, $referrer);

    if ($action === NULL) {
      // Service did not answer definitively: apply the fail mode. A fail-open
      // result is intentionally not cached so recovery is immediate.
      return $failOpen ? FALSE : TRUE;
    }

    // Blocked ONLY when the service explicitly says "block".
    $block = ($action === 'block');

    if ($ttl > 0) {
      $this->cache->set($cid, $block, time() + $ttl);
    }

    return $block;
  }

  /**
   * Resolve the real client IP address.
   *
   * When behind_proxy is enabled the CF-Connecting-IP header (Cloudflare) is
   * preferred, followed by the first hop of X-Forwarded-For. Otherwise the
   * direct connection address is used.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The incoming request.
   *
   * @return string
   *   The client IP, or an empty string when it cannot be determined.
   */
  public function getClientIp(Request $request): string {
    $config = $this->configFactory->get('ipblock_protection.settings');

    if ((bool) $config->get('behind_proxy')) {
      $cf = trim((string) $request->headers->get('CF-Connecting-IP', ''));
      if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        return $cf;
      }

      $xff = (string) $request->headers->get('X-Forwarded-For', '');
      if ($xff !== '') {
        // The left-most entry is the original client.
        $first = trim(explode(',', $xff)[0]);
        if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP)) {
          return $first;
        }
      }
    }

    return (string) $request->getClientIp();
  }

  /**
   * Check whether an IP is present in the newline-delimited whitelist.
   *
   * @param string $ip
   *   The client IP to test.
   * @param string $whitelist
   *   The raw whitelist text, one IP per line.
   *
   * @return bool
   *   TRUE when the IP is whitelisted.
   */
  protected function isWhitelisted(string $ip, string $whitelist): bool {
    if (trim($whitelist) === '') {
      return FALSE;
    }

    foreach (preg_split('/\r\n|\r|\n/', $whitelist) as $line) {
      if (trim($line) === $ip) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
