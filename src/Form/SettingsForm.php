<?php

declare(strict_types=1);

namespace Drupal\scraper_check\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Drupal\scraper_check\Checks;
use Drupal\scraper_check\Hook\Hooks;
use ScraperCheck\ScraperCheck;
use ScraperCheck\SettingsError;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration > System > Scraper Check.
 */
final class SettingsForm extends ConfigFormBase {

  private const NAME = 'scraper_check.settings';
  private const LISTS = ['home_countries', 'exempt_paths', 'allow_ips'];
  private const TICKS = ['enabled', 'only_watch', 'ask_abroad', 'behind_cloudflare'];
  private const TEXTS = ['provider', 'site_key', 'contact', 'address_header'];

  private Checks $checks;
  private Hooks $hooks;
  private StateInterface $state;

  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->checks = $container->get('scraper_check.checks');
    $form->hooks = $container->get(Hooks::class);
    $form->state = $container->get('state');
    return $form;
  }

  public function getFormId(): string {
    return 'scraper_check_settings';
  }

  protected function getEditableConfigNames(): array {
    return [self::NAME];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(self::NAME);
    $check = $this->checks->check();
    $field = static fn (string $name, string $type, mixed $title, mixed $help = '', array $more = []): array => [
      '#type' => $type,
      '#title' => $title,
      '#description' => $help,
      '#default_value' => in_array($name, self::LISTS, TRUE) ? implode("\n", $config->get($name) ?? []) : $config->get($name),
      ...$more,
    ];

    $form['state'] = ['#type' => 'details', '#open' => TRUE, '#title' => $check->isOn() ? $this->t('The check is working.') : $this->t('Nobody is asked yet.')];
    $said = $check->worries();
    $age = $check->lists->age();
    if ($age !== NULL) {
      $said[] = $this->t('Address lists: @days days old. Cron downloads them again every week.', ['@days' => max(0, (int) $age)]);
    }
    $failed = $this->state->get('scraper_check.said');
    if ($failed) {
      $said[] = $this->t("The last download didn't work: @why", ['@why' => $failed]);
    }
    $form['state']['said'] = ['#theme' => 'item_list', '#items' => $said];
    $why = ScraperCheck::why();
    $rows = [];
    foreach ($check->watcher->totals(7) as $day => $counts) {
      $asked = array_intersect_key($counts, $why);
      arsort($asked);
      $rows[] = [
        $day, (int) array_sum($asked), (int) ($counts['passed'] ?? 0),
        implode(', ', array_map(static fn (string $what, int $n): string => "$why[$what]: $n", array_keys($asked), $asked)),
      ];
    }
    $form['state']['week'] = ['#type' => 'table', '#header' => [$this->t('Day'), $this->t('Asked'), $this->t('Passed'), $this->t('Why they were asked')], '#rows' => $rows];
    $form['state']['update'] = [
      '#type' => 'submit',
      '#value' => $this->t('Download the address lists now'),
      '#submit' => ['::updateNow'],
      '#limit_validation_errors' => [],
    ];
    $form['state']['wait'] = ['#markup' => ' ' . $this->t('This takes a minute or two.')];

    $form['keys'] = ['#type' => 'details', '#open' => TRUE, '#title' => $this->t('1. The two keys')];
    $form['keys']['provider'] = $field('provider', 'select', $this->t('Who draws the check'), $this->t('Make a free pair of keys at <a href="https://www.cloudflare.com/products/turnstile/">Cloudflare Turnstile</a>. Your site doesn\'t have to be at Cloudflare.'), ['#options' => ['turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'Google reCAPTCHA v2']]);
    $form['keys']['site_key'] = $field('site_key', 'textfield', $this->t('Site key'));
    $form['keys']['secret_key'] = [
      '#type' => 'password',
      '#title' => $this->t('Secret key'),
      '#description' => $config->get('secret_key') ? $this->t('Saved. Type here only to change it.') : $this->t("It can be in settings.php instead: <code>\$config['scraper_check.settings']['secret_key'] = '...';</code>"),
    ];

    $form['who'] = ['#type' => 'details', '#open' => TRUE, '#title' => $this->t('2. Who is asked')];
    $form['who']['enabled'] = $field('enabled', 'checkbox', $this->t('The check is on'));
    $form['who']['only_watch'] = $field('only_watch', 'checkbox', $this->t('Only watch: count who would be asked, but ask nobody'));
    $form['who']['ask_abroad'] = $field('ask_abroad', 'checkbox', $this->t('Also ask everybody from outside these countries:'));
    $form['who']['home_countries'] = $field('home_countries', 'textarea', $this->t('Countries'), $this->t('Two letters each, one a line, like US and CA. Download the address lists again after changing this.'), ['#rows' => 2]);
    $form['who']['pages_a_minute'] = $field('pages_a_minute', 'number', $this->t('Pages a minute'), $this->t('Who opens more different pages than this is asked.'), ['#min' => 1]);
    $form['who']['exempt_paths'] = $field('exempt_paths', 'textarea', $this->t('Never asked at'), $this->t("Beginnings of addresses that programs are meant to use, one a line, like /webhooks/. Drupal's own are left alone already: cron, JSON:API, signing in, files."), ['#rows' => 3]);
    $form['who']['allow_ips'] = $field('allow_ips', 'textarea', $this->t('Never ask these'), $this->t('Internet addresses or networks, one a line: your office, a service that visits your site.'), ['#rows' => 3]);

    [$address, $how] = $check->trace(Checks::visit($this->getRequest()));
    $form['good'] = ['#type' => 'details', '#open' => TRUE, '#title' => $this->t('3. Good to set')];
    $form['good']['contact'] = $field('contact', 'textfield', $this->t('Contact'), $this->t("For who can't do the check: an email address, a phone number, or a page like /contact."));
    $form['good']['address_header'] = $field('address_header', 'textfield', $this->t('Address header'), $this->t("Right now this site takes <strong>you</strong> for @address (@how). If that isn't your own address, there is a proxy in front of your site: set Drupal's reverse_proxy in settings.php, or say here in which header the proxy writes the visitor's address, like X-Real-IP.", ['@address' => $address?->text() ?? '?', '@how' => $how]));
    $form['good']['behind_cloudflare'] = $field('behind_cloudflare', 'checkbox', $this->t('Believe Cloudflare when it says who a visitor is'), $this->t('Leave this ticked, unless your site is surely not behind Cloudflare.'));

    return parent::buildForm($form, $form_state);
  }

  /**
   * @return array<string, mixed>
   *   What the form sent, as the settings have it.
   */
  private function sent(FormStateInterface $form_state): array {
    $sent = ['pages_a_minute' => (int) $form_state->getValue('pages_a_minute')];
    foreach (self::TICKS as $name) {
      $sent[$name] = (bool) $form_state->getValue($name);
    }
    foreach (self::TEXTS as $name) {
      $sent[$name] = trim((string) $form_state->getValue($name));
    }
    foreach (self::LISTS as $name) {
      $sent[$name] = array_values(array_filter(preg_split('/[\s,]+/', (string) $form_state->getValue($name)) ?: []));
    }
    $secret = trim((string) $form_state->getValue('secret_key'));
    return $secret === '' ? $sent : $sent + ['secret_key' => $secret];
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    try {
      $this->checks->make($this->sent($form_state));
    }
    catch (SettingsError $e) {
      foreach (explode("\n", $e->getMessage()) as $i => $wrong) {
        $name = strtok($wrong, ' ');
        $form_state->setErrorByName(in_array($name, [...self::TICKS, ...self::TEXTS, ...self::LISTS], TRUE) ? $name : "wrong$i", $wrong);
      }
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config(self::NAME);
    foreach ($this->sent($form_state) as $name => $value) {
      $config->set($name, $value);
    }
    $config->save();
    parent::submitForm($form, $form_state);
  }

  public function updateNow(array &$form, FormStateInterface $form_state): void {
    if ($this->hooks->update()) {
      $this->messenger()->addStatus($this->t('The address lists are here.'));
    }
    else {
      $this->messenger()->addError($this->t("The download didn't work: @why", ['@why' => $this->state->get('scraper_check.said')]));
    }
  }

}
