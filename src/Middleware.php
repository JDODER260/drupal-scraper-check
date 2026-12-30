<?php

declare(strict_types=1);

namespace Drupal\scraper_check;

use Drupal\Core\Session\SessionConfigurationInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Looks at every visit before the page cache can answer it.
 *
 * Who brings a session may be signed in, which isn't known this early. The page cache never answers those, so EventSubscriber\Look has them.
 */
final class Middleware implements HttpKernelInterface {

  public function __construct(
    private readonly HttpKernelInterface $app,
    private readonly Checks $checks,
    private readonly SessionConfigurationInterface $sessions,
  ) {}

  public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
    if ($type === self::MAIN_REQUEST && !$this->sessions->hasSession($request)) {
      $answer = $this->checks->answer($request);
      if ($answer !== NULL) {
        return Checks::response($answer);
      }
    }
    return $this->app->handle($request, $type, $catch);
  }

}
