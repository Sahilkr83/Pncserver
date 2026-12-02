# Theme support (VirtPanel client area)

The client area no longer ships its own colour palette. All colours, surfaces and
radii are derived from the variables of the active Paymenter theme
(`--color-primary`, `--color-base`, `--color-background`, `--color-background-secondary`,
`--color-success/warning/error/info/inactive`, light + `.dark`), so any theme applies
automatically, including its light/dark switch. Citadel's `--citadel-card-radius`
and `--citadel-button-radius` are honoured as well.

* `resources/views/components/theme.blade.php` – the token bridge (`--vp-*`).
* `layout.blade.php`, `client/shared.blade.php` – use the tokens; the old fixed blue palette and
  the override of Paymenter's own `--color-*` variables were removed.
* A theme can still fine-tune the extension by setting any `--vp-*` token in its CSS
  (e.g. `--vp-radius`, `--vp-accent`).
* Make sure the theme's Tailwind build scans `extensions/**/*.blade.php`
  (Citadel already does).

## Fixes in this build
* Power buttons (Start / Shutdown / Reboot / Reset / Stop) used the theme's `$store.confirmation`
  dialog. Themes that never mount that dialog (Citadel) showed nothing, so the buttons looked dead.
  The layout now ships its own confirm dialog, which works on every theme.
* The page now measures a fixed/sticky theme header and starts below it, so the "Menu" bar and
  breadcrumb are no longer hidden behind the header (desktop sidebar clears it too).

## Settings
* "Send test e-mail" (Settings -> Notifications -> Admin alert e-mail) is now a visible text link above the
  field instead of an icon-only button inside the input.
