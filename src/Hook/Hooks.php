<?php

declare(strict_types=1);

namespace Drupal\scraper_check\Hook;

use Drupal\Component\Utility\Environment;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\scraper_check\Checks;
use Drupal\scraper_check\Table;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What happens by itself.
 */
final class Hooks {

  private const WEEK = 7 * 86400;
  private const AGAIN = 6 * 3600;

  public function __construct(
    #[Autowire(service: 'scraper_check.checks')] private readonly Checks $checks,
    #[Autowire(service: 'scraper_check.table')] private readonly Table $table,
    private readonly StateInterface $state,
  ) {}

  /**
   * Sweeps the table, and downloads the address lists when they are a week old. After a failure it tries again six hours later.
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->table->sweep();
    $age = $this->checks->check()->lists->age();
    if (($age === NULL || $age * 86400 > self::WEEK) && time() - (int) $this->state->get('scraper_check.tried', 0) > self::AGAIN) {
      $this->update();
    }
  }

  /**
   * Whether it worked.
   */
  public function update(): bool {
    Environment::setTimeLimit(600);
    $this->state->set('scraper_check.tried', time());
    try {
      $this->checks->check()->updateLists();
      $this->state->delete('scraper_check.said');
      return TRUE;
    }
    catch (\Throwable $e) {
      $this->state->set('scraper_check.said', $e->getMessage());
      return FALSE;
    }
  }

}
