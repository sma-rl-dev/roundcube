<?php

$config = [];

$config['db_dsnw'] = 'sqlite:////var/lib/roundcube/roundcube.db?mode=0646';

$config['imap_host'] = getenv('RC_IMAP_HOST') ?: 'greenmail:3143';
$config['imap_auth_type'] = 'IMAP';
$config['imap_conn_options'] = [
    'ssl' => [
        'verify_peer' => false,
        'verify_peer_name' => false,
        'allow_self_signed' => true,
    ],
];

$config['smtp_host'] = getenv('RC_SMTP_HOST') ?: 'greenmail:3025';
$config['smtp_conn_options'] = [
    'ssl' => [
        'verify_peer' => false,
        'verify_peer_name' => false,
        'allow_self_signed' => true,
    ],
];

$config['des_key'] = 'tester-env-roundcube-key';
$config['product_name'] = 'Roundcube Webmail';
$config['skin'] = 'elastic';
$config['auto_create_user'] = true;
$config['create_default_folders'] = true;
$config['archive_mbox'] = 'Archive';

$config['plugins'] = [
    'archive',
    'attachment_reminder',
    'markasjunk',
    'zipdownload',
];

$config['devel_mode'] = false;
$config['enable_spellcheck'] = false;
$config['use_https'] = false;
$config['session_lifetime'] = 60;
$config['x_frame_options'] = 'sameorigin';

$config['log_dir'] = '/var/www/html/logs/';
$config['temp_dir'] = '/var/www/html/temp/';
