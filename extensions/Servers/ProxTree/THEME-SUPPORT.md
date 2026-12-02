# Theme support (ProxTree client area)

Client colours now come from the active Paymenter theme's variables
(`--color-primary`, `--color-base`, `--color-background(-secondary)`,
`--color-success/warning/error/inactive`, light + `.dark`) through the `--ptx-*` tokens
at the top of `resources/views/livewire/service/index.blade.php`.

* The JS luminance detection (`data-ptx-light`) was removed - the theme's own light/dark switch is enough.
* Hard-coded green/blue/amber/grey were replaced by the theme's success / primary / warning / inactive colours.
* Citadel's card and button radius settings are honoured; other themes fall back to the old radii.
* Any `--ptx-*` token can be overridden from the theme's CSS.

## Fixes
* The page now measures a fixed/sticky theme header and starts below it, so the title, "Renews on" line
  and status badge are no longer hidden behind the header.
