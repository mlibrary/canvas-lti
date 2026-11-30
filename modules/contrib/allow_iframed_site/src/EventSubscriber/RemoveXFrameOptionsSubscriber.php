<?php

namespace Drupal\allow_iframed_site\EventSubscriber;

use Drupal\Core\Cache\CacheableResponseInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Executable\ExecutableManagerInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\AdminContext;
use Drupal\Core\Routing\RouteObjectInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * An event subscriber to remove the X-Frame-Options header.
 */
class RemoveXFrameOptionsSubscriber implements EventSubscriberInterface {

  /**
   * Paths that are never allowed to be embedded by default.
   *
   * Used when the exclude_routes setting is missing.
   */
  public const DEFAULT_EXCLUDE_ROUTES = [
    '/admin',
    '/admin/*',
    '/user',
    '/user/*',
  ];

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * Condition manager.
   *
   * @var \Drupal\Core\Executable\ExecutableManagerInterface
   */
  protected $conditionManager;

  /**
   * The admin context.
   *
   * @var \Drupal\Core\Routing\AdminContext
   */
  protected $adminContext;

  /**
   * The path matcher.
   *
   * @var \Drupal\Core\Path\PathMatcherInterface
   */
  protected $pathMatcher;

  /**
   * RemoveXFrameOptionsSubscriber constructor.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Executable\ExecutableManagerInterface $condition_manager
   *   The condition plugin manager.
   * @param \Drupal\Core\Routing\AdminContext $admin_context
   *   The admin context.
   * @param \Drupal\Core\Path\PathMatcherInterface $path_matcher
   *   The path matcher.
   */
  public function __construct(ConfigFactoryInterface $config_factory, ExecutableManagerInterface $condition_manager, AdminContext $admin_context, PathMatcherInterface $path_matcher) {
    $this->configFactory = $config_factory;
    $this->conditionManager = $condition_manager;
    $this->adminContext = $admin_context;
    $this->pathMatcher = $path_matcher;
  }

  /**
   * Removes the X-Frame-Options header on configured pages.
   *
   * @param \Symfony\Component\HttpKernel\Event\ResponseEvent $event
   *   The response event.
   */
  public function removeXframeOptions(ResponseEvent $event): void {
    $config = $this->configFactory->get('allow_iframed_site.settings');
    $response = $event->getResponse();

    // The result depends on the settings, so cached responses must be
    // invalidated whenever they change.
    if ($response instanceof CacheableResponseInterface) {
      $response->addCacheableDependency($config);
    }

    // Excluded pages always keep the header, even if they match the allowed
    // pages, e.g. via a wildcard or negation.
    if ($this->isExcluded($event->getRequest(), $config)) {
      return;
    }

    if ($this->isIframingAllowed($config->get('request_path'))) {
      $response->headers->remove('X-Frame-Options');

      $ancestors = $this->getFrameAncestors($config->get('frame_ancestors'));
      if ($ancestors !== NULL) {
        // Append instead of replacing, so a policy sent by another module or
        // the web server is kept. Browsers enforce every policy, so this can
        // only narrow, never widen, which sites may embed the page.
        $response->headers->set('Content-Security-Policy', implode(' ', array_merge(["frame-ancestors 'self'"], $ancestors)), FALSE);
      }
    }
  }

  /**
   * Determines whether the current request must never be embedded.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   * @param \Drupal\Core\Config\ImmutableConfig $config
   *   The module settings.
   *
   * @return bool
   *   TRUE if the X-Frame-Options header must be kept.
   */
  protected function isExcluded(Request $request, ImmutableConfig $config): bool {
    $route = $request->attributes->get(RouteObjectInterface::ROUTE_OBJECT);

    // Routes flagged with the _admin_route option. This includes all paths
    // below /admin, but also e.g. content edit forms if the administration
    // theme is used for them, Layout Builder and translation overviews.
    // A missing setting is treated as excluded.
    if ($config->get('exclude_admin_routes') !== FALSE && $route && $this->adminContext->isAdminRoute($route)) {
      return TRUE;
    }

    $patterns = $config->get('exclude_routes');
    if (!is_array($patterns)) {
      $patterns = static::DEFAULT_EXCLUDE_ROUTES;
    }
    $patterns = array_filter($patterns, fn ($pattern): bool => is_string($pattern) && $pattern !== '');
    if (!$patterns) {
      return FALSE;
    }
    $patterns = implode("\n", $patterns);

    // Match the route path, e.g. "/user/{user}/edit", so aliases cannot be
    // used to bypass an exclusion, and the requested path, e.g. for error
    // pages, which are rendered by a different route.
    if ($route && $this->pathMatcher->matchPath($route->getPath(), $patterns)) {
      return TRUE;
    }
    return $this->pathMatcher->matchPath($request->getPathInfo(), $patterns);
  }

  /**
   * Determines whether the current request may be embedded in an iframe.
   *
   * Anything other than a valid, non-empty configuration that matches the
   * current request keeps the X-Frame-Options header.
   *
   * @param mixed $configuration
   *   The request_path condition configuration.
   *
   * @return bool
   *   TRUE if the X-Frame-Options header may be removed.
   */
  protected function isIframingAllowed(mixed $configuration): bool {
    if (!is_array($configuration) || empty($configuration['pages']) || !is_string($configuration['pages'])) {
      return FALSE;
    }

    try {
      /** @var \Drupal\Core\Condition\ConditionInterface $condition */
      $condition = $this->conditionManager->createInstance('request_path');
      $condition->setConfiguration($configuration);
      return $condition->evaluate() xor $condition->isNegated();
    }
    catch (\Throwable) {
      // Never allow iframing if the condition cannot be evaluated.
      return FALSE;
    }
  }

  /**
   * Returns the origins that may embed allowed pages.
   *
   * @param mixed $value
   *   The frame_ancestors setting.
   *
   * @return string[]|null
   *   NULL if no origins are configured, so any site may embed the page.
   *   Otherwise the valid configured origins. An empty array means none of
   *   the configured origins is valid, so only the site itself may embed it.
   */
  protected function getFrameAncestors(mixed $value): ?array {
    if (empty($value) || !is_array($value)) {
      return NULL;
    }
    return array_values(array_filter($value, [static::class, 'isValidSource']));
  }

  /**
   * Checks whether a value is a safe frame-ancestors host source.
   *
   * Only "scheme://host[:port]" is accepted, with an optional "*." wildcard
   * for subdomains. Anything else, especially whitespace, ";", "," or quotes,
   * could inject additional directives or sources into the policy.
   *
   * @param mixed $source
   *   The value to check.
   *
   * @return bool
   *   TRUE if the value is a valid source.
   */
  public static function isValidSource(mixed $source): bool {
    return is_string($source)
      && preg_match('#^https?://(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:[0-9]{1,5})?$#iD', $source) === 1;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events[KernelEvents::RESPONSE][] = ['removeXframeOptions', -10];
    return $events;
  }

}
