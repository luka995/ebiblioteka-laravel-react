<?php

return [
    'status' => [
        'pending' => 'Preparing preview',
        'ready' => 'Ready to import',
        'processing' => 'Processing',
        'completed' => 'Completed',
        'completed_with_errors' => 'Completed with errors',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ],

    'row_status' => [
        'pending' => 'Pending',
        'processing' => 'Processing',
        'imported' => 'Imported',
        'failed' => 'Failed',
    ],

    'failure_stages' => [
        'preparation' => 'Preparation',
        'processing' => 'Import',
    ],

    'preparation_states' => [
        'queued' => 'Waiting for background processing',
        'preparing' => 'Preparing',
        'queued_stalled' => 'Preparation not started',
        'running_stalled' => 'Preparation stalled',
        'ready' => 'Preview ready',
        'failed' => 'Preparation failed',
        'cancelled' => 'Cancelled',
    ],

    'preparation' => [
        'queued' => 'The import is saved and waiting for background processing.',
        'preparing' => 'Preparing the preview.',
        'queued_stalled' => 'Preparation has not started. Try again or contact the system administrator.',
        'running_stalled' => 'Preparation stalled. Try again or contact the system administrator.',
        'failed' => 'Preparation failed.',
        'cancelled' => 'The import was cancelled.',
    ],

    'errors' => [
        'preparation_not_retryable' => 'Preparation can only be retried for a pending or failed import.',
        'cannot_retry_imported' => 'An import with imported rows cannot be returned to preparation.',
    ],
];
