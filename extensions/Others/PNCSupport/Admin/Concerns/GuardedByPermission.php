<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Concerns;

/**
 * Resource authorisation from one admin.pncsupport.* permission.
 * Every list, form and action goes through these checks on the server.
 */
trait GuardedByPermission
{
    abstract protected static function permission(): string;

    protected static function allowed(): bool
    {
        return auth()->check() && auth()->user()->hasPermission(static::permission());
    }

    public static function canViewAny(): bool
    {
        return static::allowed();
    }

    public static function canCreate(): bool
    {
        return static::allowed();
    }

    public static function canEdit($record): bool
    {
        return static::allowed();
    }

    public static function canDelete($record): bool
    {
        return static::allowed();
    }

    public static function canDeleteAny(): bool
    {
        return static::allowed();
    }
}
