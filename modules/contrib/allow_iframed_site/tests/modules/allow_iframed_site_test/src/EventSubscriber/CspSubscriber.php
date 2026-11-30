<?php

declare(strict_types=1);

namespace Drupal\allow_iframed_site_test\EventSubscriber;

use Drupal\Core\State\StateInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds a Content-Security-Policy header, like another module would.
 */
class CspSubscriber implements EventSubscriberInterface {

  /**
   * Constructs a CspSubscriber.
   *
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(protected StateInterface $state) {}

  /**
   * Adds the header if enabled.
   *
   * @param \Symfony\Component\HttpKernel\Event\ResponseEvent $event
   *   The response event.
   */
  public function onResponse(ResponseEvent $event): void {
    if ($this->state->get('allow_iframed_site_test.csp')) {
      $event->getResponse()->headers->set('Content-Security-Policy', 'upgrade-insecure-requests');
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run before allow_iframed_site, which runs at -10.
    return [KernelEvents::RESPONSE => ['onResponse', 0]];
  }

}
