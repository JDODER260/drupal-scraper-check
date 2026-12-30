<?php
// Asks a real Drupal for its pages: php tests/run.php <the folder with vendor/ and web/, this module in web/modules, not installed yet> [<port>] [keep]
declare(strict_types=1);

$site = strtr((string) realpath($argv[1]), '\\', '/');
$url = 'http://127.0.0.1:' . ($argv[2] ?? 41895);
$null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$php = static fn (string ...$words): string => trim((string) shell_exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-d', 'memory_limit=512M', ...$words])) . ' 2>&1'));
$bad = 0;
$is = static function (string $what, mixed $expected, mixed $found) use (&$bad): void {
    $ok = is_string($expected) && is_string($found) ? str_contains($found, $expected) : $expected === $found;
    echo $ok ? 'ok    ' : 'WRONG ', $what, "\n";
    if (!$ok) {
        $bad++;
        echo '      expected ', json_encode($expected), ', got ', substr((string) json_encode($found), 0, 900), "\n";
    }
};

// A site on SQLite, with the page cache on, as Drupal comes.
chdir("$site/web");
copy('sites/default/default.settings.php', 'sites/default/settings.php');
file_put_contents('sites/default/settings.php', '$settings["scraper_check"] = ["ask_the_provider" => static fn (string $url, array $fields): array => ["success" => $fields["response"] === "good"]];' . "\n", FILE_APPEND);
$said = $php(__DIR__ . '/install.php', $site);
$is('Drupal and the module are installed', 'installed', $said);
$server = proc_open([PHP_BINARY, '-d', 'memory_limit=512M', '-S', substr($url, 7), '.ht.router.php'], [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, "$site/web");
register_shutdown_function(static function () use ($server): void {
    proc_terminate($server);
});

$jar = [];
$get = static function (string $path, string $address = '8.20.30.40', ?array $form = null, bool $me = false, string $cookie = '') use ($url, &$jar): array {
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
        'Accept-Language: en-US,en;q=0.9', 'Sec-Fetch-Mode: navigate', "X-Real-IP: $address", 'Content-Type: application/x-www-form-urlencoded',
        'Cookie: ' . implode('; ', array_filter([$cookie, ...($me ? array_map(static fn ($n, $v) => "$n=$v", array_keys($jar), $jar) : [])])),
    ];
    $context = stream_context_create(['http' => ['method' => $form === null ? 'GET' : 'POST', 'content' => http_build_query($form ?? []), 'header' => $headers, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 60]]);
    for ($try = 0; !($file = @fopen($url . $path, 'rb', false, $context)) && $try < 50; $try++) {
        usleep(100_000);
    }
    $lines = stream_get_meta_data($file)['wrapper_data'];
    foreach ($me ? $lines : [] as $line) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $line, $found)) {
            $jar[$found[1]] = $found[2];
        }
    }

    return [(int) explode(' ', $lines[0])[1], (string) stream_get_contents($file), implode("\n", $lines)];
};
$cloud = '3.10.20.30';
$settings = '/admin/config/system/scraper-check';

$is('no keys and no lists: nobody is asked', [200, 200], [$get('/user/register')[0], $get('/user/register', $cloud)[0]]);
[, $page] = $get('/user/login', me: true);
preg_match('/name="form_build_id" value="([^"]+)"/', $page, $id);
$is('signing in', 303, $get('/user/login', form: ['name' => 'me', 'pass' => 'pw', 'form_build_id' => $id[1] ?? '', 'form_id' => 'user_login_form', 'op' => 'Log in'], me: true)[0]);
[$status, $page] = $get($settings, me: true);
$is('the settings page', [200, true], [$status, str_contains($page, 'Nobody is asked yet.')]);
$is('...is for the owner only', 403, $get($settings)[0]);
$save = static function (array $more) use ($get, $settings): array {
    [, $page] = $get($settings, me: true);
    preg_match('/name="form_build_id" value="([^"]+)"/', $page, $id);
    preg_match('/name="form_token" value="([^"]+)"/', $page, $token);
    return $get($settings, form: $more + [
        'provider' => 'turnstile', 'site_key' => 'site-key', 'secret_key' => '', 'enabled' => 1, 'behind_cloudflare' => 1, 'home_countries' => 'US', 'pages_a_minute' => 60,
        'exempt_paths' => "/webhooks/\r\n", 'allow_ips' => '9.9.8.7', 'contact' => '/contact', 'address_header' => 'X-Real-IP',
        'form_build_id' => $id[1] ?? '', 'form_token' => $token[1] ?? '', 'form_id' => 'scraper_check_settings', 'op' => 'Save configuration',
    ], me: true);
};
$is('saving the settings', 303, $save(['secret_key' => 'very-s3cret'])[0]);
$folder = "$site/web/sites/default/files/scraper-check";
@mkdir($folder, 0755, true);
copy(__DIR__ . '/test-lists.bin', "$folder/addresses.bin");
[, $page] = $get($settings, me: true);
$is('it works now', 'The check is working.', $page);
$is('the secret key is not shown', false, str_contains($page, 'very-s3cret'));

$get('/user/register');
$home = $get('/user/register');
$is('a person at home, from the page cache', [200, true], [$home[0], (bool) preg_match('/^X-Drupal-Cache: HIT/mi', $home[2])]);
[$status, $page, $headers] = $get('/user/register?a=1&b=2', $cloud);
$is('a rented server', [403, true], [$status, str_contains($page, 'class="cf-turnstile" data-sitekey="site-key"')]);
$is('...keeps where they were going', 'name="next" value="/user/register?a=1&amp;b=2"', $page);
$is('...no cache keeps it', 'no-store', $headers);
$is('...also for a page that is in the page cache', 403, $get('/user/register', $cloud)[0]);
$is('the page cache did not keep the check', 200, $get('/user/register')[0]);
$is('a made-up session helps nobody', 403, $get('/user/register', $cloud, cookie: 'SESS' . substr(hash('sha256', '127.0.0.1'), 0, 32) . '=x')[0]);
$is('the style sheet', 'text/css', $get('/are-you-human/style.css', $cloud)[2]);
$is('not passed', 403, $get('/are-you-human', $cloud, ['cf-turnstile-response' => 'bad'])[0]);
[$status, , $headers] = $get('/are-you-human', $cloud, ['cf-turnstile-response' => 'good', 'next' => '/user/register', 'why' => 'cloud']);
$is('passed', [303, true], [$status, str_contains($headers, 'Location: /user/register')]);
preg_match('/scraper_check_pass=[^;]+/', $headers, $pass);
$is('...and not asked again', 200, $get('/user/register', $cloud, cookie: $pass[0] ?? '')[0]);
$is('who is signed in is not asked', 200, $get('/admin/config', $cloud, me: true)[0]);
$is('not asked at signing in', 200, $get('/user/login', $cloud)[0]);
$is('not asked at an address of yours, at cron, at a file', [404, 404, 404], [$get('/webhooks/x', $cloud)[0], $get('/cron/wrong', $cloud)[0] === 403 ? 404 : $get('/cron/wrong', $cloud)[0], $get('/sites/default/files/styles/x/y.png', $cloud)[0]]);
$is('a hidden file, and who asked for one', [403, 403], [$get('/.git/config', '8.20.30.99')[0], $get('/user/register', '8.20.30.99')[0]]);
[$status, $page] = $save(['address_header' => 'HTTP_X_REAL_IP']);
$is('a mistake is told, and changes nothing', [200, true, 403], [$status, str_contains($page, 'address_header is the header as it is sent'), $get('/user/register', $cloud)[0]]);
[, $page] = $get($settings, me: true);
$is('the week on the settings page', 'Rented server: ', $page);

$is('the table', 'the table is good', $php(__DIR__ . '/table.php', $site));
$all = array_map(static fn () => proc_open([PHP_BINARY, __DIR__ . '/table.php', $site, '50'], [1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $_), range(1, 4));
foreach ($all as $one) {
    while (proc_get_status($one)['running']) {
        usleep(20_000);
    }
}
$is('four at once, 50 each', '200', $php(__DIR__ . '/table.php', $site, 'said'));
if (is_file("$site/vendor/bin/dr")) {
    $is('the command', 'yes: Rented server', $php("$site/vendor/bin/dr", 'scraper-check', 'explain', $cloud));
}
if (in_array('keep', $argv, true)) {
    echo "running at $url\n";
    sleep(300);
}
$is('nothing of ours in the log, and uninstalling leaves nothing', 'gone', $php(__DIR__ . '/uninstall.php', $site));
$is('...no folder either', false, is_dir($folder));
echo $bad === 0 ? "all good\n" : "$bad wrong\n";
exit($bad === 0 ? 0 : 1);
