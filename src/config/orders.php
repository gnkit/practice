<?php

declare(strict_types=1);

return [
    'pdf_enabled' => (bool) env('ORDER_PDF_ENABLED', false),
    'gotenberg_url' => (string) env('GOTENBERG_URL', 'http://gotenberg:3000'),
    'pdf_attempts' => (int) env('ORDER_PDF_ATTEMPTS', 2),
    'max_rows' => (int) env('ORDER_DOCUMENT_MAX_ROWS', 5000),
    'queue' => (string) env('ORDER_DOCUMENT_QUEUE', 'exports'),
    // Printed on the university letterhead (бланк): the body of page 1 starts
    // below the letterhead block, and the date+number line must land on the
    // бланк rule under «БҰЙЫРЫҚ» (~52 mm). Tune these against a printed proof.
    'first_page_top_mm' => (float) env('ORDER_FIRST_PAGE_TOP_MM', 46),
    // {date} = verbal date (day + month name + year, Правила п. 21 for
    // documents affecting citizens' rights); {date_digits} = dd.mm.yyyy.
    'number_date_format_kk' => (string) env('ORDER_NUMBER_DATE_FORMAT_KK', '{date} жыл № {number}'),
    'number_date_format_ru' => (string) env('ORDER_NUMBER_DATE_FORMAT_RU', '{date} года № {number}'),
    'signature_alignment' => (string) env('ORDER_SIGNATURE_ALIGNMENT', 'left'),
    // Ordered approval route template: the last enabled step signs. Defaults
    // follow TZ §7.2 (head → dean → academic office) plus the rector signer;
    // vice_rector is optional and off by default. Steps are toggled per order.
    'approval_route' => [
        ['role' => 'department_head', 'default' => true],
        ['role' => 'dean', 'default' => true],
        ['role' => 'vice_rector', 'default' => false],
        ['role' => 'academic_office', 'default' => true],
        ['role' => 'rector', 'default' => true],
    ],
];
