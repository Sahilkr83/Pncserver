<?php

return [
    'bar_title_pending' => 'KYC verification pending.', 'bar_text_pending' => 'Your documents are under review.', 'bar_cta_pending' => 'View status',
    'purchase_title' => 'Verify your identity to place an order', 'purchase_notice' => 'KYC verification is required before you can buy. It only takes a minute - submit your ID below.',
    'suspended_title' => 'Services suspended', 'suspended_notice' => ':count service(s) are suspended because KYC was not completed in time. They switch back on automatically as soon as your KYC is approved.',
    'a_suspend_service' => 'Service suspended (KYC deadline passed)', 'a_restore_service' => 'Service switched back on after verification',
    'eyebrow' => 'Account', 'page_sub' => 'A quick identity check keeps your account and services safe and active.',
    'summary' => 'Summary', 'accepted_title' => 'Accepted documents', 'both_sides' => 'Front + back', 'front_only' => 'Front',
    'security_title' => 'Your data is protected',
    'nav' => 'KYC Verification', 'title' => 'KYC Verification', 'status' => 'Status', 'reason' => 'Reason', 'deadline' => 'Deadline',
    's_unverified' => 'Not submitted', 's_pending' => 'Under review', 's_approved' => 'Verified', 's_rejected' => 'Rejected', 's_waived' => 'Verified (waived)',

    // hero
    'hero_unverified_t' => 'Verify your identity', 'hero_unverified_d' => 'Submit any ONE government ID (front & back photo) to unlock all features.',
    'hero_pending_t' => 'Under review', 'hero_pending_d' => 'We received your documents. Our team is reviewing them and you will be emailed the result.',
    'hero_approved_t' => 'You are verified', 'hero_approved_d' => 'Your identity has been verified. Nothing more to do.',
    'hero_waived_t' => 'You are verified', 'hero_waived_d' => 'Your verification was cleared by our team. Nothing more to do.',
    'hero_rejected_t' => 'Verification rejected', 'hero_rejected_d' => 'Please fix the issue below and submit your documents again.',
    'step_submit' => 'Submit documents', 'step_review' => 'Under review', 'step_done' => 'Verified',

    // alerts
    'rejected_title' => 'We could not verify your documents', 'rejected_hint' => 'Choose your ID again and upload clear photos.',
    'forced_title' => 'KYC is mandatory', 'forced_notice' => 'Please complete your KYC to continue using your account.',
    'held_notice' => ':count order(s) are on hold until your verification is complete.',
    'blocked_notice' => 'New orders are blocked until your KYC verification is approved.',
    'cart_notice' => 'Heads-up: identity verification (KYC) is required to place orders.',
    'order_blocked' => 'Please complete KYC verification before placing an order.',

    // tiles
    'tile_doc' => 'Document', 'tile_submitted' => 'Submitted', 'tile_reviewed' => 'Reviewed', 'tile_deadline' => 'Deadline',
    'days_left' => ':n day(s) left', 'overdue' => 'Overdue',

    // form
    'choose_doc' => 'Choose your ID document', 'choose_hint' => 'Any one is enough',
    'k_aadhaar' => 'Aadhaar Card', 'k_pan' => 'PAN Card', 'k_driving_licence' => 'Driving Licence', 'k_passport' => 'Passport',
    'kd_aadhaar' => 'Front + back', 'kd_pan' => 'Front (back optional)', 'kd_driving_licence' => 'Front + back', 'kd_passport' => 'Photo page + address page',
    'details' => 'Your details', 'full_name' => 'Full name (as on document)', 'doc_number' => 'Document number',
    'ph_aadhaar' => '12-digit Aadhaar number', 'ph_pan' => 'ABCDE1234F', 'ph_driving_licence' => 'Driving licence number', 'ph_passport' => 'Passport number',
    'upload_title' => 'Upload photos', 'upload_hint' => 'JPG, PNG or WEBP · max :mb MB each',
    'front_side' => 'Front side', 'back_side' => 'Back side', 'back_optional' => 'Back side (optional)',
    'passport_front' => 'Photo page', 'passport_back' => 'Address page (last page)',
    'tap_upload' => 'Click to upload photo', 'change' => 'click to change', 'uploading' => 'Uploading…',
    'photo_tips' => 'All four corners must be visible, text readable, no glare or blur. Do not edit or crop the photo.',
    'agree' => 'I confirm these documents belong to me and are genuine.', 'agree_short' => 'confirmation',
    'submit_btn' => 'Submit for verification', 'submitting' => 'Submitting…', 'go_dashboard' => 'Go to dashboard',

    // documents / activity
    'docs_title' => 'Submitted documents', 'view' => 'View', 'open' => 'Open', 'delete' => 'Delete',
    't_front' => 'Front side', 't_back' => 'Back side',
    't_id_front' => 'ID (front)', 't_id_back' => 'ID (back)', 't_address_proof' => 'Address proof', 't_selfie' => 'Live selfie', 't_other' => 'Other',
    'activity' => 'Activity',
    'a_submit' => 'Documents submitted for review', 'a_approve' => 'Verification approved', 'a_reject' => 'Verification rejected',
    'a_waive' => 'Verification cleared by staff', 'a_requested' => 'KYC requested by admin', 'a_hold' => 'An order was put on hold',
    'a_release' => 'Held order released', 'a_replace' => 'Previous documents replaced', 'a_suspend' => 'Held service suspended (deadline passed)',
    'privacy' => 'Your documents are encrypted and visible only to authorised staff. They are used only for identity verification.',

    // top banner
    'bar_title_unverified' => 'Finish your KYC!', 'bar_text_unverified' => 'Verify your identity to unlock all services.',
    'bar_title_rejected' => 'Your KYC was rejected.', 'bar_text_rejected' => 'Please upload your documents again.',
    'bar_cta' => 'Complete KYC', 'bar_deadline' => 'Deadline: :date',

    // errors
    'uploaded' => 'Document uploaded.', 'submitted' => 'Submitted for review.',
    'bad_file' => 'Invalid file. Only real JPG, PNG or WEBP photos are allowed.', 'bad_type' => 'Invalid document type.',
    'bad_number' => 'This document number looks invalid for the selected ID.',
    'too_big' => 'File is too large.', 'too_many' => 'Maximum 10 documents allowed.', 'locked' => 'Documents cannot be changed right now.',
    'need_doc' => 'Please upload the required photos.', 'cannot_submit' => 'This verification cannot be submitted now.',

    // live selfie
    'selfie_title' => 'Live selfie', 'selfie_hint' => 'Taken with your camera',
    'selfie_tip' => 'Face the camera in good light. Remove cap/glasses. Hold your ID next to your face if possible.',
    'selfie_ready' => 'Selfie captured', 'open_camera' => 'Open camera', 'capture' => 'Take photo', 'cancel' => 'Cancel', 'retake' => 'Retake',
    'cam_denied' => 'Camera access was blocked. Allow camera permission for this site in your browser settings and try again.',
    'cam_fail' => 'Could not capture the photo. Please try again.',
    'cam_unsupported' => 'Camera not available - take photo with your device camera',

    // cart notice
    'cart_t_unverified' => 'KYC required to place orders', 'cart_d_unverified' => 'Complete a quick identity check to continue. It takes about a minute.',
    'cart_t_rejected' => 'Your KYC was rejected', 'cart_d_rejected' => 'Re-submit your documents to place orders.',
    'cart_t_pending' => 'KYC is under review', 'cart_d_pending' => 'You can place orders as soon as it is approved.',
    'cart_t_hold' => 'KYC needed to activate your service', 'cart_d_hold' => 'You can order now, but your service starts only after KYC is approved.',
];
