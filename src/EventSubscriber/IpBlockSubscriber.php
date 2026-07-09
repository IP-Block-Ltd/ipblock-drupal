<?php

declare(strict_types=1);

namespace Drupal\ipblock_protection\EventSubscriber;

use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\ipblock_protection\IpBlockChecker;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Screens front-end requests through the IP Block decision engine.
 *
 * Runs on KernelEvents::REQUEST at a high priority so blocked visitors are
 * stopped as early as possible, before page rendering. Admin-area requests
 * are always skipped so the operator can never be locked out of Drupal.
 */
class IpBlockSubscriber implements EventSubscriberInterface {

  /**
   * Default redirect target for blocked visitors (per the API contract).
   */
  protected const BLOCK_REDIRECT_URL = 'https://www.ip-block.com/blocked.php';

  public function __construct(
    protected IpBlockChecker $checker,
    protected ConfigFactoryInterface $configFactory,
    protected AdminContext $adminContext,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Priority 250 runs before dynamic/internal page cache delivery and
    // routing-dependent listeners, keeping the check as early as practical
    // while still allowing admin-route detection where a route is resolved.
    return [
      KernelEvents::REQUEST => [['onRequest', 250]],
    ];
  }

  /**
   * Perform the IP screening for a front-end request.
   */
  public function onRequest(RequestEvent $event): void {
    // Only screen the main request, never sub-requests (ESI, etc.).
    if (!$event->isMainRequest()) {
      return;
    }

    $config = $this->configFactory->get('ipblock_protection.settings');
    if (!(bool) $config->get('enabled')) {
      return;
    }

    $request = $event->getRequest();

    // Never screen (and never lock out of) the platform's own admin.
    if ($this->isAdminRequest($request)) {
      return;
    }

    if (!$this->checker->shouldBlock($request)) {
      return;
    }

    $event->setResponse($this->buildBlockResponse($config));
    // Stop propagation so no later listener overrides the block response.
    $event->stopPropagation();
  }

  /**
   * Determine whether the request targets the Drupal admin.
   *
   * Uses both the resolved admin route context and a path-prefix fallback,
   * so the operator is protected even if this listener runs before routing.
   */
  protected function isAdminRequest($request): bool {
    if ($this->adminContext->isAdminRoute()) {
      return TRUE;
    }

    $path = $request->getPathInfo();
    foreach (['/admin', '/user/login', '/user/password', '/user/reset', '/core/', '/batch'] as $prefix) {
      if ($path === $prefix || str_starts_with($path, $prefix . '/') || $path === rtrim($prefix, '/')) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Build the response returned to a blocked visitor.
   */
  protected function buildBlockResponse($config): Response {
    if ($config->get('block_action') === 'message') {
      $message = (string) $config->get('block_message');
      if ($message === '') {
        $message = 'Access denied.';
      }
      return new Response($message, Response::HTTP_FORBIDDEN, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    // Default action: redirect to the ip-block.com blocked page.
    return new RedirectResponse(self::BLOCK_REDIRECT_URL, Response::HTTP_FOUND);
  }

}
