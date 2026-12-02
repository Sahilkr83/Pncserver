<?php

return [
    'kyc_ocr_enabled' => env('KYC_OCR_ENABLED', false),
    'kyc_ocr_token' => env('KYC_OCR_TOKEN'),
    'queue' => [
        'max_active' => 10,
        'max_waiting' => 100,
        'inactivity_seconds' => 600,
        'duration_seconds' => 1800,
        'waiting_seconds' => 3600,
    ],
    'max_fields' => 40,
    'max_options' => 30,
    'max_answer_length' => 4000,
];
