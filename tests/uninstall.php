<?php
// What the module wrote to the log, and what is left when it is uninstalled.
declare(strict_types=1);

chdir("$argv[1]/web");
$request = Symfony\Component\HttpFoundation\Request::class;
$autoloader = require 'autoload.php';
$kernel = Drupal\Core\DrupalKernel::createFromRequest($request::create('http://127.0.0.1/'), $autoloader, 'prod');
$kernel->boot();
$kernel->preHandle($request::create('http://127.0.0.1/'));
foreach (Drupal::database()->select('watchdog', 'w')->fields('w', ['type', 'message', 'variables'])->condition('type', ['scraper_check', 'php'], 'IN')->execute() as $row) {
    echo "$row->type: ", strtr($row->message, array_map(strval(...), array_filter(unserialize($row->variables), is_scalar(...)))), "\n";
}
Drupal::service('module_installer')->uninstall(['scraper_check']);
echo Drupal::database()->schema()->tableExists('scraper_check') || Drupal::config('scraper_check.settings')->get() ? 'something is left' : 'gone';
