<?php

return [
    'alert_title' => 'Security alert: :count new issue(s) (:severity)',
    'alert_body' => 'Affected packages: :packages. An update is needed.',
    'mail_subject' => 'Security alert — :count new issue(s) found',
    'mail_line_1' => 'The site\'s daily security check found newly published security issues in packages it uses. Details below.',
    'mail_line_2' => 'Nothing was updated automatically. Update the packages, run the tests, then deploy.',
    'mail_button' => 'View the advisory',
    'severity_critical' => 'critical',
    'severity_high' => 'high',
    'severity_medium' => 'medium',
    'severity_low' => 'low',
    'severity_unknown' => 'severity unknown',
];
