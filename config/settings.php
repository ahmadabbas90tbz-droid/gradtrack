<?php

return [
    'group_size' => [
        'min' => (int)(getenv('GROUP_SIZE_MIN') ?: 2),
        'max' => (int)(getenv('GROUP_SIZE_MAX') ?: 4),
    ],
    'uploads' => [
        'proposal_max_bytes' => ((int)(getenv('MAX_PROPOSAL_SIZE_MB') ?: 10)) * 1024 * 1024,
        'evidence_max_bytes' => ((int)(getenv('MAX_EVIDENCE_SIZE_MB') ?: 15)) * 1024 * 1024,
        'proposal_allowed_mimes' => ['application/pdf'],
        'proposal_allowed_extensions' => ['pdf'],
        'evidence_allowed_extensions' => ['pdf', 'zip', 'png', 'jpg', 'jpeg'],
    ],
    'schedule' => [
        'weekly_cycle_start' => 'Tuesday 00:00:00',
        'weekly_cycle_end' => 'Monday 23:59:59',
        'saturday_reminder_time' => getenv('REMINDER_TIME_PKT') ?: '18:00:00',
        'monday_deadline_time' => getenv('DEADLINE_TIME_PKT') ?: '23:59:59',
        'timezone' => 'Asia/Karachi',
    ],
    'chat' => [
        'max_file_size_bytes' => ((int)(getenv('CHAT_MAX_FILE_SIZE_MB') ?: 10)) * 1024 * 1024,
        'max_attachments_per_message' => (int)(getenv('CHAT_MAX_ATTACHMENTS') ?: 5),
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'docx', 'txt', 'zip'],
        'allowed_mimes' => [
            'image/jpeg', 'image/png', 'image/webp',
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/msword',
            'text/plain',
            'application/zip', 'application/x-zip-compressed', 'multipart/x-zip'
        ],
    ],
];
