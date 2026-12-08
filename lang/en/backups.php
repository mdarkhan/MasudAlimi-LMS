<?php

return [
    'heading' => 'Database backups',
    'intro' => 'Every night at 3:30 an encrypted copy of the whole database goes to Cloudflare R2 and is kept for 30 days. A downloaded copy imports directly in phpMyAdmin.',
    'not_configured' => 'Audio storage (R2) is not set up, so backups cannot be stored.',
    'run_now' => 'Back up now',
    'done' => 'Backup made.',
    'failed' => 'Backup failed: :error',
    'last' => 'Last backup: :when',
    'never' => 'No backup has been made yet.',
    'last_error' => 'Last attempt failed: :error',
    'list' => 'Stored backups (:n)',
    'empty' => 'No backups in R2 yet.',
    'download' => 'Download',
    'list_error' => 'Could not list R2 (:error).',
    'key_note' => 'Backups are encrypted with the site’s APP_KEY. If APP_KEY changes, old backups cannot be opened — never change it, and keep a copy of it somewhere safe.',
    'restore' => 'To restore: give the downloaded .sql.gz to phpMyAdmin → Import (take a copy of the current database first). Ask the developer if unsure.',
];
