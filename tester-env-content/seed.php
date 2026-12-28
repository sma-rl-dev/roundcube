<?php

declare(strict_types=1);

define('INSTALL_PATH', realpath(__DIR__ . '/..') . '/');
require_once INSTALL_PATH . 'program/include/clisetup.php';

function build_rfc822(array $msg, int $index): string
{
    $headers = [
        'From: ' . $msg['from'],
        'To: ' . $msg['to'],
    ];
    if (!empty($msg['cc'])) {
        $headers[] = 'Cc: ' . $msg['cc'];
    }
    $headers[] = 'Subject: ' . $msg['subject'];
    $headers[] = 'Date: ' . $msg['date'];
    $headers[] = 'Message-ID: ' . $msg['message_id'];
    if (!empty($msg['in_reply_to'])) {
        $headers[] = 'In-Reply-To: ' . $msg['in_reply_to'];
    }
    if (!empty($msg['references'])) {
        $headers[] = 'References: ' . $msg['references'];
    }
    $headers[] = 'MIME-Version: 1.0';

    $text = str_replace("\r\n", "\n", $msg['text']);
    $html = isset($msg['html']) ? str_replace("\r\n", "\n", $msg['html']) : null;
    $attachments = $msg['attachments'] ?? [];

    if (!empty($attachments)) {
        $mixed = sprintf('=_rc_seed_mixed_%03d', $index);
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $mixed . '"';
        $parts = [];

        if ($html !== null) {
            $alt = sprintf('=_rc_seed_alt_%03d', $index);
            $parts[] = "--{$mixed}\n"
                . "Content-Type: multipart/alternative; boundary=\"{$alt}\"\n\n"
                . "--{$alt}\n"
                . "Content-Type: text/plain; charset=UTF-8\n"
                . "Content-Transfer-Encoding: 8bit\n\n"
                . $text . "\n\n"
                . "--{$alt}\n"
                . "Content-Type: text/html; charset=UTF-8\n"
                . "Content-Transfer-Encoding: 8bit\n\n"
                . $html . "\n\n"
                . "--{$alt}--";
        } else {
            $parts[] = "--{$mixed}\n"
                . "Content-Type: text/plain; charset=UTF-8\n"
                . "Content-Transfer-Encoding: 8bit\n\n"
                . $text;
        }

        foreach ($attachments as $att) {
            $b64 = chunk_split(base64_encode($att['content']), 76, "\n");
            $parts[] = "--{$mixed}\n"
                . 'Content-Type: ' . $att['ctype'] . '; name="' . $att['filename'] . "\"\n"
                . 'Content-Disposition: attachment; filename="' . $att['filename'] . "\"\n"
                . "Content-Transfer-Encoding: base64\n\n"
                . rtrim($b64, "\n");
        }

        $body = implode("\n", $parts) . "\n--{$mixed}--\n";
    } elseif ($html !== null) {
        $alt = sprintf('=_rc_seed_alt_%03d', $index);
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $alt . '"';
        $body = "--{$alt}\n"
            . "Content-Type: text/plain; charset=UTF-8\n"
            . "Content-Transfer-Encoding: 8bit\n\n"
            . $text . "\n\n"
            . "--{$alt}\n"
            . "Content-Type: text/html; charset=UTF-8\n"
            . "Content-Transfer-Encoding: 8bit\n\n"
            . $html . "\n\n"
            . "--{$alt}--\n";
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: 8bit';
        $body = $text . "\n";
    }

    $raw = implode("\n", $headers) . "\n\n" . $body;
    $raw = str_replace("\r", '', $raw);
    return str_replace("\n", "\r\n", $raw);
}

$seed = require __DIR__ . '/seed_data.php';

$rcube = rcube::get_instance();
$db = $rcube->get_dbh();
$db->db_connect('w');
if ($db->is_error()) {
    fwrite(STDERR, "DB connection error: " . $db->is_error() . "\n");
    exit(1);
}

$imap_env = getenv('RC_IMAP_HOST') ?: 'greenmail:3143';
$parts = explode(':', $imap_env, 2);
$imap_host = $parts[0];
$imap_port = isset($parts[1]) ? (int) $parts[1] : 3143;

$username = $seed['user']['username'];
$password = $seed['user']['password'];

$user = rcube_user::query($username, $imap_host);
if (!$user) {
    $user = rcube_user::create($username, $imap_host);
    if (!$user || !$user->ID) {
        fwrite(STDERR, "Failed to create Roundcube user {$username}\n");
        exit(1);
    }
}

$uid = (int) $user->ID;

// Reset mutable SQLite state for this user so seed is strictly idempotent.
$db->query(
    'UPDATE ' . $db->table_name('users', true)
    . ' SET `language` = ?, `preferences` = ? WHERE `user_id` = ?',
    $seed['user']['language'],
    serialize($seed['preferences']),
    $uid
);

$user_tables = [
    'identities',
    'responses',
    'contactgroups',
    'contacts',
    'collected_addresses',
    'searches',
    'cache',
    'cache_index',
    'cache_thread',
    'cache_messages',
    'filestore',
];
foreach ($user_tables as $tbl) {
    $db->query('DELETE FROM ' . $db->table_name($tbl, true) . ' WHERE `user_id` = ?', $uid);
}
$db->query('DELETE FROM ' . $db->table_name('session', true));
$db->query('DELETE FROM ' . $db->table_name('uploads', true));

// Refresh user object after preference/identity reset.
$user = new rcube_user($uid);

foreach ($seed['identities'] as $identity) {
    $id = $user->insert_identity($identity);
    if (!$id) {
        fwrite(STDERR, "Failed to insert identity {$identity['name']}\n");
        exit(1);
    }
}

foreach ($seed['responses'] as $response) {
    $rid = $user->insert_response($response);
    if (!$rid) {
        fwrite(STDERR, "Failed to insert response {$response['name']}\n");
        exit(1);
    }
}

$contacts_book = new rcube_contacts($db, $uid);
$email_to_contact_id = [];
foreach ($seed['contacts'] as $contact) {
    $cid = $contacts_book->insert($contact, false);
    if (!$cid) {
        fwrite(STDERR, "Failed to insert contact {$contact['name']}\n");
        exit(1);
    }
    $email_to_contact_id[$contact['email:work']] = (int) $cid;
}

foreach ($seed['contactgroups'] as $group_name => $emails) {
    $group = $contacts_book->create_group($group_name);
    if (!$group || empty($group['id'])) {
        fwrite(STDERR, "Failed to create contact group {$group_name}\n");
        exit(1);
    }
    $member_ids = [];
    foreach ($emails as $email) {
        if (!isset($email_to_contact_id[$email])) {
            fwrite(STDERR, "Unknown contact email {$email} in group {$group_name}\n");
            exit(1);
        }
        $member_ids[] = $email_to_contact_id[$email];
    }
    $added = $contacts_book->add_to_group((string) $group['id'], $member_ids);
    if ($added !== count($member_ids)) {
        fwrite(STDERR, "Expected {$group_name} member count " . count($member_ids) . ", added {$added}\n");
        exit(1);
    }
}

// Seed IMAP folders and messages via GreenMail IMAP.
$imap = new rcube_imap_generic();
if (!$imap->connect($imap_host, $username, $password, ['port' => $imap_port])) {
    fwrite(STDERR, "IMAP connect failed: {$imap->error}\n");
    exit(1);
}

$existing = $imap->listMailboxes('', '*') ?: [];
$protected = ['INBOX', 'Drafts', 'Sent', 'Trash', 'Junk'];
foreach ($existing as $mbox) {
    if (!in_array($mbox, $protected, true) && !in_array($mbox, $seed['folders'], true)) {
        $imap->deleteFolder($mbox);
    }
}

$current = $imap->listMailboxes('', '*') ?: [];
foreach ($seed['folders'] as $folder) {
    if (!in_array($folder, $current, true)) {
        if (!$imap->createFolder($folder)) {
            fwrite(STDERR, "Failed to create folder {$folder}: {$imap->error}\n");
            exit(1);
        }
    }
    if ($folder !== 'INBOX') {
        $imap->subscribe($folder);
    }
    $imap->clearFolder($folder);
}

$folder_counts = array_fill_keys($seed['folders'], 0);
foreach ($seed['messages'] as $idx => $msg) {
    $raw = build_rfc822($msg, $idx + 1);
    $ok = $imap->append($msg['folder'], $raw, $msg['flags'], $msg['internaldate']);
    if (!$ok) {
        fwrite(STDERR, "Failed to append '{$msg['subject']}' to {$msg['folder']}: {$imap->error}\n");
        exit(1);
    }
    $folder_counts[$msg['folder']]++;
}

$imap->closeConnection();

echo sprintf(
    "Seeded user=%s identities=%d responses=%d contacts=%d groups=%d messages=%d (%s)\n",
    $username,
    count($seed['identities']),
    count($seed['responses']),
    count($seed['contacts']),
    count($seed['contactgroups']),
    count($seed['messages']),
    implode(', ', array_map(
        static fn (string $k, int $v): string => "{$k}:{$v}",
        array_keys($folder_counts),
        $folder_counts
    ))
);
