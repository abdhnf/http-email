<?php

namespace App\Auth;

/**
 * Every ability a role can be granted. Keys are used as Gate abilities
 * (e.g. `can:manage_providers`), labels and groups drive the role editor.
 */
final class Permission
{
    public const ALL = [
        'view_dashboard' => ['Overview', 'See the overview page and traffic charts.', 'General'],
        'view_emails' => ['View send log', 'See emails, recipients, status and delivery attempts. Mail from the inbox only as a member of its mailbox.', 'Emails'],
        'view_email_content' => ['Read email content', 'Open email bodies, attachments list and download .eml files.', 'Emails'],
        'send_emails' => ['Compose & send', 'Send emails from the dashboard.', 'Emails'],
        'manage_emails' => ['Retry & cancel', 'Retry failed emails and cancel scheduled ones.', 'Emails'],
        'export_emails' => ['Export CSV', 'Download the send log as CSV.', 'Emails'],
        'view_inbox' => ['Open the inbox', 'Read and answer mail, only in mailboxes the user is a member of.', 'Inbox'],
        'manage_mailboxes' => ['Manage mailboxes', 'Create receiving addresses and choose who can open them, themself included. Members are told who was added.', 'Inbox'],
        'view_contacts' => ['View contacts', 'See contacts, lists and import history.', 'Audience'],
        'manage_contacts' => ['Manage contacts', 'Add, import, edit and delete contacts and lists.', 'Audience'],
        'view_templates' => ['View templates', 'See message templates and their preview.', 'Audience'],
        'manage_templates' => ['Manage templates', 'Create, edit, duplicate and delete templates.', 'Audience'],
        'view_broadcasts' => ['View broadcasts', 'See campaigns, progress and per-recipient status.', 'Audience'],
        'manage_broadcasts' => ['Run broadcasts', 'Create, pause, resume and cancel campaigns.', 'Audience'],
        'manage_providers' => ['Manage providers', 'Add, edit, test and delete providers.', 'Delivery'],
        'manage_routing' => ['Manage routing', 'Create and edit routing rules.', 'Delivery'],
        'manage_api_keys' => ['Manage API keys', 'Create and revoke API keys.', 'Delivery'],
        'manage_settings' => ['Manage settings', 'Change default sender, failover, retention and inbound Workers.', 'Administration'],
        'manage_users' => ['Manage users', 'Add, edit, deactivate and remove users.', 'Administration'],
        'manage_roles' => ['Manage roles', 'Create roles and choose their permissions.', 'Administration'],
    ];

    /** @return array<string, array<string, array{0: string, 1: string, 2: string}>> */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::ALL as $key => $meta) {
            $out[$meta[2]][$key] = $meta;
        }

        return $out;
    }

    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function label(string $key): string
    {
        return self::ALL[$key][0] ?? $key;
    }
}
