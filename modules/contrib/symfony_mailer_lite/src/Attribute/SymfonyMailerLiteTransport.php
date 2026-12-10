<?php

declare(strict_types=1);

namespace Drupal\symfony_mailer_lite\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a Symfony Mailer Lite transport plugin attribute.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class SymfonyMailerLiteTransport extends Plugin {

  /**
   * Constructs a Symfony Mailer Lite transport plugin attribute object.
   *
   * @param string $id
   *   The plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $label
   *   The human-readable name of the plugin.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   The description of the plugin.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $warning
   *   The warning of the plugin.
   * @param class-string|null $deriver
   *   (optional) The deriver class.
   */
  public function __construct(
    public readonly string $id,
    public ?TranslatableMarkup $label = NULL,
    public ?TranslatableMarkup $description = NULL,
    public ?TranslatableMarkup $warning = NULL,
    public readonly ?string $deriver = NULL,
  ) {}

}
