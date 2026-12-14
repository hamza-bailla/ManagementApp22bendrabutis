<?php

declare(strict_types=1);

/** Report figures shared by the reports page and the exports, so both always match. */
function teamReport(string $month, int $employeeId = 0): array
{
    // Deactivated employees are included only if they have entries in that month (history stays reportable).
    $sql = "SELECT id, name, email FROM users u WHERE role = 'employee' AND (status = 'active'
        OR (status = 'deactivated' AND EXISTS (SELECT 1 FROM time_entries t WHERE t.user_id = u.id AND t.work_date BETWEEN ? AND ?)))";
    $params = [$month . '-01', date('Y-m-t', strtotime($month . '-01'))];
    if ($employeeId > 0) {
        $sql = "SELECT id, name, email FROM users WHERE role = 'employee' AND status <> 'pending' AND id = ?";
        $params = [$employeeId];
    }
    $rows = [];
    foreach (fetchAllRows($sql . ' ORDER BY name', $params) as $employee) {
        $rows[] = $employee + ['month' => TimesheetCalculator::month(db(), (int)$employee['id'], $month)];
    }
    return ['rows' => $rows, 'total' => TimesheetCalculator::sum(array_column($rows, 'month'))];
}

/** Hours as a decimal number for spreadsheets (8:30 -> 8.5). */
function hoursDecimal(int $minutes): float
{
    return round($minutes / 60, 2);
}
