<?php

declare(strict_types=1);

namespace Drupal\allow_iframed_site_test\Controller;

/**
 * Provides test pages.
 */
class TestController {

  /**
   * Returns a test page.
   *
   * @param string $name
   *   The page name.
   *
   * @return array
   *   A render array.
   */
  public function page(string $name): array {
    return ['#plain_text' => 'Test page ' . $name];
  }

}
