<?php

declare(strict_types=1);

namespace Drupal\scraper_check;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use ScraperCheck\Store;

/**
 * Where things are counted: a table of its own, so that all servers of a site share it.
 */
final class Table implements Store {

  private const NAME = 'scraper_check';

  /**
   * Rows of pages and counts. Watched addresses and people come on top, so a flood of visitors can't push them out.
   */
  private const MOST = 200_000;

  public function __construct(private readonly Connection $database) {}

  public function add(string $key, string $value, int $seconds): bool {
    $this->forget($key);
    try {
      $this->database->insert(self::NAME)->fields(['id' => self::id($key), 'value' => $value, 'expires' => time() + $seconds])->execute();
      return TRUE;
    }
    catch (IntegrityConstraintViolationException) {
      return FALSE;
    }
  }

  public function incr(string $key, int $seconds): int {
    $this->forget($key);
    // One more, done by the database itself, so that two visits at once are both counted. If the row isn't there yet, somebody else can still
    // be quicker to put it there: then there is one to count up.
    for ($try = 0; $try < 3; $try++) {
      $done = $this->database->update(self::NAME)->expression('count', '[count] + 1')->condition('id', self::id($key))->execute();
      if ($done) {
        return (int) $this->get($key);
      }
      try {
        $this->database->insert(self::NAME)->fields(['id' => self::id($key), 'count' => 1, 'expires' => time() + $seconds])->execute();
        return 1;
      }
      catch (IntegrityConstraintViolationException) {
      }
    }
    throw new \RuntimeException('The table does not take a count.');
  }

  public function get(string $key): ?string {
    $row = $this->database->select(self::NAME, 's')->fields('s', ['count', 'value'])
      ->condition('id', self::id($key))->condition('expires', time(), '>')->execute()->fetchAssoc();
    return $row ? (string) ($row['value'] ?? $row['count']) : NULL;
  }

  public function set(string $key, string $value, int $seconds): void {
    $this->database->upsert(self::NAME)->key('id')->fields(['id' => self::id($key), 'count' => 0, 'value' => $value, 'expires' => time() + $seconds])->execute();
  }

  public function delete(string $key): void {
    $this->database->delete(self::NAME)->condition('id', self::id($key))->execute();
  }

  /**
   * What is over goes. When there is far too much, what would go first goes now.
   */
  public function sweep(int $most = self::MOST): void {
    $this->database->delete(self::NAME)->condition('expires', time(), '<=')->execute();
    $first = $this->database->select(self::NAME, 's')->fields('s', ['expires'])->condition('id', 'p%', 'LIKE')
      ->orderBy('expires', 'DESC')->range($most, 1)->execute()->fetchField();
    if ($first !== FALSE) {
      $this->database->delete(self::NAME)->condition('id', 'p%', 'LIKE')->condition('expires', $first, '<=')->execute();
    }
  }

  private function forget(string $key): void {
    $this->database->delete(self::NAME)->condition('id', self::id($key))->condition('expires', time(), '<=')->execute();
  }

  private static function id(string $key): string {
    return (preg_match('/^scraper_check:(watched|person|tally):/', $key) ? 'k' : 'p') . md5($key);
  }

}
