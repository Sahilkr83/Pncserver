<?php

use App\Models\User;
use App\ResellerCore\Application;
use App\ResellerCore\Settings;
use App\ResellerCore\Workflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__) . '/bootstrap.php';

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Notification::fake();

$actor = User::findOrFail((int) $argv[2]);
$record = (int) $argv[3];
$settings = Settings::with('activeForm')->findOrFail(1);
$answers = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
echo "ready\n";
flush();

try {
    if ($argv[1] === 'submit') {
        Workflow::submit($actor, [
            'form_version' => $settings->active_form_id,
            'terms_version' => $settings->terms_version,
            'settings_revision' => $settings->revision,
            'service_id' => $record,
            'accepted' => true,
            'answers' => $answers,
        ]);
    } elseif ($argv[1] === 'approve') {
        Workflow::review($actor, Application::findOrFail($record), 'approve');
    } else {
        exit(2);
    }

    echo "accepted\n";
} catch (ValidationException) {
    echo "rejected\n";
}
