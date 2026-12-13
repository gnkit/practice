<?php

declare(strict_types=1);

return [
    'pdf_enabled' => (bool) env('ORDER_PDF_ENABLED', false),
    'gotenberg_url' => (string) env('GOTENBERG_URL', 'http://gotenberg:3000'),
    'pdf_attempts' => (int) env('ORDER_PDF_ATTEMPTS', 2),
    'max_rows' => (int) env('ORDER_DOCUMENT_MAX_ROWS', 5000),
    'queue' => (string) env('ORDER_DOCUMENT_QUEUE', 'exports'),
    'show_program_row' => (bool) env('ORDER_SHOW_PROGRAM_ROW', false),
];
