<?php

/*
 * Compliance-deadline reminders (rules §43).
 *
 * Beacon decision: reminders are sent in-app and by email, immediately and
 * then daily while the record is incomplete and due within LEAD_DAYS or overdue.
 *
 * TODO: BUSINESS DECISION REQUIRED — whether assigned Beacon advisors also
 * receive SME deadline reminders. Interim default: no (SME members only).
 */
return [
    'compliance' => [
        'lead_days' => (int) env('REMINDER_COMPLIANCE_LEAD_DAYS', 7),
        'notify_assigned_advisors' => (bool) env('REMINDER_NOTIFY_ADVISORS', false),
    ],
];
