<?php

namespace Paymenter\Extensions\Others\PNCSupport\Services;

use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Throwable;

final class Installer
{
    /**
     * Seeds default statuses and priorities. Idempotent: existing rows
     * (including admin edits) are never overwritten.
     */
    public static function seed(): void
    {
        try {
            $statuses = [
                ['open', 'Open', 'blue', 'open', true, 10],
                ['in_progress', 'In Progress', 'blue', 'open', false, 20],
                ['waiting_customer', 'Waiting for Customer', 'amber', 'waiting_customer', false, 30],
                ['waiting_staff', 'Waiting for Staff', 'amber', 'waiting_staff', false, 40],
                ['on_hold', 'On Hold', 'gray', 'on_hold', false, 50],
                ['resolved', 'Resolved', 'green', 'resolved', false, 60],
                ['closed', 'Closed', 'gray', 'closed', false, 70],
            ];

            foreach ($statuses as [$key, $name, $color, $behavior, $default, $order]) {
                Status::firstOrCreate(['key' => $key], [
                    'name' => $name, 'color' => $color, 'behavior' => $behavior,
                    'is_default' => $default, 'is_system' => true, 'sort_order' => $order,
                ]);
            }

            $priorities = [
                ['low', 'Low', 'gray', 10],
                ['medium', 'Medium', 'blue', 20],
                ['high', 'High', 'amber', 30],
                ['urgent', 'Urgent', 'red', 40],
            ];

            foreach ($priorities as [$key, $name, $color, $weight]) {
                Priority::firstOrCreate(['key' => $key], [
                    'name' => $name, 'color' => $color, 'weight' => $weight, 'is_system' => true,
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
