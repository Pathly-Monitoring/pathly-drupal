# Pathly

Pathly tests your site like a visitor and tells you when something breaks.

This module connects a Drupal 10 or 11 site to [Pathly](https://pathlyhq.com?utm_source=github&utm_campaign=pathly-drupal):

- **Ping**: created automatically on the address of the site as soon as the API
  key is saved. If a Ping already watches this address, the module uses it.
- **Flow**: Pathly, the AI test agent, recognizes Drupal and prepares a
  Flow (contact form stopped before sending, login page; the cart with Drupal
  Commerce when the agent proposes it). Each proposed Flow is replayed once
  before it is shown. You choose it in one click. You can also use a Flow that
  already exists in your Pathly account.
- **Proof of ownership in one click**: once the key is saved, the module asks
  Pathly for the verification tag and prints it in the head of every page
  (`<meta name="pathly-verification" ...>`). Nothing is printed before
  the connection. Cron asks again once an hour while the tag is missing.
- **"I updated" signal**: automatic after an update of Drupal core, a theme or
  a module (the cause is sent: `update_core`, `update_theme`, `update_module`),
  and by hand with the button "I just updated my site" in the report.
- **Dashboard panel**: "All good" or "1 problem on your cart", tests passed
  and proposals of the agent.
- **Languages**: English, French, Spanish, German, Italian and Brazilian
  Portuguese (`translations/*.po`, a unit test checks that no key is missing).
- **Price**: Pathly, the AI test agent: EUR 7, 19 or 49 excl. VAT per month
  and per scenario, 14-day trial.
- **Replay after updates**: the Flow (or the Ping, without a Flow) runs again
  after each update of Drupal core, a module or a theme.
- **Administration**: a "Pathly: Ping and Flow status" block (Ping and Flow
  status, date and screenshot of the last failure, plan and quotas) and the
  same report under Reports, Pathly.
- **Uptime badge**: a "Pathly uptime badge" block, linked to the Pathly status
  page. Off by default.

The module is a client of the public Pathly API. It only calls
`https://api.pathlyhq.com`.

## Requirements

- Drupal 10.3 or later, or Drupal 11.
- PHP 8.1 or later.
- A Pathly account. 14-day free trial, without a card, then from €7 per
  scenario per month excl. VAT. 50 Ping are free:
  [create a free account](https://pathlyhq.com/en/login?mode=signup&ref=drupal&utm_source=drupal&utm_medium=module).

## Installation

The module is not on drupal.org yet: install it from this repository. Both ways
below were run on Drupal 11.5 with Drush 13.

With Composer, from the root of your project:

```bash
composer config repositories.pathly vcs https://github.com/Pathly-Monitoring/pathly-drupal
composer require 'drupal/pathly:^1.1'
drush pm:install pathly
```

Without Composer, from the archive of the
[latest release](https://github.com/Pathly-Monitoring/pathly-drupal/releases/latest),
in the folder that contains `web`:

```bash
mkdir -p web/modules/contrib
REPO=https://github.com/Pathly-Monitoring/pathly-drupal
curl -fsSLO $REPO/releases/download/v1.1.0/pathly-1.1.0.tar.gz
tar -xzf pathly-1.1.0.tar.gz -C web/modules/contrib
drush pm:install pathly
```

No Drush? Enable Pathly on the Extend page (`/admin/modules`).

Installing the module sends nothing to Pathly.

## Configuration

1. In Pathly, Settings, create an API key. Prefer a key limited to one Space,
   with these scopes: `org:read`, `scenarios:read`, `scenarios:write`,
   `runs:read`, `runs:trigger`, `assistant:run`, `assistant:save`,
   `status:read`, `status:write`.
2. In Drupal, go to Configuration, Web services, Pathly
   (`/admin/config/services/pathly`) and paste the key. The Ping is created.
3. In the Flow section, confirm that you manage the site, then click "Prepare
   the Flow with the agent". Come back a minute later, choose the Flow and
   save it.
4. Place the "Pathly: Ping and Flow status" block in the administration theme,
   or in the Dashboard of Drupal CMS. It is only shown to the users with the
   "Administer Pathly" permission.
5. Optional: turn the uptime badge on, then place the "Pathly uptime badge"
   block.

A host can set the key in `settings.php` instead, for example from an
environment variable:

```php
$settings['pathly_api_key'] = getenv('PATHLY_API_KEY');
```

## How the replay after updates works

Drupal has no single hook that says "an update just finished": Composer
changes the code, then `update.php` or `drush updatedb` runs the updates and
rebuilds the caches. The module keeps a fingerprint of the installed versions
(core, modules, themes) and compares it:

- in `hook_rebuild()`, at the end of `update.php`, `drush updatedb` and
  `drush cache:rebuild`;
- in `hook_modules_installed()`, when a module is installed;
- on the `PostApplyEvent` of Package Manager (Automatic Updates, Project
  Browser);
- in `hook_cron()`, as a safety net.

The Flow runs only when the fingerprint changed, at most once every ten
minutes. Each run counts in the quotas of your Pathly plan.

## Good to know

- **Test carts.** A Flow on a shop puts a product in a cart, up to the checkout
  page. Nothing is paid and no order is placed, but abandoned cart reminders
  may count these carts. Exclude them if needed.
- **Data sent to Pathly.** Only the address of the site, and the versions of
  Drupal and of the module (in the User-Agent header). No customer, order or
  visitor data. Nothing is sent before the API key is saved.
- **The API key** is kept in the State API: it is not exported with the
  configuration. It is never shown after it is saved, and never logged.
- **The badge** is an image loaded from `api.pathlyhq.com` by the browser of
  your visitors. It is off by default.
- **Uninstall** removes the settings, the key and everything the module kept.
  If the module published the status page for the badge, it unpublishes it.
  The Ping and the Flow stay in your Pathly account.

## Development

```bash
cd web/modules/custom/pathly
# Unit tests, coverage of lines and branches (must be 100 %, Xdebug).
../../../../vendor/bin/phpunit --testsuite unit
php tests/coverage-check.php build/coverage.cov
# Kernel tests, on a real Drupal (SQLite).
../../../../vendor/bin/phpunit --testsuite kernel --no-coverage
# Coding standards (Drupal, DrupalPractice).
../../../../vendor/bin/phpcs

# Integration test on a real Drupal, with a simulated Pathly API.
docker run --rm -v "$PWD:/module:ro" drupal:11-php8.4-apache \
  bash /module/tests/integration/run.sh
```

See `tests/README.md` for the Docker setup used on a workstation.

## Maintainers

- Pathly, [pathlyhq.com](https://pathlyhq.com?utm_source=github&utm_campaign=pathly-drupal)

## License

GPL-2.0-or-later. See `LICENSE.txt`.
