<?php
// Copy this file to mail_config.php (same folder) and fill in real values.
// mail_config.php should be added to .gitignore — never commit real credentials.
//
// Any of these can instead be set as real environment variables
// (SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USERNAME, SMTP_PASSWORD,
// SMTP_FROM_EMAIL, SMTP_FROM_NAME) — authentication.php checks getenv()
// first and only falls back to this file if a variable isn't set there.
//
// For Gmail: use smtp.gmail.com, port 587, secure "tls", and a 16-character
// Google "App Password" (not your normal account password) as SMTP_PASSWORD
// — requires 2-Step Verification enabled on the Google account.
return [
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'secure'     => 'tls',      
    'username'   => '',         
    'password'   => '',         
    'from_email' => 'no-reply@lostdevs.io',
    'from_name'  => 'SensorSync Portal',
];