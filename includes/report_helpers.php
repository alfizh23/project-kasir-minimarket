<?php
require_once __DIR__ . '/functions.php';

function report_csv_safe($value): string
{
    $text = (string) $value;
    if ($text !== '' && preg_match('/^[=+@\-\t\r]/', $text)) {
        return "'" . $text;
    }
    return $text;
}

function report_send_csv(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'wb');
    if ($output === false) {
        http_response_code(500);
        exit('Tidak dapat membuat file CSV.');
    }
    fputcsv($output, $headers, ';');
    foreach ($rows as $row) {
        fputcsv($output, $row, ';');
    }
    fclose($output);
    exit;
}
