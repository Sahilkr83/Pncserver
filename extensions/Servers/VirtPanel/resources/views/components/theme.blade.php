{{--
    VirtPanel theme bridge.

    Every colour, radius and surface used by the client area is derived from the
    variables the ACTIVE Paymenter theme already exposes (--color-primary,
    --color-base, --color-background, --color-background-secondary, --color-success,
    --color-warning, --color-error, --color-info, light + .dark). Nothing here is
    hard-coded to one palette, so any theme (default, Citadel, a custom one) is
    picked up automatically, including its light/dark switch.

    Optional: a theme can fine-tune the extension by setting any --vp-* token
    (for example --vp-radius or --vp-accent) in its own CSS.
    Citadel's --citadel-card-radius / --citadel-button-radius are honoured too.
--}}
<style>
    .vp-app, .vpd, .vp-tokens {
        /* Surfaces and text */
        --vp-page: hsl(var(--color-background));
        --vp-surface: hsl(var(--color-background-secondary));
        --vp-surface-2: hsl(var(--color-base) / .045);
        --vp-border: hsl(var(--color-base) / .12);
        --vp-text: hsl(var(--color-base));
        --vp-muted: hsl(var(--color-base) / .62);

        /* Accent (the theme's primary colour) */
        --vp-accent: hsl(var(--color-primary));
        --vp-accent-soft: hsl(var(--color-primary) / .13);
        --vp-accent-text: hsl(var(--color-primary));
        --vp-on-accent: #fff;

        /* Status colours (the theme's own success / warning / error / info) */
        --vp-ok: hsl(var(--color-success, 142 71% 45%));
        --vp-warn: hsl(var(--color-warning, 25 95% 53%));
        --vp-bad: hsl(var(--color-error, 0 75% 60%));
        --vp-info: hsl(var(--color-info, 210 100% 60%));
        --vp-idle: hsl(var(--color-inactive, 0 0% 63%));
        --vp-ok-soft: hsl(var(--color-success, 142 71% 45%) / .14);
        --vp-warn-soft: hsl(var(--color-warning, 25 95% 53%) / .14);
        --vp-bad-soft: hsl(var(--color-error, 0 75% 60%) / .13);
        --vp-info-soft: hsl(var(--color-info, 210 100% 60%) / .14);
        --vp-ok-text: var(--vp-ok);
        --vp-warn-text: var(--vp-warn);
        --vp-bad-text: var(--vp-bad);
        --vp-on-ok: #fff;
        --vp-on-bad: #fff;

        /* Component shortcuts */
        --vp-reset-bg: var(--vp-warn-soft);
        --vp-reset-text: var(--vp-warn-text);
        --vp-stop-bg: var(--vp-bad-soft);
        --vp-stop-text: var(--vp-bad-text);
        --vp-neutral-btn: var(--vp-surface);
        --vp-shadow: 0 1px 2px hsl(var(--color-base) / .05), 0 6px 20px -10px hsl(var(--color-base) / .16);

        /* Shape (follows Citadel's radius settings when present) */
        --vp-radius: var(--citadel-card-radius, 1.125rem);
        --vp-radius-sm: var(--citadel-button-radius, .75rem);
    }

    /* Refinements for browsers that support colour-mix / relative colours:
       readable status text on any background, and black/white text on the accent. */
    @supports (color: color-mix(in srgb, red, blue)) {
        .vp-app, .vpd, .vp-tokens {
            --vp-surface-2: color-mix(in srgb, hsl(var(--color-base)) 4%, hsl(var(--color-background-secondary)));
            --vp-accent-text: color-mix(in srgb, hsl(var(--color-primary)) 80%, hsl(var(--color-base)));
            --vp-ok-text: color-mix(in srgb, var(--vp-ok) 72%, hsl(var(--color-base)));
            --vp-warn-text: color-mix(in srgb, var(--vp-warn) 72%, hsl(var(--color-base)));
            --vp-bad-text: color-mix(in srgb, var(--vp-bad) 72%, hsl(var(--color-base)));
        }
    }
    @supports (color: lch(from red l c h)) {
        .vp-app, .vpd, .vp-tokens {
            --vp-on-accent: lch(from hsl(var(--color-primary)) clamp(0, (49.44 - l) * infinity, 100) 0 0);
            --vp-on-ok: lch(from hsl(var(--color-success, 142 71% 45%)) clamp(0, (49.44 - l) * infinity, 100) 0 0);
            --vp-on-bad: lch(from hsl(var(--color-error, 0 75% 60%)) clamp(0, (49.44 - l) * infinity, 100) 0 0);
        }
    }

    /* Utility classes used inside the pages: always follow the readable token,
       whatever the theme chose for its own "muted" colour. */
    .vp-app .text-muted, .vpd .text-muted { color: var(--vp-muted); }
</style>
