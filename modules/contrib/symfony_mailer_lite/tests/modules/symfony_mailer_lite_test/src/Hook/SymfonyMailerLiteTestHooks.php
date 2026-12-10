<?php

namespace Drupal\symfony_mailer_lite_test\Hook;

use Drupal\Core\Render\Markup;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for symfony_mailer_lite_test.
 */
class SymfonyMailerLiteTestHooks {

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail($key, &$message, $params) {
    $message['subject'] = 'Test message';
    $message['body'][] = Markup::create('<p>Test <a href="https://example.com">link</a></p>');
    if (isset($params['headers'])) {
      $message['headers'] = $params['headers'] + $message['headers'];
    }
  }

}
