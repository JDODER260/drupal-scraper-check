<?php
// The table that counts, inside a real Drupal: php tests/table.php <the folder with vendor/ and web/> [<only count this often>]
declare(strict_types=1);

chdir("$argv[1]/web");
$autoloader = require 'autoload.php';
$kernel = Drupal\Core\DrupalKernel::createFromRequest(Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1/'), $autoloader, 'prod');
$kernel->boot();
$kernel->preHandle(Symfony\Component\HttpFoundation\Request::create('http://127.0.0.1/'));
$table = Drupal::service('scraper_check.table');
if (isset($argv[2])) {
    if ($argv[2] === 'said') {
        echo $table->get('together');
    }
    for ($i = 0; $i < (int) $argv[2]; $i++) {
        $table->incr('together', 600);
    }
    exit;
}
$wrong = [];
$is = static function (string $what, mixed $expected, mixed $found) use (&$wrong): void {
    if ($expected !== $found) {
        $wrong[] = "$what: expected " . json_encode($expected) . ', got ' . json_encode($found);
    }
};
$old = static fn (string $key) => Drupal::database()->update('scraper_check')->fields(['expires' => time() - 1])->condition('id', '%' . md5($key), 'LIKE')->execute();
$count = static fn (): int => (int) Drupal::database()->select('scraper_check')->countQuery()->execute()->fetchField();
$is('counting', [1, 2, 3, '3'], [$table->incr('n', 60), $table->incr('n', 60), $table->incr('n', 60), $table->get('n')]);
$old('n');
$is('over', [null, 1, 2], [$table->get('n'), $table->incr('n', 60), $table->incr('n', 60)]);
$is('add', [true, false, 'x'], [$table->add('a', 'x', 60), $table->add('a', 'y', 60), $table->get('a')]);
$old('a');
$is('add again when over', [true, 'z'], [$table->add('a', 'z', 60), $table->get('a')]);
$table->set('s', 'one', 60);
$table->set('s', "it's \"ü\" \\ %s", 60);
$is('set', "it's \"ü\" \\ %s", $table->get('s'));
$is('big and small letters are two keys', [1, 1], [$table->incr('Key', 60), $table->incr('KEY', 60)]);
$table->delete('s');
$is('delete', null, $table->get('s'));
$table->set('scraper_check:watched:x', 'kept', 60);
$old('Key');
$before = $count();
$table->sweep();
$is('sweeping takes what is over', $before - 1, $count());
$table->sweep(0);
$is('too much: only what is kept stays', [null, 'kept'], [$table->get('n'), $table->get('scraper_check:watched:x')]);
echo implode("\n", $wrong) ?: 'the table is good';
