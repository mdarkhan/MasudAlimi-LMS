<?php

return [
    'heading' => 'Privacy Policy',
    'updated' => 'Last updated: 4 December 2026',
    'intro' => 'Masud Alimi (masudalimi.com) is an Islamic learning platform. This page explains what information we keep, why, and how we protect it.',
    'sections' => [
        ['Information we keep', 'For student accounts: name (Bengali and English), guardian (father / husband) name, email, mobile number, roll number, password (stored only in encrypted, unreadable form), exam answers and results, points, the daily amol tracker, messages with the ustaz, comments in live classes (seen by everyone in the class, or by anyone in a public class; if you comment anonymously your name is shown to no one, though the system keeps the link to your account), and feedback form answers.'],
        ['Signing in with Google', 'If you use "Continue with Google", we receive only your name, email address and a Google account identifier, used solely to recognise you and sign you in. We do not read or store your Gmail, contacts or any other Google data.'],
        ['Why we use it', 'To run your account, hold exams and show results, build leaderboards (name and roll), manage course enrolment, and email verification codes, password-reset codes and exam notifications.'],
        ['What we never do', 'We do not sell your information, use it for advertising, or share it with anyone else. Only the providers needed to run the site (hosting and email server) store it technically.'],
        ['"Ask the Ustaz" form', 'Questions sent with this form go straight to the ustaz by email; they are not stored in the site\'s database.'],
        ['Security', 'The site always runs over a secure connection (HTTPS). Passwords and one-time codes are stored only in encrypted form. Only authorised staff can see student information.'],
        ['Your rights', 'You can change your email and mobile number yourself from your profile and request name corrections. To delete your account or data, write to the address below — exam records are removed except what is needed to keep published leaderboards honest.'],
    ],
    // Shown only while tracking code is on (super admin → developer settings); the first replaces "What we never do".
    'tracking_never' => ['What we never do', 'We do not sell your information. We do not send your name, roll, email, mobile number, exam answers or marks, messages or Zakat amounts to analytics or advertising tools.'],
    'tracking' => ['Statistics and cookies', 'To understand how the site is used and to promote our courses, we may use code from services such as Google and Meta. They set cookies and count the pages viewed, type of device, approximate area and some actions (such as signing up or enrolling in a course). This code does not run on password, message, profile, amol or running exam pages. You can turn cookies off in your browser settings.'],
    'contact' => 'Contact',
    'contact_body' => 'For any privacy question, email:',
    'footer_link' => 'Privacy Policy',
];
