<?php

declare(strict_types=1);

namespace Drupal\Tests\symfony_mailer_lite\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Content-Type header of messages formatted by Symfony Mailer Lite.
 *
 * The message is formatted by Symfony Mailer Lite but sent by a different
 * plugin, which relies on the Content-Type header to deliver it.
 *
 * @group symfony_mailer_lite
 */
#[RunTestsInSeparateProcesses]
#[Group('symfony_mailer_lite')]
class FormatContentTypeHeaderTest extends KernelTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'filter',
    'mailsystem',
    'symfony_mailer_lite',
    'symfony_mailer_lite_test',
    'system',
    'user',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['filter', 'mailsystem', 'symfony_mailer_lite', 'system']);
    $this->config('mailsystem.settings')
      ->set('defaults.formatter', 'symfony_mailer_lite')
      ->set('defaults.sender', 'test_mail_collector')
      ->save();
  }

  /**
   * Tests that the Content-Type header matches the formatted body.
   *
   * @param array $config
   *   Values of the symfony_mailer_lite.message config to set.
   * @param array $params
   *   The mail params.
   * @param string $expected_header
   *   The expected Content-Type header of the sent message.
   * @param bool $expected_html
   *   Whether the sent body is expected to be HTML.
   *
   * @dataProvider providerContentTypeHeader
   */
  #[DataProvider('providerContentTypeHeader')]
  public function testContentTypeHeader(array $config, array $params, string $expected_header, bool $expected_html): void {
    $message_config = $this->config('symfony_mailer_lite.message');
    foreach ($config as $key => $value) {
      $message_config->set($key, $value);
    }
    $message_config->save();

    $this->container->get('plugin.manager.mail')->mail('symfony_mailer_lite_test', 'test', 'recipient@example.com', 'en', $params);

    $mails = $this->getMails();
    $this->assertCount(1, $mails);
    $mail = reset($mails);
    $this->assertSame($expected_header, $mail['headers']['Content-Type']);
    $body = (string) $mail['body'];
    if ($expected_html) {
      $this->assertStringContainsString('<a href="https://example.com">link</a>', $body);
    }
    else {
      $this->assertStringNotContainsString('<a href=', $body);
      $this->assertStringContainsString('https://example.com', $body);
    }
  }

  /**
   * Data provider for ::testContentTypeHeader().
   *
   * @return array
   *   The test cases.
   */
  public static function providerContentTypeHeader(): array {
    return [
      'override to HTML, default plain text header' => [
        ['override' => TRUE, 'content_type' => 'text/html'],
        [],
        'text/html; charset=UTF-8',
        TRUE,
      ],
      'override to plain text, HTML header' => [
        ['override' => TRUE, 'content_type' => 'text/plain'],
        ['headers' => ['Content-Type' => 'text/html; charset=UTF-8']],
        'text/plain; charset=UTF-8',
        FALSE,
      ],
      'no override, plain text header is kept' => [
        ['override' => FALSE, 'content_type' => 'text/html'],
        ['headers' => ['Content-Type' => 'text/plain; charset=UTF-8; format=flowed; delsp=yes']],
        'text/plain; charset=UTF-8; format=flowed; delsp=yes',
        FALSE,
      ],
      'no override, HTML header is kept' => [
        ['override' => FALSE, 'content_type' => 'text/plain'],
        ['headers' => ['Content-Type' => 'text/html; charset=UTF-8; format=flowed']],
        'text/html; charset=UTF-8; format=flowed',
        TRUE,
      ],
      'content type param' => [
        ['override' => FALSE, 'content_type' => 'text/plain'],
        ['content_type' => 'text/html'],
        'text/html; charset=UTF-8',
        TRUE,
      ],
      'charset param' => [
        ['override' => TRUE, 'content_type' => 'text/html'],
        ['charset' => 'ISO-8859-1'],
        'text/html; charset=ISO-8859-1',
        TRUE,
      ],
      'configured charset' => [
        ['override' => TRUE, 'content_type' => 'text/html', 'character_set' => 'ISO-8859-1'],
        [],
        'text/html; charset=ISO-8859-1',
        TRUE,
      ],
    ];
  }

}
