# drupal-scraper-check

An **"Are you human?" page for the visitors of your Drupal site who look like scrapers and AI crawlers**, and only for them.

Most people never see it. A visitor who does ticks a box once and isn't asked again for 12 hours. **No address is ever blocked**:
everybody gets the check instead, so a real person behind a VPN can go on.

## Set it up

Drupal 11.2 or newer, or 12.

```
composer require jdoder260/drupal-scraper-check
```

1. Switch it on: **Extend > Scraper Check**.
2. Make two free keys for your site at [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/) (or hCaptcha, or reCAPTCHA v2).
   Your site doesn't have to be behind Cloudflare.
3. Put them in at **Configuration > System > Scraper Check**.
4. Press **Download the address lists now** there. It takes a minute or two. After that Drupal's cron does it every week.

The page says "The check is working" when all is there. Not sure yet? Tick **Only watch** first: it counts who would be asked, and asks nobody.

**Look at one thing:** the page says which address it takes *you* for. If that isn't yours, there is a proxy in front of your site: set Drupal's
[reverse_proxy](https://www.drupal.org/node/425990) in `settings.php`, or fill in the **Address header**.

## Who is asked

Programs that say they are scrapers, addresses of known scrapers, rented servers, VPNs and Tor, browsers that don't send what a real one always
sends, whoever asks for hidden files like `/.env`, and anybody who opens more than 60 different pages in a minute.

**Never asked:** people who are signed in, whoever passed, the real crawlers of Google, Bing, Apple and DuckDuckGo,
uptime monitors, your own server, and anything but opening a page. When something breaks (the store, the lists, the provider), the visitor gets through.

## In Drupal

* **Drupal's page cache** can stay on: the check looks at a visit before the cache answers it, and the check itself is never kept. A cache in front of Drupal
  (Varnish, a CDN) answers for the pages it kept, and those never reach the check.
* **Never asked at:** signing in, cron, JSON:API, `/rss.xml`, and files, also the pictures Drupal makes itself.
* **The secret key** can be in `settings.php` instead, so that it isn't exported with your configuration:
  `$config['scraper_check.settings']['secret_key'] = '...';`
* **Several servers:** counts are in a table of Drupal's own database, so they all share them.
* **Every other setting** of scraper-check, in `settings.php`:

```php
$settings['scraper_check'] = ['ask_names' => ['SomeBot']];
```

* **On the command line**, in Drupal 12:

```
vendor/bin/dr scraper-check explain 203.0.113.9       would this address be asked, and why?
vendor/bin/dr scraper-check report                    who was asked, day by day
vendor/bin/dr scraper-check kept-about 203.0.113.9    what is kept about somebody, --delete takes it away
```

* **Uninstalling** deletes everything it kept.

## Settings and the rest

[Every setting](https://github.com/JDODER260/scraper-check-php#settings) is explained at scraper-check, which holds all the rules.

* Your server sends nothing about your visitors to anybody. Only who is asked meets the provider, who then sees their address and browser.
  [Words for your privacy policy](https://jdoder260.github.io/django-scraper-check/legal/).
* **Not in this version**, but in [the one for Django](https://github.com/JDODER260/django-scraper-check): learning from your own visits, and admin pages.
* A scraper that runs a real browser on a home connection and reads slowly gets in. This makes copying a whole site slow and dear, not impossible.

## Use at your own risk

This comes as it is, with no warranty. You are responsible for your own site and for keeping to the laws that apply to it. As far as the law allows, the
authors aren't liable for anything that comes from using it. [The whole notice](https://github.com/JDODER260/drupal-scraper-check/blob/main/DISCLAIMER.md).

[MIT](https://github.com/JDODER260/drupal-scraper-check/blob/main/LICENSE). This project has nothing to do with Cloudflare, hCaptcha, Google or any other company named here.
