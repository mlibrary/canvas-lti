<?php

namespace Drupal\allow_iframed_site\Form;

use Drupal\allow_iframed_site\EventSubscriber\RemoveXFrameOptionsSubscriber;
use Drupal\Component\Plugin\Factory\FactoryInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures the pages that are allowed to be embedded in iframes.
 */
class AllowIframedSiteConfigForm extends ConfigFormBase {

  /**
   * The conditions.
   *
   * @var array
   */
  protected $conditions;

  /**
   * {@inheritdoc}
   */
  public function __construct(ConfigFactoryInterface $config_factory, FactoryInterface $plugin_factory, ?TypedConfigManagerInterface $typed_config_manager = NULL) {
    parent::__construct($config_factory, $typed_config_manager);
    $this->conditions['request_path'] = $plugin_factory->createInstance('request_path');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('plugin.manager.condition'),
      $container->has('config.typed') ? $container->get('config.typed') : NULL
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'allow_iframed_site_config_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    // Load our default configuration.
    $config = $this->config('allow_iframed_site.settings');

    // Set the default condition configuration.
    foreach ($this->conditions as $key => $condition) {
      $condition->setConfiguration($config->get($key) ?? []);
      $form += $condition->buildConfigurationForm($form, $form_state);
    }

    $form['exclusions'] = [
      '#type' => 'details',
      '#title' => $this->t('Pages that may never be embedded'),
      '#description' => $this->t('These pages keep the X-Frame-Options header, even if they match the pages above, e.g. via a wildcard or negation. They run privileged or sensitive actions, such as logging in or changing configuration, users or content, so allowing other sites to embed them exposes your users to click jacking attacks, where a malicious site tricks them into clicking hidden buttons. Only remove exclusions for pages you embed on sites you fully trust.'),
      '#open' => TRUE,
    ];
    $form['exclusions']['exclude_admin_routes'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Exclude all administrative routes (recommended)'),
      '#description' => $this->t('Routes flagged as administrative by Drupal core or modules. This includes all pages below /admin, but also e.g. content add and edit forms if the administration theme is used for them, Layout Builder and translation pages, whatever their path is.'),
      '#default_value' => $config->get('exclude_admin_routes') ?? TRUE,
    ];
    $form['exclusions']['exclude_routes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Excluded paths'),
      '#description' => $this->t('One path per line, starting with "/". The "*" character is a wildcard. Each pattern is checked against both the requested path and the path of its route, e.g. <code>/user/{user}/edit</code>, so a URL alias cannot bypass an exclusion. The defaults are %defaults.', [
        '%defaults' => implode(', ', RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES),
      ]),
      '#default_value' => implode("\n", (array) ($config->get('exclude_routes') ?? RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES)),
      '#rows' => 5,
    ];

    $form['frame_ancestors'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Sites that may embed these pages'),
      '#description' => $this->t('One origin per line, e.g. <code>https://portal.example.com</code> or <code>https://*.example.com</code> for all subdomains. Paths are not allowed. If set, a <code>Content-Security-Policy: frame-ancestors</code> header only allows this site and the listed origins to embed the pages above. If empty, any site may embed them, which is not recommended. If another module or the web server already sends a <code>frame-ancestors</code> directive, browsers apply both policies, so the listed origins must be allowed there too.'),
      '#default_value' => implode("\n", (array) ($config->get('frame_ancestors') ?? [])),
      '#rows' => 4,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    $invalid = array_filter(
      $this->parseOrigins((string) $form_state->getValue('frame_ancestors')),
      fn (string $origin): bool => !RemoveXFrameOptionsSubscriber::isValidSource($origin),
    );
    if ($invalid) {
      $form_state->setErrorByName('frame_ancestors', $this->t('The following entries are not valid origins: %origins. Use the form <code>https://example.com</code>, optionally with a port or a leading <code>*.</code> for subdomains.', [
        '%origins' => implode(', ', $invalid),
      ]));
    }

    $invalid = array_filter(
      $this->parseLines((string) $form_state->getValue('exclude_routes')),
      fn (string $path): bool => !str_starts_with($path, '/'),
    );
    if ($invalid) {
      $form_state->setErrorByName('exclude_routes', $this->t('The following excluded paths do not start with "/": %paths.', [
        '%paths' => implode(', ', $invalid),
      ]));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $config = $this->config('allow_iframed_site.settings');

    foreach ($this->conditions as $key => $condition) {
      $condition->submitConfigurationForm($form, $form_state);
      $config->set($key, $condition->getConfiguration());
    }
    $config->set('exclude_admin_routes', (bool) $form_state->getValue('exclude_admin_routes'));
    $config->set('exclude_routes', $this->parseLines((string) $form_state->getValue('exclude_routes')));
    $config->set('frame_ancestors', $this->parseOrigins((string) $form_state->getValue('frame_ancestors')));
    $config->save();
    parent::submitForm($form, $form_state);
  }

  /**
   * Splits the textarea value into a list of unique origins.
   *
   * @param string $value
   *   The submitted value, one origin per line.
   *
   * @return string[]
   *   The trimmed, non-empty origins without a trailing slash.
   */
  protected function parseOrigins(string $value): array {
    return array_values(array_unique(array_map(
      fn (string $line): string => rtrim($line, '/'),
      $this->parseLines($value),
    )));
  }

  /**
   * Splits a textarea value into a list of unique, non-empty lines.
   *
   * @param string $value
   *   The submitted value.
   *
   * @return string[]
   *   The trimmed, non-empty lines.
   */
  protected function parseLines(string $value): array {
    $lines = array_map('trim', preg_split('/\R/', $value) ?: []);
    return array_values(array_unique(array_filter($lines, 'strlen')));
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return [
      'allow_iframed_site.settings',
    ];
  }

}
