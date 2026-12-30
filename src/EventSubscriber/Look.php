<?php

declare(strict_types=1);

namespace Drupal\scraper_check\EventSubscriber;

use Drupal\Core\Session\SessionConfigurationInterface;
use Drupal\scraper_check\Checks;
use ScraperCheck\Csp;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Looks at who brings a session, once it is known who that is.
 */
final class Look implements EventSubscriberInterface {

  private const ASKING = '_scraper_check_asking';

  public function __construct(
    private readonly Checks $checks,
    private readonly SessionConfigurationInterface $sessions,
  ) {}

  public static function getSubscribedEvents(): array {
    return [
      // Right after Drupal found out who it is (300), before the router (32).
      KernelEvents::REQUEST => ['look', 290],
      // After whoever writes a Content-Security-Policy.
      KernelEvents::RESPONSE => ['policy', -2000],
    ];
  }

  public function look(RequestEvent $event): void {
    $request = $event->getRequest();
    if ($event->isMainRequest() && $this->sessions->hasSession($request)) {
      $answer = $this->checks->answer($request);
      if ($answer !== NULL) {
        $request->attributes->set(self::ASKING, $answer->asking);
        $event->setResponse(Checks::response($answer));
      }
    }
  }

  public function policy(ResponseEvent $event): void {
    if ($event->getRequest()->attributes->get(self::ASKING)) {
      $headers = $event->getResponse()->headers;
      foreach ($headers->all() as $name => $values) {
        if (Csp::isPolicy($name)) {
          $headers->set($name, array_map($this->checks->check()->csp(...), $values));
        }
      }
    }
  }

}
