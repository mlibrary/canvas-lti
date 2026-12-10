<?php

namespace Drupal\symfony_mailer_lite\Plugin\SymfonyMailerLite\Transport;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\symfony_mailer_lite\Attribute\SymfonyMailerLiteTransport;

/**
 * Defines the native Transport plug-in.
 */
#[SymfonyMailerLiteTransport(
  id: 'native',
  label: new TranslatableMarkup('Native'),
  description: new TranslatableMarkup('Use the sendmail binary and options configured in the sendmail_path setting of php.ini.'),
  warning: new TranslatableMarkup('<b>Note:</b> This transport uses the sendmail binary and options configured in the sendmail_path setting of php.ini. To troubleshoot email sending issues, please refer to your PHP settings.'),
)]
class NativeTransport extends TransportBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
  }

}
