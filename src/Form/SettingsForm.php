<?php

declare(strict_types=1);

namespace Drupal\ipblock_protection\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configuration form for IP Block Protection.
 */
class SettingsForm extends ConfigFormBase {

  /**
   * The editable configuration name.
   */
  protected const SETTINGS = 'ipblock_protection.settings';

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ipblock_protection_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [self::SETTINGS];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(self::SETTINGS);

    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable IP screening'),
      '#description' => $this->t('When enabled, front-end requests are screened through ip-block.com.'),
      '#default_value' => $config->get('enabled'),
    ];

    $form['credentials'] = [
      '#type' => 'details',
      '#title' => $this->t('Service credentials'),
      '#open' => TRUE,
    ];
    $form['credentials']['site_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Site ID'),
      '#default_value' => $config->get('site_id'),
    ];
    $form['credentials']['api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('API key'),
      '#default_value' => $config->get('api_key'),
    ];
    $form['credentials']['api_url'] = [
      '#type' => 'url',
      '#title' => $this->t('API URL'),
      '#default_value' => $config->get('api_url'),
      '#description' => $this->t('Defaults to https://api.ip-block.com/v1/check'),
    ];

    $form['behaviour'] = [
      '#type' => 'details',
      '#title' => $this->t('Behaviour'),
      '#open' => TRUE,
    ];
    $form['behaviour']['fail_open'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Fail open'),
      '#description' => $this->t('If the service is unreachable, allow the visitor (recommended). Uncheck to fail closed (block).'),
      '#default_value' => $config->get('fail_open'),
    ];
    $form['behaviour']['cache_ttl'] = [
      '#type' => 'number',
      '#title' => $this->t('Cache TTL (seconds)'),
      '#min' => 0,
      '#description' => $this->t('How long to cache each decision. 0 = check on every request.'),
      '#default_value' => $config->get('cache_ttl'),
    ];
    $form['behaviour']['behind_proxy'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Site is behind a proxy / CDN'),
      '#description' => $this->t('Resolve the real client IP from CF-Connecting-IP or X-Forwarded-For.'),
      '#default_value' => $config->get('behind_proxy'),
    ];

    $form['block'] = [
      '#type' => 'details',
      '#title' => $this->t('Block response'),
      '#open' => TRUE,
    ];
    $form['block']['block_action'] = [
      '#type' => 'select',
      '#title' => $this->t('Block action'),
      '#options' => [
        'redirect' => $this->t('Redirect to ip-block.com blocked page'),
        'message' => $this->t('Show an HTTP 403 message'),
      ],
      '#default_value' => $config->get('block_action'),
    ];
    $form['block']['block_message'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Block message'),
      '#description' => $this->t('Shown to blocked visitors when the action is "message".'),
      '#default_value' => $config->get('block_message'),
      '#states' => [
        'visible' => [
          ':input[name="block_action"]' => ['value' => 'message'],
        ],
      ],
    ];

    $form['whitelist'] = [
      '#type' => 'textarea',
      '#title' => $this->t('IP whitelist'),
      '#description' => $this->t('One IP address per line. Whitelisted IPs are always allowed and never sent to the service.'),
      '#default_value' => $config->get('whitelist'),
      '#rows' => 5,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config(self::SETTINGS)
      ->set('enabled', (bool) $form_state->getValue('enabled'))
      ->set('site_id', trim((string) $form_state->getValue('site_id')))
      ->set('api_key', trim((string) $form_state->getValue('api_key')))
      ->set('api_url', trim((string) $form_state->getValue('api_url')) ?: 'https://api.ip-block.com/v1/check')
      ->set('fail_open', (bool) $form_state->getValue('fail_open'))
      ->set('cache_ttl', (int) $form_state->getValue('cache_ttl'))
      ->set('behind_proxy', (bool) $form_state->getValue('behind_proxy'))
      ->set('block_action', (string) $form_state->getValue('block_action'))
      ->set('block_message', (string) $form_state->getValue('block_message'))
      ->set('whitelist', (string) $form_state->getValue('whitelist'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
