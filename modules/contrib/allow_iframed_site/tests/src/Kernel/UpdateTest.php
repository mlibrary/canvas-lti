<?php

declare(strict_types=1);

namespace Drupal\Tests\allow_iframed_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\allow_iframed_site\EventSubscriber\RemoveXFrameOptionsSubscriber;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the update functions of the Allow iFramed Site module.
 *
 * @group allow_iframed_site
 */
#[Group('allow_iframed_site')]
#[RunTestsInSeparateProcesses]
class UpdateTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'allow_iframed_site'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['allow_iframed_site']);
    $this->container->get('module_handler')->loadInclude('allow_iframed_site', 'install');
  }

  /**
   * Tests that missing configuration is created by the update.
   */
  public function testMissingConfigurationIsCreated(): void {
    $this->config('allow_iframed_site.settings')->delete();
    allow_iframed_site_update_10001();
    $config = $this->config('allow_iframed_site.settings');
    $this->assertSame([
      'id' => 'request_path',
      'negate' => FALSE,
      'pages' => '',
    ], $config->get('request_path'));
    $this->assertTrue($config->get('exclude_admin_routes'));
    $this->assertSame(RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES, $config->get('exclude_routes'));
    $this->assertSame([], $config->get('frame_ancestors'));
  }

  /**
   * Tests that existing configuration is kept by the update.
   */
  public function testExistingConfigurationIsKept(): void {
    $this->config('allow_iframed_site.settings')
      ->set('request_path.pages', '/user/login')
      ->set('request_path.negate', TRUE)
      ->clear('exclude_admin_routes')
      ->save();
    allow_iframed_site_update_10001();
    $config = $this->config('allow_iframed_site.settings');
    $this->assertSame('/user/login', $config->get('request_path.pages'));
    $this->assertTrue($config->get('request_path.negate'));
    $this->assertTrue($config->get('exclude_admin_routes'));
  }

  /**
   * Tests that the exclude_routes and frame_ancestors settings are added.
   */
  public function testSettingsAdded(): void {
    $this->config('allow_iframed_site.settings')
      ->clear('exclude_routes')
      ->clear('frame_ancestors')
      ->save();
    allow_iframed_site_update_10001();
    $config = $this->config('allow_iframed_site.settings');
    $this->assertSame(RemoveXFrameOptionsSubscriber::DEFAULT_EXCLUDE_ROUTES, $config->get('exclude_routes'));
    $this->assertSame([], $config->get('frame_ancestors'));
  }

  /**
   * Tests that existing exclude_routes and frame_ancestors settings are kept.
   */
  public function testSettingsKept(): void {
    $this->config('allow_iframed_site.settings')
      ->set('exclude_routes', [])
      ->set('frame_ancestors', ['https://example.com'])
      ->save();
    allow_iframed_site_update_10001();
    $config = $this->config('allow_iframed_site.settings');
    $this->assertSame([], $config->get('exclude_routes'));
    $this->assertSame(['https://example.com'], $config->get('frame_ancestors'));
  }

}
