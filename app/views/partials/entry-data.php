<?php

declare(strict_types=1);

/** Data for the employee entry form. $editDate preloads that day's saved entry (if it is still editable). */
function employeeEntryForm(int $userId, ?string $editDate = null): array
{
    $minDate = TimeEntryService::oldestEditableDate();
    $date = $editDate !== null && isValidDate($editDate) && TimeEntryService::employeeCanEdit($editDate) ? $editDate : date('Y-m-d');

    $existing = fetchRow('SELECT work_date, arrival_time, leaving_time, location_id, description, event_id FROM time_entries WHERE user_id = ? AND work_date = ?', [$userId, $date]);
    $locations = fetchAllRows('SELECT id, name, active FROM work_locations ORDER BY name');
    $defaultLocation = 0;
    foreach ($locations as $location) {
        if ((int)$location['active']) {
            $defaultLocation = $defaultLocation ?: (int)$location['id'];
            if ($location['name'] === 'Youth centre') {
                $defaultLocation = (int)$location['id'];
                break;
            }
        }
    }

    return [
        'values' => $existing ?? [
            'work_date' => $date,
            'arrival_time' => '',
            'leaving_time' => '',
            'location_id' => $defaultLocation,
            'description' => '',
            'event_id' => null,
        ],
        'locations' => $locations,
        // Events that can be linked: those inside the edit window.
        'events' => fetchAllRows('SELECT id, title, event_date FROM events WHERE event_date BETWEEN ? AND ? ORDER BY event_date DESC, start_time', [$minDate, date('Y-m-d')]),
        'min_date' => $minDate,
        'admin' => false,
    ];
}
