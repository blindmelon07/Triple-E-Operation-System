<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shift Start Time
    |--------------------------------------------------------------------------
    |
    | Decides whether a time in (biometric or My Attendance) counts as
    | "present" or "late", and is where payroll starts counting late minutes.
    | 24-hour HH:MM format.
    |
    */
    'shift_start' => env('ATTENDANCE_SHIFT_START', '08:00'),

    /*
    |--------------------------------------------------------------------------
    | Late Grace Period (minutes)
    |--------------------------------------------------------------------------
    |
    | Punches within this many minutes after shift_start are still "present".
    | Past it, late minutes are counted from shift_start itself.
    |
    */
    'late_grace_minutes' => env('ATTENDANCE_LATE_GRACE_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Half Day Threshold (hours)
    |--------------------------------------------------------------------------
    |
    | If total worked hours for the day fall below this, status is marked
    | half_day instead of present/late (unless already absent/on_leave).
    |
    */
    'half_day_max_hours' => env('ATTENDANCE_HALF_DAY_MAX_HOURS', 4),

];
