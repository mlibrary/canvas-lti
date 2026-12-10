<?php

declare(strict_types=1);

namespace Drupal\Tests\symfony_mailer_lite\Kernel;

use Drupal\Core\Logger\RfcLoggerTrait;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Tests the logging of failed transports by Symfony Mailer Lite.
 *
 * The logged error contains the SMTP session transcript of the failed
 * transport, with all credentials redacted.
 *
 * @group symfony_mailer_lite
 */
#[RunTestsInSeparateProcesses]
#[Group('symfony_mailer_lite')]
class TransportErrorLoggingTest extends KernelTestBase implements LoggerInterface {

  use RfcLoggerTrait;

  /**
   * The error message logged before the transcript was added to it.
   */
  protected const LEGACY_MESSAGE = "An attempt to send an e-mail message failed, and the following error\n        message was returned : @exception_message<br /><br />The e-mail carried\n        the following headers:<br /><br />@headers";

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
   * The records logged to the symfony_mailer_lite channel.
   *
   * @var array
   */
  protected array $logRecords = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['filter', 'mailsystem', 'symfony_mailer_lite', 'system']);
    $this->config('system.site')
      ->set('mail', 'sender@example.com')
      ->save();
    $this->config('mailsystem.settings')
      ->set('defaults.formatter', 'symfony_mailer_lite')
      ->set('defaults.sender', 'symfony_mailer_lite')
      ->save();
    $this->container->get('logger.factory')->addLogger($this);
  }

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    if (($context['channel'] ?? NULL) === 'symfony_mailer_lite') {
      $this->logRecords[] = [
        'level' => $level,
        'message' => (string) $message,
        'context' => $context,
      ];
    }
  }

  /**
   * Tests the SMTP session transcript in the logged transport error.
   *
   * @param string $exception_message
   *   The message of the transport exception.
   * @param string $debug
   *   The debug output carried by the transport exception.
   * @param string[] $expected_present
   *   Strings expected in the rendered log message. If empty, no transcript
   *   is expected and the log message must be the one used before the
   *   transcript was added to it.
   * @param string[] $expected_absent
   *   Strings that must not appear in the rendered log message.
   *
   * @dataProvider providerTransportErrorLogging
   */
  #[DataProvider('providerTransportErrorLogging')]
  public function testTransportErrorLogging(string $exception_message, string $debug, array $expected_present, array $expected_absent): void {
    $exception = new TransportException($exception_message);
    $exception->appendDebug($debug);
    $mailer = $this->createMock(MailerInterface::class);
    $mailer->expects($this->once())
      ->method('send')
      ->willThrowException($exception);
    $this->container->set('symfony_mailer_lite.mailer', $mailer);

    $result = $this->container->get('plugin.manager.mail')->mail('symfony_mailer_lite_test', 'test', 'recipient@example.com', 'en', []);
    $this->assertFalse($result['result']);

    $this->assertCount(1, $this->logRecords);
    $record = reset($this->logRecords);
    $this->assertSame(RfcLogLevel::ERROR, $record['level']);
    $placeholders = $this->container->get('logger.log_message_parser')->parseMessagePlaceholders($record['message'], $record['context']);
    $rendered = strtr($record['message'], $placeholders);
    $this->assertStringContainsString($exception_message, $rendered);

    if ($expected_present === []) {
      $this->assertSame(self::LEGACY_MESSAGE, $record['message']);
      $this->assertArrayNotHasKey('@transcript', $record['context']);
      $this->assertStringNotContainsString('<pre>', $rendered);
    }
    else {
      $this->assertStringStartsWith(self::LEGACY_MESSAGE, $record['message']);
      $this->assertStringContainsString('<pre>@transcript</pre>', $record['message']);
      foreach ($expected_present as $expected) {
        $this->assertStringContainsString($expected, $rendered);
      }
    }
    foreach ($expected_absent as $unexpected) {
      $this->assertStringNotContainsString($unexpected, $rendered);
    }
  }

  /**
   * Data provider for ::testTransportErrorLogging().
   *
   * @return array
   *   The test cases.
   */
  public static function providerTransportErrorLogging(): array {
    // Obviously fake credentials.
    $user = 'fake-user@example.com';
    $password = 'FAKE-PASSWORD-FOR-TESTS';
    $token = 'FAKE-OAUTH-TOKEN-FOR-TESTS';
    $api_key = 'SG.FAKE-API-KEY-FOR-TESTS';
    $user_login = base64_encode($user);
    $password_login = base64_encode($password);
    $plain = base64_encode($user . "\0" . $user . "\0" . $password);
    $xoauth2 = base64_encode('user=' . $user . "\1auth=Bearer " . $token . "\1\1");

    // Timestamp formats of symfony/mailer 7.2 and newer, both in UTC and with
    // an offset, and of symfony/mailer 7.1.
    $ts = '[2026-11-17T08:28:01.123456Z]';
    $ts_offset = '[2026-11-17T09:28:01.123456+01:00]';
    $ts_short = '[2026-11-17T08:28:01+00:00]';

    $greeting = "$ts < 220 smtp.example.com ESMTP ready\r\n"
      . "$ts > EHLO drupal.example.com\n"
      . "$ts < 250-smtp.example.com\r\n"
      . "$ts < 250 AUTH LOGIN PLAIN XOAUTH2\r\n";

    $sendgrid_debug = "*   Trying 192.0.2.10:443...\n"
      . "* Connected to api.sendgrid.com (192.0.2.10) port 443\n"
      . "> POST /v3/mail/send HTTP/2\r\n"
      . "Host: api.sendgrid.com\r\n"
      . "authorization: Bearer $api_key\r\n"
      . "> authorization: Bearer $api_key\r\n"
      . "content-type: application/json\r\n"
      . "\r\n"
      . "< HTTP/2 401\r\n"
      . "< content-type: application/json\r\n"
      . "* Connection #0 to host api.sendgrid.com left intact\n";

    return [
      'AUTH LOGIN succeeds, timeout after DATA' => [
        'Connection to "smtp.example.com:587" timed out.',
        $greeting
        . "$ts > AUTH LOGIN\n"
        . "$ts < 334 VXNlcm5hbWU6\r\n"
        . "$ts > $user_login\n"
        . "$ts < 334 UGFzc3dvcmQ6\r\n"
        . "$ts > $password_login\n"
        . "$ts < 235 2.7.0 Authentication successful\r\n"
        . "$ts > MAIL FROM:<sender@example.com>\n"
        . "$ts < 250 2.1.0 Ok\r\n"
        . "$ts > RCPT TO:<recipient@example.com>\n"
        . "$ts < 250 2.1.5 Ok\r\n"
        . "$ts > DATA\n"
        . "$ts < 354 End data with <CR><LF>.<CR><LF>\r\n"
        . "$ts > .\n",
        [
          "$ts < 220 smtp.example.com ESMTP ready\n$ts > EHLO drupal.example.com",
          "$ts > AUTH LOGIN\n$ts < 334 VXNlcm5hbWU6\n$ts > [redacted]\n$ts < 334 UGFzc3dvcmQ6\n$ts > [redacted]\n$ts < 235 2.7.0 Authentication successful",
          "$ts > MAIL FROM:<sender@example.com>",
          "$ts > DATA",
          "$ts > .",
        ],
        [$user_login, $password_login, $password],
      ],
      'AUTH PLAIN rejected, then AUTH LOGIN' => [
        'Failed to authenticate on SMTP server with username "fake-user@example.com" using the following authenticators: "PLAIN", "LOGIN".',
        $greeting
        . "$ts > AUTH PLAIN $plain\n"
        . "$ts < 535 5.7.8 Authentication credentials invalid\r\n"
        . "$ts > RSET\n"
        . "$ts < 250 2.0.0 Ok\r\n"
        . "$ts > AUTH LOGIN\n"
        . "$ts < 334 VXNlcm5hbWU6\r\n"
        . "$ts > $user_login\n"
        . "$ts < 334 UGFzc3dvcmQ6\r\n"
        . "$ts > $password_login\n"
        . "$ts < 535 5.7.8 Authentication credentials invalid\r\n"
        . "$ts > RSET\n"
        . "$ts < 250 2.0.0 Ok\r\n",
        [
          "$ts > AUTH PLAIN [redacted]\n$ts < 535 5.7.8 Authentication credentials invalid\n$ts > RSET\n$ts < 250 2.0.0 Ok\n$ts > AUTH LOGIN",
          "$ts < 334 VXNlcm5hbWU6\n$ts > [redacted]\n$ts < 334 UGFzc3dvcmQ6\n$ts > [redacted]\n$ts < 535 5.7.8 Authentication credentials invalid\n$ts > RSET",
        ],
        [$plain, $user_login, $password_login, $password],
      ],
      'AUTH XOAUTH2 with bearer token' => [
        'Failed to authenticate on SMTP server with username "fake-user@example.com" using the following authenticators: "XOAUTH2".',
        str_replace($ts, $ts_offset, $greeting)
        . "$ts_offset > AUTH XOAUTH2 $xoauth2\n"
        . "$ts_offset < 535 5.7.8 Username and Password not accepted\r\n"
        . "$ts_offset > RSET\n"
        . "$ts_offset < 250 2.0.0 Ok\r\n",
        [
          "$ts_offset > EHLO drupal.example.com",
          "$ts_offset > AUTH XOAUTH2 [redacted]\n$ts_offset < 535 5.7.8 Username and Password not accepted\n$ts_offset > RSET",
        ],
        [$xoauth2, $token],
      ],
      'connection closed after the AUTH LOGIN password' => [
        'Connection to "smtp.example.com:587" has been closed unexpectedly.',
        $greeting
        . "$ts > AUTH LOGIN\n"
        . "$ts < 334 VXNlcm5hbWU6\r\n"
        . "$ts > $user_login\n"
        . "$ts < 334 UGFzc3dvcmQ6\r\n"
        . "$ts > $password_login\n",
        [
          "$ts > AUTH LOGIN\n$ts < 334 VXNlcm5hbWU6\n$ts > [redacted]\n$ts < 334 UGFzc3dvcmQ6\n$ts > [redacted]",
        ],
        [$user_login, $password_login, $password],
      ],
      'round-robin with HTTP API and SMTP transports' => [
        'All transports failed.',
        'Transport "sendgrid+api://api.sendgrid.com": ' . $sendgrid_debug . "\n"
        . 'Transport "smtp://smtp.example.com:587": ' . str_replace($ts, $ts_short, $greeting)
        . "$ts_short > AUTH PLAIN $plain\n"
        . "$ts_short < 235 2.7.0 Authentication successful\r\n"
        . "$ts_short > MAIL FROM:<sender@example.com>\n"
        . "$ts_short < 451 4.3.0 Temporary failure, please try again later\r\n"
        . "\n",
        [
          "Transport \"smtp://smtp.example.com:587\": $ts_short < 220 smtp.example.com ESMTP ready\n$ts_short > EHLO drupal.example.com",
          "$ts_short > AUTH PLAIN [redacted]\n$ts_short < 235 2.7.0 Authentication successful\n$ts_short > MAIL FROM:<sender@example.com>\n$ts_short < 451 4.3.0 Temporary failure, please try again later",
        ],
        [$api_key, 'authorization', 'sendgrid', 'Trying', $plain, $password],
      ],
      'empty debug output' => [
        'Connection could not be established with host "smtp.example.com:587".',
        '',
        [],
        [],
      ],
      'HTTP debug output only' => [
        'Unable to send an email: Permission denied, wrong credentials (code 401).',
        $sendgrid_debug,
        [],
        [$api_key, 'authorization', 'Trying'],
      ],
    ];
  }

}
