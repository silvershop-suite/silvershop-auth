# silvershop-suite/auth

Storefront customer authentication for [SilverShop](https://github.com/silvershop/silvershop-core).

Out of the box, [`silverstripe/login-forms`](https://github.com/silverstripe/silverstripe-login-forms)
hijacks every `Security` action: it swaps the theme list for its own CMS-styled theme and strips the
`Page` wrapper, so `/Security/login` is the generic admin login and nothing a storefront theme ships
under `templates/SilverStripe/Security/…` can ever render. This module makes the sign-in, lost-password,
change-password and sign-out screens render **inside the shop theme** again, adds a proper **create-account
flow** (a styled second panel on the login page and a standalone `/register` page), redirects customers
to their account after signing in, and exposes an **authenticator-agnostic "other ways to sign in" seam**
so social / passwordless methods slot in without template changes.

The module ships functional, unstyled fallback templates so it works on any theme (including the
Silverstripe starter theme). The "sign in and register" part of
[`silvershop-suite/storefront-components`](https://github.com/silvershop-suite/silvershop-storefront-components)
ships styled ones that follow the site's own look.

## Requirements

- PHP 8.3+
- `silverstripe/framework` ^6, `silverstripe/cms` ^6
- `silvershop/core` ^6.2

Optional (soft dependencies, picked up automatically when present):

- `silverstripe/login-forms` — neutralised so the theme can render the login screen (kept installed and
  inert; also required by `silverstripe/mfa`).
- `silverstripe/mfa` — the second-factor step renders inside the same login shell.
- `silvershop-suite/newsletter` — adds a GDPR newsletter opt-in (double opt-in) to the registration form.
- `silverstripe/spamprotection` — adds spam protection + a honeypot to the registration form.

## How it works

### Neutralising login-forms

`_config.php` removes login-forms' `EnablerExtension` from `Security` at boot, guarded by `class_exists()`
and the `frontend_security` flag:

```php
if (class_exists(EnablerExtension::class) && AuthConfig::config()->get('frontend_security')) {
    Security::remove_extension(EnablerExtension::class);
}
```

This restores vanilla `Security` rendering (themes untouched, `page_class` kept) so the storefront's
`Page.ss` + `templates/SilverStripe/Security/Layout/*.ss` apply. login-forms stays installed (so
`silverstripe/mfa`, which hard-requires it, keeps working) — it is simply inert. Set
`SilverShop\Auth\AuthConfig.frontend_security: false` to keep the stock CMS login screen.

> **Note:** with the extension neutralised, CMS editors sign in on the storefront-styled `/Security/login`
> page (standard pre-login-forms behaviour; `/admin` redirects there and back). `/CMSSecurity/login` is
> untouched.

### Post-sign-in redirect

When `redirect_to_account` is on and the project has not set its own destinations, the module points
`Security.default_login_dest` and `Security.default_reset_password_dest` at the `AccountPage` at runtime,
so a customer with no `BackURL` lands on their account rather than the home page.

### After signing out

The customer lands on the sign-in page with "You're signed out. See you soon.". A link with its own `BackURL`, such as the one
in the CMS, goes there.

## Configuration

```yaml
SilverShop\Auth\AuthConfig:
  frontend_security: true          # neutralise login-forms; render in the shop theme
  register_url_segment: 'register' # address of the create-account page, e.g. 'klant/aanmelden'
  primary_authenticator: 'default' # which Security.Authenticators key is THE sign-in form
  redirect_to_account: true        # default_login_dest / default_reset_password_dest -> AccountPage
  consent_required: true           # require the AgreeTerms checkbox on registration
  newsletter_optin: 'auto'         # auto | always | never (auto = when silvershop-suite/newsletter is installed)
  register_max_attempts: 10        # at most this many tries per visitor ...
  register_attempt_minutes: 10     # ... within this many minutes
  existing_account_notice_minutes: 60 # at most one "you already have an account" email per address in this time
```

### An address that already has an account

The form doesn't say so, because that would tell anybody which addresses have an account. It answers "Thanks. We sent an
email to … with the next step.", and the owner gets an email with a link to sign in and one to choose a new password
(templates `SilverShop/Auth/Email/ExistingAccountEmail.ss` and `ExistingAccountEmailPlain.ss`). A new account is signed in
right away.

## Theming guide

The module owns the flow + config; your theme owns the look. Turn on the sign-in part of
`silvershop-suite/storefront-components`, or override these template paths in your theme:

| Screen | Template path (under `templates/`) |
|---|---|
| Sign-in (two-panel) | `SilverStripe/Security/Layout/Security_login.ss` |
| Lost password | `SilverStripe/Security/Layout/Security_lostpassword.ss` |
| Reset link sent | `SilverStripe/Security/Layout/Security_passwordsent.ss` |
| Choose a new password | `SilverStripe/Security/Layout/Security_changepassword.ss` |
| Sign-out confirmation | `SilverStripe/Security/Layout/Security_logout.ss` |
| Fallback Security page | `SilverStripe/Security/Layout/Security.ss` |
| Multi-authenticator split | `SilverStripe/Security/Security_MultiAuthenticatorTabbedForms.ss` |
| Login form | `SilverStripe/Security/MemberAuthenticator/Includes/MemberLoginForm.ss` |
| Lost-password form | `SilverStripe/Security/MemberAuthenticator/Includes/LostPasswordForm.ss` |
| Change-password form | `SilverStripe/Security/MemberAuthenticator/Includes/ChangePasswordForm.ss` |
| Logout form | `SilverStripe/Security/Includes/LogoutForm.ss` |
| Register page | `SilverShop/Auth/Layout/Register.ss` |
| Register form | `SilverShop/Auth/Form/Includes/RegisterForm.ss` |

### Template seams

Available as globals in any template (via `AuthTemplateGlobals`):

- `$RegisterForm` — the create-account form (posts to `register/RegisterForm`; same form on the login
  page's second panel and the standalone `/register`, so a failed submit restores onto either).
- `$RegisterLink` — URL of the standalone register page.
- `$CanRegister` — membership creation is enabled and nobody is signed in.
- `$LoginAlternatives` — an `ArrayList` of link-style sign-in methods (see the seam below). Renders
  0 / 1 / several cleanly.
- `$IsPrimaryAuthenticator($AuthenticatorClass)` — true for the configured primary authenticator (the
  form) vs. every other registered authenticator (the "or continue with" slot). MFA's drop-in
  replacement of the `default` key is picked up without hard-coding a class.

### PHP seams

- `updateLoginAlternatives(ArrayList $list)` — hook on `Security` for link-style methods (magic link,
  passkey). Push `ArrayData` rows with `Title`, `Link`, `Icon`, `Description`, `Template`, `Sort`.
- `onAfterRegister(Member $member, array $data)` — hook on `RegisterForm`, fired after a member is
  created and before sign-in.

### Other sign-in methods

Nothing is hard-coded. `Security::login()` already iterates every registered `Authenticator`; the theme's
`Security_MultiAuthenticatorTabbedForms.ss` renders the primary one as the form and loops the rest into
the slot, and `$LoginAlternatives` adds link-style methods. A module that registers an authenticator
(OAuth, MFA) or hooks `updateLoginAlternatives` (passwordless) appears with no change here.

## i18n

Module strings and a handful of overrides of leaking core keys (`Member.ERRORWRONGCRED`,
`Security.CONFIRMLOGOUT` / `.PASSWORDRESETSENTTEXT` / `.NOTERESETPASSWORD`, `AccountPage.Login` /
`.LoginAgain`) ship in `lang/` for en, nl, de, fr, es, it. Because the module loads after framework and
core, its translations win. If a project needs to override them further, add keys in `app/lang/`.

## Licence

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.
