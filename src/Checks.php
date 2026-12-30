<?php

declare(strict_types=1);

namespace Drupal\scraper_check;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StreamWrapper\PublicStream;
use ScraperCheck\Answer;
use ScraperCheck\Request as Visit;
use ScraperCheck\ScraperCheck;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The check with this site's settings. All rules are in the package jdoder260/scraper-check.
 */
final class Checks {

  private ?ScraperCheck $check = NULL;

  public function __construct(
    private readonly ConfigFactoryInterface $config,
    private readonly Table $table,
    private readonly AccountInterface $user,
    private readonly LoggerChannelFactoryInterface $loggers,
  ) {}

  /**
   * Where the address lists are kept. They are public lists, so it is no secret.
   */
  public static function folder(): string {
    return DRUPAL_ROOT . '/' . PublicStream::basePath() . '/scraper-check';
  }

  public function check(): ScraperCheck {
    return $this->check ??= $this->make($this->config->get('scraper_check.settings')->get());
  }

  /**
   * @param array<string, mixed> $settings
   *   As the settings page has them.
   */
  public function make(array $settings): ScraperCheck {
    unset($settings['_core'], $settings['langcode']);
    $files = '/' . PublicStream::basePath() . '/';
    // What programs are meant to use, signing in, and files that Drupal makes itself when they are asked for the first time.
    $settings['exempt_paths'] = [
      ...($settings['exempt_paths'] ?? []), $files, '/core/', '/update.php', '/cron/', '/jsonapi', '/session/token', '/rss.xml',
      '/user/login', '/user/logout', '/user/password', '/user/reset/',
    ];
    // Every other setting of scraper-check, in settings.php: $settings['scraper_check'] = ['ask_names' => ['SomeBot']];
    $more = Settings::get('scraper_check', []);
    $ask = $more['ask_the_provider'] ?? NULL;
    unset($more['ask_the_provider']);

    return new ScraperCheck([
      ...$settings,
      'lists_file' => self::folder() . '/addresses.bin',
      'store' => $this->table,
      // No slash at the end: Drupal's addresses have none.
      'human_path' => '/are-you-human',
      'signed_in' => fn (): bool => $this->user->isAuthenticated(),
      'log' => fn (string $level, string $text) => $this->loggers->get('scraper_check')->log($level, $text),
      ...$more,
    ], ask: $ask);
  }

  /**
   * The check, or something of its own, in place of the page. NULL: go on.
   */
  public function answer(Request $request): ?Answer {
    try {
      return $this->check()->check(self::visit($request));
    }
    // The site matters more than who is reading it.
    catch (\Throwable $e) {
      $this->loggers->get('scraper_check')->error($e->getMessage());
      return NULL;
    }
  }

  public static function visit(Request $request): Visit {
    return new Visit(
      $request->getMethod(),
      $request->getRequestUri(),
      $request->isSecure(),
      // These two follow Drupal's reverse proxy settings.
      (string) $request->getClientIp(),
      $request->headers->all(),
      $request->getBasePath(),
      NULL,
      static fn (int $most): string => substr((string) $request->getContent(), 0, $most),
      $request,
    );
  }

  public static function response(Answer $answer): Response {
    $response = new Response($answer->body, $answer->status);
    foreach ($answer->headers as [$name, $value]) {
      $response->headers->set($name, $value);
    }
    return $response;
  }

}
