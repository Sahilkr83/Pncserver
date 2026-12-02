@php

    $customHtml = (string) ($block['custom_html'] ?? '');
    $customHook = trim((string) ($block['custom_hook'] ?? ''));
    $customHooksUsed = 0;
    $customHooksFilled = 0;

    if ($customHtml !== '' && function_exists('hook')) {
        $customHtml = preg_replace_callback(
            '/\{!!\s*hook\(\s*[\'"]([^\'"]+)[\'"]\s*\)\s*!!\}|\{\{\s*hook\(\s*[\'"]([^\'"]+)[\'"]\s*\)\s*\}\}/',
            function ($matches) use (&$customHooksUsed, &$customHooksFilled) {
                $name = ($matches[1] ?? '') !== '' ? $matches[1] : ($matches[2] ?? '');
                if ($name === '') {
                    return '';
                }
                $customHooksUsed++;
                try {
                    $output = (string) hook($name);
                } catch (\Throwable $e) {
                    $output = '';
                }
                if (trim($output) !== '') {
                    $customHooksFilled++;
                }
                return $output;
            },
            $customHtml
        );
    }

    $customHookHtml = '';
    if ($customHook !== '' && function_exists('hook')) {
        $customHooksUsed++;
        try {
            $customHookHtml = trim((string) hook($customHook));
        } catch (\Throwable $e) {
            $customHookHtml = '';
        }
        if ($customHookHtml !== '') {
            $customHooksFilled++;
        }
    }

    $customCss = [];
    if (trim($customHtml) !== '') {
        $customHtml = citadel_balance_html($customHtml);
        $customHtml = (string) preg_replace_callback(
            '/(<script\b[^>]*>.*?<\/script\s*>|<template\b[^>]*>.*?<\/template\s*>|<textarea\b[^>]*>.*?<\/textarea\s*>|<!--.*?-->)|<style\b[^>]*>(.*?)<\/style\s*>|(<link\b[^>]*>)/is',
            function ($m) use (&$customCss) {
                if (($m[1] ?? '') !== '') {
                    return $m[1];
                }
                if (isset($m[3]) && $m[3] !== '') {
                    if (preg_match('/\brel\s*=\s*["\']?[^"\'>]*\bstylesheet\b/i', $m[3])
                        && preg_match('/\bhref\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $m[3], $h)) {
                        $href = html_entity_decode(($h[1] ?? '') !== '' ? $h[1] : ((($h[2] ?? '') !== '') ? $h[2] : ($h[3] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        if ($href !== '') {
                            $customCss[] = ['type' => 'link', 'href' => $href];
                        }
                        return '';
                    }
                    return $m[3];
                }
                $customCss[] = ['type' => 'inline', 'css' => (string) ($m[2] ?? '')];
                return '';
            },
            $customHtml
        );
    }

    $customHasHtml = trim($customHtml) !== '';
    if ($customHasHtml && $customHooksUsed > 0 && $customHooksFilled === 0) {
        $customProbe = (string) preg_replace('/<(script|noscript)\b[^>]*>.*?<\/\1\s*>/is', ' x ', $customHtml);
        $customProbe = strip_tags($customProbe, '<img><svg><video><audio><iframe><canvas><picture><object><embed><input><button><select><textarea>');
        if (trim(html_entity_decode($customProbe, ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
            $customHasHtml = false;
        }
    }
    if (! $customHasHtml) {
        $customCss = [];
    }

    $customId = 'cb' . bin2hex(random_bytes(6));
@endphp

@if ($customHasHtml || $customHookHtml !== '')
    @if (! empty($customCss))
        @once
            <script>
                (function () {
                    if (window.citadelScopeCustom) {
                        return;
                    }
                    function kind(rule) {
                        return (rule && rule.constructor && rule.constructor.name) || Object.prototype.toString.call(rule).slice(8, -1) || '';
                    }
                    function split(text) {
                        var parts = [], depth = 0, quote = '', cur = '';
                        for (var i = 0; i < text.length; i++) {
                            var ch = text.charAt(i);
                            if (quote) {
                                cur += ch;
                                if (ch === quote && text.charAt(i - 1) !== '\\') {
                                    quote = '';
                                }
                                continue;
                            }
                            if (ch === '"' || ch === "'") {
                                quote = ch;
                            } else if (ch === '(' || ch === '[') {
                                depth++;
                            } else if (ch === ')' || ch === ']') {
                                depth--;
                            } else if (ch === ',' && depth === 0) {
                                parts.push(cur);
                                cur = '';
                                continue;
                            }
                            cur += ch;
                        }
                        parts.push(cur);
                        return parts.map(function (p) { return p.trim(); }).filter(function (p) { return p !== ''; });
                    }
                    function prefix(sel, scope) {
                        var m = sel.match(/^(html|body|:root)(?![\w-])((?:[.#\[:][^\s>+~]*)?)\s*([\s\S]*)$/i);
                        if (!m) {
                            return scope + ' ' + sel;
                        }
                        if (m[2]) {
                            return m[1] + m[2] + ' ' + scope + (m[3] ? ' ' + m[3] : '');
                        }
                        return m[3] ? prefix(m[3], scope) : scope;
                    }
                    function parse(css, use) {
                        try {
                            if (window.CSSStyleSheet && 'replaceSync' in CSSStyleSheet.prototype) {
                                var sheet = new CSSStyleSheet();
                                sheet.replaceSync(css);
                                return use(sheet.cssRules);
                            }
                        } catch (e) {
                        }
                        var el = null;
                        try {
                            el = document.createElement('style');
                            el.setAttribute('media', 'not all');
                            el.textContent = css;
                            (document.head || document.documentElement).appendChild(el);
                            return use(el.sheet ? el.sheet.cssRules : []);
                        } catch (e) {
                            return use([]);
                        } finally {
                            if (el && el.parentNode) {
                                el.parentNode.removeChild(el);
                            }
                        }
                    }
                    function walk(list, scope, suffix, frames, out) {
                        Array.prototype.forEach.call(list || [], function (rule) {
                            var name = kind(rule);
                            var type = rule.type;
                            var text = rule.cssText || '';
                            if (type === 7 || name === 'CSSKeyframesRule') {
                                var renamed = rule.name + '-' + suffix;
                                frames[rule.name] = renamed;
                                out.top += text.replace(/^(@[-\w]*keyframes\s+)([^\s{]+)/i, '$1' + renamed) + '\n';
                                return;
                            }
                            if (type === 1 || (rule.selectorText !== undefined && rule.style)) {
                                if (String(rule.selectorText).trim().charAt(0) === '@') {
                                    return;
                                }
                                out.body += split(rule.selectorText).map(function (s) { return prefix(s, scope); }).join(', ') + ' ' + text.slice(text.indexOf('{')) + '\n';
                                return;
                            }
                            if (type === 3 || type === 6 || type === 10 || name === 'CSSImportRule' || name === 'CSSPageRule' || name === 'CSSNamespaceRule') {
                                return;
                            }
                            if (name === 'CSSPropertyRule') {
                                if (String(rule.name || '').indexOf('--tw-') !== 0) {
                                    out.top += text + '\n';
                                }
                                return;
                            }
                            if (rule.cssRules) {
                                var inner = {top: '', body: ''};
                                walk(rule.cssRules, scope, suffix, frames, inner);
                                out.top += inner.top;
                                if (inner.body) {
                                    out.body += text.slice(0, text.indexOf('{')) + '{\n' + inner.body + '}\n';
                                }
                                return;
                            }
                            out.top += text + '\n';
                        });
                        return out;
                    }
                    function absolutize(css, base) {
                        return css.replace(/url\(\s*(['"]?)([^'")]+)\1\s*\)/g, function (all, q, u) {
                            if (/^(data:|https?:|\/\/|#)/i.test(u)) {
                                return all;
                            }
                            try {
                                return 'url("' + new URL(u, base).href + '")';
                            } catch (e) {
                                return all;
                            }
                        });
                    }
                    function imports(css, base) {
                        var urls = [];
                        css = css.replace(/@import\s+(?:url\(\s*)?(['"]?)([^'")\s;]+)\1\s*\)?[^;]*;/gi, function (all, q, u) {
                            try {
                                urls.push(new URL(u, base || document.baseURI).href);
                            } catch (e) {
                            }
                            return '';
                        });
                        return {css: css, urls: urls};
                    }
                    function scoped(css, scope, suffix) {
                        var frames = {};
                        var out = parse(css, function (list) {
                            return walk(list, scope, suffix, frames, {top: '', body: ''});
                        });
                        var names = Object.keys(frames);
                        var body = names.length ? out.body.replace(/(animation(?:-name)?\s*:\s*)([^;}]+)/gi, function (all, prop, value) {
                            return prop + value.replace(/[-\w]+/g, function (token) {
                                return Object.prototype.hasOwnProperty.call(frames, token) ? frames[token] : token;
                            });
                        }) : out.body;
                        return out.top + body;
                    }
                    function remote(url, scope, suffix, depth) {
                        if (depth > 2 || !window.fetch) {
                            return Promise.resolve('');
                        }
                        return fetch(url, {credentials: 'omit'}).then(function (r) {
                            return r.ok ? r.text() : '';
                        }).catch(function () {
                            return '';
                        }).then(function (css) {
                            if (!css) {
                                return '';
                            }
                            var ex = imports(absolutize(css, url), url);
                            return Promise.all(ex.urls.map(function (u) {
                                return remote(u, scope, suffix, depth + 1);
                            })).then(function (parts) {
                                return parts.join('\n') + '\n' + scoped(ex.css, scope, suffix);
                            });
                        });
                    }
                    window.citadelScopeCustom = function (id) {
                        var host = document.querySelector('[data-citadel-custom="' + id + '"]');
                        var data = document.querySelector('script[data-citadel-custom-css="' + id + '"]');
                        if (!host || !data || host.getAttribute('data-citadel-scoped') === '1') {
                            return;
                        }
                        host.setAttribute('data-citadel-scoped', '1');
                        var items = [];
                        try {
                            items = JSON.parse(data.textContent || '[]') || [];
                        } catch (e) {
                            items = [];
                        }
                        var scope = '[data-citadel-custom="' + id + '"]';
                        var anchor = host.firstChild;
                        items.forEach(function (item) {
                            var style = document.createElement('style');
                            host.insertBefore(style, anchor);
                            if (item && item.type === 'inline') {
                                var ex = imports(String(item.css || ''), document.baseURI);
                                style.textContent = scoped(ex.css, scope, id);
                                if (ex.urls.length) {
                                    Promise.all(ex.urls.map(function (u) {
                                        return remote(u, scope, id, 0);
                                    })).then(function (parts) {
                                        style.textContent = parts.join('\n') + '\n' + style.textContent;
                                    });
                                }
                            } else if (item && item.type === 'link' && item.href) {
                                var href;
                                try {
                                    href = new URL(String(item.href), document.baseURI).href;
                                } catch (e) {
                                    return;
                                }
                                remote(href, scope, id, 0).then(function (css) {
                                    style.textContent = css;
                                });
                            }
                        });
                    };
                })();
            </script>
        @endonce
    @endif
    <section class="citadel-custom-block w-full">
        @if ($customHasHtml)
            <div class="citadel-custom-html" data-citadel-custom="{{ $customId }}" wire:ignore>{!! $customHtml !!}</div>
            @if (! empty($customCss))
                <script type="application/json" data-citadel-custom-css="{{ $customId }}">@json($customCss)</script>
                <script>window.citadelScopeCustom && window.citadelScopeCustom('{{ $customId }}');</script>
            @endif
        @endif

        @if ($customHookHtml !== '')
            <div class="citadel-hook-slot">{!! $customHookHtml !!}</div>
        @endif
    </section>
@endif
