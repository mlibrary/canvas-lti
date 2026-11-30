<?php

declare(strict_types=1);

namespace Drupal\Tests\allow_iframed_site\Functional;

use Drupal\allow_iframed_site\EventSubscriber\RemoveXFrameOptionsSubscriber;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the X-Frame-Options handling of the Allow iFramed Site module.
 *
 * @group allow_iframed_site
 */
#[Group('allow_iframed_site')]
#[RunTestsInSeparateProcesses]
class AllowIframedSiteTest extends BrowserTestBase {

  /**
   * A test page.
   */
  protected const PAGE_ONE = '/allow-iframed-site-test/one';

  /**
   * Another test page.
   */
  protected const PAGE_TWO = '/allow-iframed-site-test/two';

  /**
   * A test page flagged with _admin_route outside of /admin.
   */
  protected const PAGE_ADMIN_ROUTE = '/allow-iframed-site-test-admin';

  /**
   * The settings form, an administrative page below /admin.
   */
  protected const SETTINGS_FORM = '/admin/config/system/allow_iframed_site';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['allow_iframed_site', 'allow_iframed_site_test'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Sets the request_path condition configuration.
   *
   * @param string $pages
   *   The pages, one per line.
   * @param bool $negate
   *   Whether to negate the condition.
   */
  protected function setRequestPath(string $pages, bool $negate = FALSE): void {
    $this->config('allow_iframed_site.settings')
      ->set('request_path', [
        'id' => 'request_path',
        'negate' => $negate,
        'pages' => $pages,
      ])
      ->save();
    // Make sure no stale responses are served.
    drupal_flush_all_caches();
  }

  /**
   * Sets a single setting.
   *
   * @param string $key
   *   The setting.
   * @param mixed $value
   *   The value.
   */
  protected function setSetting(string $key, mixed $value): void {
    $this->config('allow_iframed_site.settings')->set($key, $value)->save();
  }

  /**
   * Asserts the X-Frame-Options header state for a path.
   *
   * @param string $path
   *   The path to visit.
   * @param bool $expected_present
   *   TRUE if the header is expected to be present.
   */
  protected function assertXframeOptions(string $path, bool $expected_present): void {
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(200);
    $header = $this->getSession()->getResponseHeader('X-Frame-Options');
    if ($expected_present) {
      $this->assertSame('SAMEORIGIN', $header, "X-Frame-Options is present on $path.");
    }
    else {
      $this->assertNull($header, "X-Frame-Options is removed on $path.");
    }
  }

  /**
   * Returns all Content-Security-Policy headers of the last response.
   *
   * @return string[]
   *   The header values.
   */
  protected function getCspHeaders(): array {
    $headers = array_change_key_case($this->getSession()->getResponseHeaders());
    return $headers['content-security-policy'] ?? [];
  }

  /**
   * Tests that the header is kept after installation without configuration.
   */
  public function testDefaultConfiguration(): void {
    $config = $this->config('allow_iframed_site.settings');
    $this->assertSame('', $config->get('request_path.pages'));
    $this->assertFalse($config->get('request_path.negate'));
    $this->assertTrue($config->get('exclude_admin_routes'));
    $this->assertSame(RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES, $config->get('exclude_routes'));
    $this->assertSame([], $config->get('frame_ancestors'));

    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions('/user/login', TRUE);
  }

  /**
   * Tests that empty or incomplete configuration keeps the header.
   */
  public function testIncompleteConfiguration(): void {
    $config = $this->config('allow_iframed_site.settings');
    $config->setData([])->save();
    drupal_flush_all_caches();
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);

    $config->setData(['langcode' => 'en'])->save();
    drupal_flush_all_caches();
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);

    $config->delete();
    drupal_flush_all_caches();
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
  }

  /**
   * Tests that configuration changes invalidate cached pages.
   */
  public function testPageCacheInvalidation(): void {
    $this->container->get('module_installer')->install(['page_cache']);
    $this->setRequestPath(self::PAGE_ONE);
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertSession()->responseHeaderEquals('X-Drupal-Cache', 'HIT');

    // Change the configuration without clearing caches.
    $this->setSetting('request_path.pages', self::PAGE_TWO);
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, FALSE);

    $this->setSetting('exclude_routes', ['/allow-iframed-site-test/*']);
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);

    $this->setSetting('exclude_routes', []);
    $this->setSetting('request_path.pages', '');
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
  }

  /**
   * Tests that only the configured pages can be iframed.
   */
  public function testConfiguredPages(): void {
    $this->setRequestPath(self::PAGE_ONE . "\n/allow-iframed-site-test/three");
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertXframeOptions('/allow-iframed-site-test/three', FALSE);
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
  }

  /**
   * Tests wildcard page patterns.
   */
  public function testWildcardPages(): void {
    $this->setRequestPath('/allow-iframed-site-test/o*');
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
  }

  /**
   * Tests that negation allows all pages except the configured ones.
   */
  public function testNegatedPages(): void {
    $this->setRequestPath(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, FALSE);
  }

  /**
   * Tests that empty pages without negation keeps the header everywhere.
   */
  public function testEmptyPagesKeepsHeader(): void {
    $this->setRequestPath('');
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
  }

  /**
   * Tests that empty pages with negation keeps the header everywhere.
   */
  public function testEmptyNegatedPagesKeepsHeader(): void {
    $this->setRequestPath('', TRUE);
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
  }

  /**
   * Tests the settings form access and submission.
   */
  public function testSettingsForm(): void {
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access content']));
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::SETTINGS_FORM);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->checkboxChecked('exclude_admin_routes');
    $this->assertSession()->fieldValueEquals('exclude_routes', implode("\n", RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES));
    $this->submitForm([
      'pages' => self::PAGE_TWO,
      'negate' => FALSE,
      'exclude_admin_routes' => FALSE,
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    $config = $this->config('allow_iframed_site.settings');
    $this->assertSame(self::PAGE_TWO, $config->get('request_path.pages'));
    $this->assertFalse($config->get('request_path.negate'));
    $this->assertFalse($config->get('exclude_admin_routes'));
    $this->assertSame(RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES, $config->get('exclude_routes'));

    // The form's values are applied without manual cache clearing.
    $this->drupalLogout();
    $this->assertXframeOptions(self::PAGE_TWO, FALSE);
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
  }

  /**
   * Tests the excluded paths form element.
   */
  public function testExcludeRoutesForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm(['exclude_routes' => "/admin/*\nuser/*"], 'Save configuration');
    $this->assertSession()->pageTextContains('The following excluded paths do not start with "/": user/*.');
    $this->assertSame(RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES, $this->config('allow_iframed_site.settings')->get('exclude_routes'));

    $this->submitForm(['exclude_routes' => "  /admin/*  \r\n\n/checkout/*\n/admin/*"], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->assertSame(['/admin/*', '/checkout/*'], $this->config('allow_iframed_site.settings')->get('exclude_routes'));

    // An empty value disables the path exclusions.
    $this->submitForm(['exclude_routes' => ''], 'Save configuration');
    $this->assertSame([], $this->config('allow_iframed_site.settings')->get('exclude_routes'));
    $this->assertSession()->fieldValueEquals('exclude_routes', '');
  }

  /**
   * Tests that admin and user pages keep the header by default.
   */
  public function testExclusionsByDefault(): void {
    $this->setRequestPath('*');
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, TRUE);
    $this->assertXframeOptions('/user/login', TRUE);
    $this->assertXframeOptions('/user/password', TRUE);

    $admin = $this->drupalCreateUser(['administer site configuration']);
    $this->drupalLogin($admin);
    $this->assertXframeOptions(self::SETTINGS_FORM, TRUE);
    $this->assertXframeOptions('/user', TRUE);
    $this->assertXframeOptions('/user/' . $admin->id(), TRUE);
    $this->assertXframeOptions('/user/' . $admin->id() . '/edit', TRUE);
    $this->drupalLogout();

    // Negated patterns must not expose excluded pages either.
    $this->setRequestPath(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, FALSE);
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, TRUE);
    $this->assertXframeOptions('/user/login', TRUE);

    // Explicitly allowed pages are excluded as well.
    $this->setRequestPath("/user/login\n" . self::PAGE_ADMIN_ROUTE);
    $this->assertXframeOptions('/user/login', TRUE);
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, TRUE);
  }

  /**
   * Tests that a missing exclude_routes setting uses the defaults.
   */
  public function testExcludeRoutesMissing(): void {
    $this->config('allow_iframed_site.settings')
      ->clear('exclude_routes')
      ->clear('exclude_admin_routes')
      ->save();
    $this->setRequestPath('*');
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, TRUE);
    $this->assertXframeOptions('/user/login', TRUE);
  }

  /**
   * Tests that patterns match both the requested path and the route path.
   */
  public function testExcludeRoutesMatching(): void {
    $this->setRequestPath('*');

    // Matches the requested path only.
    $this->setSetting('exclude_routes', [self::PAGE_ONE]);
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, FALSE);

    // Matches the route path, so all pages of the route.
    $this->setSetting('exclude_routes', ['/allow-iframed-site-test/{name}']);
    $this->assertXframeOptions(self::PAGE_ONE, TRUE);
    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
  }

  /**
   * Tests that the path exclusions can be removed.
   */
  public function testExcludeRoutesEmpty(): void {
    $this->setSetting('exclude_routes', []);
    $this->setRequestPath('*');
    $this->assertXframeOptions('/user/login', FALSE);
    // Administrative routes are still excluded.
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, TRUE);
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->assertXframeOptions(self::SETTINGS_FORM, TRUE);
  }

  /**
   * Tests that administrative routes can be allowed.
   */
  public function testExcludeAdminRoutesDisabled(): void {
    $this->setSetting('exclude_admin_routes', FALSE);
    $this->setRequestPath('*');
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, FALSE);
    // Paths below /admin and /user are still excluded.
    $this->assertXframeOptions('/user/login', TRUE);
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->assertXframeOptions(self::SETTINGS_FORM, TRUE);
  }

  /**
   * Tests that all exclusions can be removed.
   */
  public function testAllExclusionsDisabled(): void {
    $this->setSetting('exclude_admin_routes', FALSE);
    $this->setSetting('exclude_routes', []);
    $this->setRequestPath('*');
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, FALSE);
    $this->assertXframeOptions('/user/login', FALSE);
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->assertXframeOptions(self::SETTINGS_FORM, FALSE);
  }

  /**
   * Tests that no policy is sent without configured origins.
   */
  public function testFrameAncestorsEmpty(): void {
    $this->setRequestPath(self::PAGE_ONE);
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertSame([], $this->getCspHeaders());
  }

  /**
   * Tests that configured origins are sent on allowed pages only.
   */
  public function testFrameAncestors(): void {
    $this->setRequestPath(self::PAGE_ONE);
    $this->setSetting('frame_ancestors', ['https://portal.example.com', 'https://*.example.org:8443']);

    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertSame(["frame-ancestors 'self' https://portal.example.com https://*.example.org:8443"], $this->getCspHeaders());

    $this->assertXframeOptions(self::PAGE_TWO, TRUE);
    $this->assertSame([], $this->getCspHeaders());
  }

  /**
   * Tests that invalid stored origins are dropped and fail closed.
   */
  public function testFrameAncestorsInvalid(): void {
    $this->setRequestPath(self::PAGE_ONE);
    $this->setSetting('frame_ancestors', [
      'https://portal.example.com',
      "https://a.example.com; script-src 'unsafe-inline'",
      'https://b.example.com, https://c.example.com',
      '*',
      "'none'",
      'https://example.com/path',
    ]);
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertSame(["frame-ancestors 'self' https://portal.example.com"], $this->getCspHeaders());

    // Only invalid entries: only the site itself may embed the page.
    $this->setSetting('frame_ancestors', ['*', 'javascript:alert(1)']);
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertSame(["frame-ancestors 'self'"], $this->getCspHeaders());
  }

  /**
   * Tests that excluded pages get no policy.
   */
  public function testFrameAncestorsExcluded(): void {
    $this->setRequestPath('*');
    $this->setSetting('frame_ancestors', ['https://portal.example.com']);
    $this->assertXframeOptions(self::PAGE_ADMIN_ROUTE, TRUE);
    $this->assertSame([], $this->getCspHeaders());
    $this->assertXframeOptions('/user/login', TRUE);
    $this->assertSame([], $this->getCspHeaders());
  }

  /**
   * Tests that an existing policy is kept and the directive is appended.
   */
  public function testFrameAncestorsExistingPolicy(): void {
    $this->container->get('state')->set('allow_iframed_site_test.csp', TRUE);
    $this->setRequestPath(self::PAGE_ONE);
    $this->setSetting('frame_ancestors', ['https://portal.example.com']);
    $this->assertXframeOptions(self::PAGE_ONE, FALSE);
    $this->assertSame([
      'upgrade-insecure-requests',
      "frame-ancestors 'self' https://portal.example.com",
    ], $this->getCspHeaders());
  }

  /**
   * Tests the frame_ancestors form element.
   */
  public function testFrameAncestorsForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer site configuration']));
    $this->drupalGet(self::SETTINGS_FORM);

    $this->submitForm([
      'pages' => self::PAGE_ONE,
      'frame_ancestors' => "https://a.example.com; script-src *\nhttps://ok.example.com",
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The following entries are not valid origins');
    $this->assertSame([], $this->config('allow_iframed_site.settings')->get('frame_ancestors'));

    $this->submitForm([
      'pages' => self::PAGE_ONE,
      'frame_ancestors' => "  https://a.example.com/  \r\n\nhttps://*.example.org:8443\nhttps://a.example.com",
    ], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->assertSame(
      ['https://a.example.com', 'https://*.example.org:8443'],
      $this->config('allow_iframed_site.settings')->get('frame_ancestors'),
    );
    $this->assertSession()->fieldValueEquals('frame_ancestors', "https://a.example.com\nhttps://*.example.org:8443");
  }

}
