# StijnhauLegalBundle

Legal pages for Symfony apps, shared by [CityWars](https://github.com/stijnhau/CityWars), [Crime-Life](https://github.com/stijnhau/Crime-life) and [F1Manager](https://github.com/stijnhau/F1Manager).

- **Default texts** in English, Dutch and French: terms of service, privacy policy, cookie policy and refund policy.
- **Versions in the database.** Admins can edit a page; every edit is a new version, and old ones stay readable.
- **Acceptance.** Who agreed to which version, and when. After a change that matters, everyone is asked again.
- **A cookie notice** for apps that only set strictly necessary cookies.

> The default texts are not legal advice. Have a lawyer read them before you rely on them, above all the terms and the refund policy.

## Install

```bash
composer require stijnhau/legal-bundle
```

It needs [moderation-bundle](https://github.com/stijnhau/moderation-bundle) (who is an admin, the audit log) and [rich-text-bundle](https://github.com/stijnhau/rich-text-bundle) (which HTML a page may hold).

```php
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['page', 'version'])]
class LegalText extends AbstractLegalText {}

#[ORM\Entity]
class LegalAcceptance extends AbstractLegalAcceptance {}
```

```yaml
# config/packages/stijnhau_legal.yaml
stijnhau_legal:
    text_class: App\Entity\LegalText
    acceptance_class: App\Entity\LegalAcceptance
    app_name: My Game
    contact_email: '%env(PRIVACY_CONTACT_EMAIL)%'
    # Optional, with their defaults:
    operator: ~                        # who runs the app; without it: "the administrators"
    country: BE                        # whose law applies
    locales: [en, nl, fr]              # the first is what other languages read
    pages: [terms, privacy, cookies]   # and refund-policy
    accept: [terms]                    # what users have to accept
    enforce: true                      # stop who hasn't accepted yet
    allowed_routes: []                 # stay open to who hasn't accepted yet; * is a wildcard
    audit_action: legal.published
    admin_role: ROLE_ADMIN
```

```yaml
# config/routes/stijnhau_legal.yaml
stijnhau_legal:
    resource: '@StijnhauLegalBundle/config/routes.php'
    prefix: /legal
stijnhau_legal_accept:
    resource: '@StijnhauLegalBundle/config/routes_accept.php'
    prefix: /legal
stijnhau_legal_admin:
    resource: '@StijnhauLegalBundle/config/routes_admin.php'
    prefix: /admin/legal
    trailing_slash_on_root: false
```

An app that draws the pages itself leaves out the first and names its own route `stijnhau_legal_page`, with a `page` parameter.

Make a migration, and run this on every deploy, after the migrations:

```bash
bin/console stijnhau:legal:publish-defaults
```

It stores the default texts that are new or have changed. Pages an admin edited stay as they are. Until it has run, the pages show the default text without a date.

## The default texts

They say what the app does, and read that from the other stijnhau bundles' configuration: how long sign-in records are kept, when inactive accounts are closed, the live updates' cookie, whether there is a Google sign-in, and so on. Change a period there and the policy follows on the next deploy. `facts` overrides or adds to it:

```yaml
stijnhau_legal:
    facts:
        purchases: true    # real money, through Stripe; nothing detects this
```

The others are `avatar`, `google`, `two_factor`, `recaptcha`, `push`, `sign_in_days`, `inactive_warn_days`, `inactive_grace_days`, `deletion_grace_days`, `live_cookie` and `live_cookie_hours`.

What only your app does goes in a template that overrides a block, one per language:

```twig
{# templates/bundles/StijnhauLegalBundle/defaults/en/privacy.html.twig #}
{% extends '@!StijnhauLegal/defaults/en/privacy.html.twig' %}
{% block game %}your races, cars and drivers{% endblock %}
```

| Page | Blocks |
|---|---|
| `privacy` | `account`, `profile`, `game`, `collected` (list items), `erasure` |
| `terms` | `rules` (list items), `extra` (sections) |
| `cookies` | `cookies`, `storage` (list items) |

## Accepting

In a sign-up form, which then needs the tick:

```php
$builder->add('terms', AcceptTermsType::class);
// once the user is saved:
$legalAcceptances->accept($user);
```

Everyone else (existing users, Google sign-ups) is sent to `/legal/accept` when they open a page. Only page loads are stopped, not the requests of a page that is already open. Add the routes people need without agreeing, such as signing out and deleting their account, to `allowed_routes`.

Functional tests that sign users in directly would all end up there: set `enforce` to an environment variable (`'%env(bool:LEGAL_ENFORCE)%'`) and turn it off for them.

An admin who publishes a version with "Ask everyone to agree again" makes everyone accept it. Other changes, such as a fixed typo or a changed default, ask nothing.

## Cookie notice

```twig
{{ include('@StijnhauLegal/cookie_notice.html.twig') }}
<link rel="stylesheet" href="{{ asset('@stijnhau/legal-bundle/cookie-notice.css') }}">
<script nonce="{{ csp_nonce() }}" src="{{ asset('@stijnhau/legal-bundle/cookie-notice.js') }}" defer></script>
```

The script can also be imported as a module. Any element with `data-cookie-notice-open` brings the notice back. It only informs: an app with analytics or advertising cookies needs a real consent form instead.

## Layout

Override `page/layout.html.twig` and `admin/layout.html.twig` in `templates/bundles/StijnhauLegalBundle/`. The editor's textareas have `data-legal-editor`. For a footer:

```twig
{% for page in legal_pages() %}<a href="{{ path('stijnhau_legal_page', {page: page.value}) }}">{{ page|trans }}</a>{% endfor %}
```

## Tests

```bash
composer install && vendor/bin/phpunit
```
