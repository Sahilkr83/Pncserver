<?php

namespace App\Support;

use RuntimeException;

final class LocalIntegrations
{
    public const BLOCKED = 'External integrations are disabled in local and testing environments.';

    public static function restricted(): bool
    {
        return app()->environment('local', 'testing')
            || in_array(getenv('APP_ENV'), ['local', 'testing'], true);
    }

    public static function blocksSettingOverride(string $override): bool
    {
        return self::restricted() && ($override === 'app.url' || str_starts_with($override, 'mail.'));
    }

    public static function safeSettings(): array
    {
        return [
            'app_url' => 'http://localhost:8080',
            'captcha' => 'disabled',
            'debug' => false,
            'oauth_google' => false,
            'oauth_github' => false,
            'oauth_discord' => false,
            'ticket_mail_piping' => false,
            'trusted_proxies' => [],
        ];
    }

    public static function requireExternalAccess(): void
    {
        if (self::restricted()) {
            throw new RuntimeException(self::BLOCKED);
        }
    }
}
