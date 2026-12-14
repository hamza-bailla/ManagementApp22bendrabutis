<?php
/** /admin/export?type=report|timesheet&format=csv|xlsx&month=YYYY-MM[&employee=ID] (admins only). */
require_once __DIR__ . '/export-data.php';

$type = (string)($_GET['type'] ?? 'report');
$format = ($_GET['format'] ?? 'csv') === 'xlsx' ? 'xlsx' : 'csv';
$month = (string)($_GET['month'] ?? date('Y-m'));
$employeeId = (int)($_GET['employee'] ?? 0);
if (!isValidMonth($month) || !in_array($type, ['report', 'timesheet'], true)) {
    abort(400, 'Invalid export request.');
}

$rows = [];
if ($type === 'timesheet') {
    $employee = fetchRow("SELECT id, name, email FROM users WHERE id = ? AND role = 'employee'", [$employeeId]);
    if (!$employee) {
        abort(404, 'Employee not found.');
    }
    $sheet = TimesheetCalculator::month(db(), $employeeId, $month);
    $rows[] = [t('Date'), t('Weekday'), t('Arrival'), t('Leaving'), t('Worked (h)'), t('Target (h)'), t('Status'), t('Location'), t('Event'), t('Description'), t('Day off'), t('Extra (h)')];
    foreach ($sheet['days'] as $day) {
        $rows[] = [
            $day['work_date'], weekdayShort($day['weekday']),
            $day['arrival_time'] ? substr($day['arrival_time'], 0, 5) : '', $day['leaving_time'] ? substr($day['leaving_time'], 0, 5) : '',
            $day['worked_minutes'] === null ? '' : hoursDecimal($day['worked_minutes']), hoursDecimal($day['target_minutes']),
            statusLabel($day['status']), $day['location'] ? t($day['location']) : '', $day['event_title'] ?? '', $day['description'] ?? '',
            $day['is_non_working'] && !$day['is_future'] ? dayOffLabel($day) : '', hoursDecimal($day['extra_minutes']),
        ];
    }
    $rows[] = [t('Month total'), '', '', '', hoursDecimal($sheet['actual_minutes']), hoursDecimal($sheet['target_minutes']), $sheet['performance_percent'] . '%', '', '', '', '', hoursDecimal($sheet['extra_minutes'])];
    $title = $employee['name'] . ' ' . $month;
    $filename = '22-bendra-butis-timesheet-' . $month . '-employee-' . $employeeId;
} else {
    $report = teamReport($month, $employeeId);
    $rows[] = [t('Employee'), t('Email'), t('Days recorded'), t('Target month (h)'), t('Target due (h)'), t('Actual (h)'), t('Performance %'), t('Extra (h)')];
    foreach ($report['rows'] as $row) {
        $m = $row['month'];
        $rows[] = [$row['name'], $row['email'], $m['entry_count'], hoursDecimal($m['target_minutes']), hoursDecimal($m['target_to_date_minutes']), hoursDecimal($m['actual_minutes']), $m['performance_percent'], hoursDecimal($m['extra_minutes'])];
    }
    $total = $report['total'];
    $rows[] = [t('Team total'), '', $total['entry_count'], hoursDecimal($total['target_minutes']), hoursDecimal($total['target_to_date_minutes']), hoursDecimal($total['actual_minutes']), $total['performance_percent'], hoursDecimal($total['extra_minutes'])];
    $title = t('Report') . ' ' . $month;
    $filename = '22-bendra-butis-report-' . $month . ($employeeId ? '-employee-' . $employeeId : '');
}

header('Cache-Control: private, no-store');
if ($format === 'xlsx') {
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    echo Xlsx::build($rows, $title, [0, count($rows) - 1]);
    exit;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8 (Lithuanian letters)
// Semicolon separator and decimal comma: what Excel expects with Lithuanian regional settings.
$csvValue = static function ($value) {
    if (is_float($value)) {
        return str_replace('.', ',', (string)$value);
    }
    // A leading = + - @ would be run as a formula by spreadsheet programs: prefix it with '.
    return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
};
foreach ($rows as $row) {
    fputcsv($out, array_map($csvValue, $row), ';', '"', '');
}
fclose($out);
exit;
