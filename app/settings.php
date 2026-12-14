<?php

declare(strict_types=1);

/*
 * Business settings kept in ONE place (SPEC Part 3: "Status labels and thresholds
 * are constants kept in one configuration place").
 * Change a label or a threshold here and every page, export and test follows.
 */
return [
    // Daily status: ratio = worked minutes / target minutes for that day.
    'status' => [
        'good_ratio' => 1.0,          // 100% or more   -> good
        'insufficient_ratio' => 0.8,  // 80% to < 100%  -> insufficient
                                      // below 80%      -> low
        // Labels are English keys; they are translated by t() (see app/lang/lt.php).
        'labels' => [
            'good' => 'GOOD JOB',
            'insufficient' => 'INSUFFICIENT',
            'low' => 'NOT GOOD',
            'missing' => 'NOT REGISTERED',
        ],
    ],

    // Employment types and their default daily target in minutes.
    'employment_types' => [
        'full_time' => ['label' => 'Full time · 8 h/day', 'minutes' => 480],
        'part_time_4h' => ['label' => 'Part time · 4 h/day', 'minutes' => 240],
        'part_time_2h' => ['label' => 'Part time · 2 h/day', 'minutes' => 120],
    ],

    // Employees may create or edit their own entry for this many days back (today included).
    'employee_edit_window_days' => 7,

    // Log out after this many seconds without activity.
    'session_timeout_seconds' => 30 * 60,

    // Invitation and password-reset link lifetimes.
    'invitation_hours' => 72,
    'password_reset_minutes' => 60,

    // Rate limits: [max attempts, window in seconds].
    'rate_limits' => [
        'login_email' => [5, 15 * 60],
        'login_ip' => [20, 15 * 60],
        'password_reset' => [3, 60 * 60],
        'invitation' => [10, 15 * 60],
    ],

    // Reminder e-mail: sent once per working day to employees with no entry yet.
    // Override with REMINDER_TIME in .env (HH:MM, Europe/Vilnius). Empty disables it.
    'reminder_time_default' => '16:00',

    'absence_types' => [
        'annual_leave' => 'Annual leave',
        'sick_leave' => 'Sick leave',
        'other' => 'Other approved absence',
    ],

    'task_priorities' => ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'],

    'locales' => ['lt' => 'Lietuvių', 'en' => 'English'],
    'default_locale' => 'lt',
];
