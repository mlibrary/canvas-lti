<?php

namespace Drupal\Tests\symfony_mailer_lite\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the admin UI functionality of the module.
 *
 * @group symfony_mailer_lite
 */
#[RunTestsInSeparateProcesses]
#[Group('symfony_mailer_lite')]
class SymfonyMailerLiteAdminUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['symfony_mailer_lite'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('mailsystem.settings')
      ->set('defaults.formatter', 'symfony_mailer_lite')
      ->set('defaults.sender', 'test_mail_collector')
      ->save();
  }

  /**
   * Tests the Admin UI.
   */
  public function testAdminUi() {
    $this->drupalGet('admin/config/system/symfony-mailer-lite/transport');
    $this->assertSession()->statusCodeEquals(403);

    $admin = $this->createUser(['administer symfony_mailer_lite configuration']);
    $this->drupalLogin($admin);
    $this->drupalGet('admin/config/system/symfony-mailer-lite/transport');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Email Transport');
    $this->assertSession()->pageTextContains('PHP native sendmail');

    $this->drupalGet('admin/config/symfony-mailer-lite/message-settings');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Message settings');
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->pageTextContains('The configuration options have been saved. ');

    $this->drupalGet('admin/config/system/symfony-mailer-lite/test');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Send Test Email');
  }

}
