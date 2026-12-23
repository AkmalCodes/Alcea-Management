<?php

/*
| Sample team, one login per role, so the demo can show every step of every process.
| Local sample accounts only (password "password"); the static demo keeps them in the browser.
| reports_to (an email) draws the team tree: managers see their staff's log entries and requests.
*/
return [
    ['name' => 'Aisyah Rahman', 'email' => 'owner@alcea.test', 'role' => 'employer', 'station' => null, 'reports_to' => null],
    ['name' => 'Daniel Lee', 'email' => 'manager@alcea.test', 'role' => 'manager', 'station' => 'bar', 'reports_to' => 'owner@alcea.test'],
    ['name' => 'Mei Ling', 'email' => 'kitchen@alcea.test', 'role' => 'manager', 'station' => 'kitchen', 'reports_to' => 'owner@alcea.test'],
    ['name' => 'Aina Zulkifli', 'email' => 'barista@alcea.test', 'role' => 'employee', 'station' => 'bar', 'reports_to' => 'manager@alcea.test'],
    ['name' => 'Ravi Kumar', 'email' => 'chef@alcea.test', 'role' => 'employee', 'station' => 'kitchen', 'reports_to' => 'kitchen@alcea.test'],
    ['name' => 'Hafiz Osman', 'email' => 'inspector@alcea.test', 'role' => 'inspector', 'station' => null, 'reports_to' => 'owner@alcea.test'],
];
