=== DMBC Tools ===
Contributors: sbetts
Donate link: https://github.com/zagrev/dmbc-tools
Tags: dmbc, tools
Requires at least: 6.0
Requires PHP: 8.0
Tested up to: 6.8
Stable tag: 2.0.1
License: CC BY-NC-ND
License URI: https://creativecommons.org/licenses/by-nc-nd/4.0/legalcode.txt

Shared tools for the Dayton Metro Barbershop Chorus WordPress site.

== Description ==

DMBC Tools is a home for small, reusable integrations and utilities used by the chorus website.

== Content restriction filtering ==

The front-end main-query filter reads each post's um_content_restriction metadata directly. Unrestricted posts remain visible. Logged-in-only posts require a signed-in user and, when roles are selected, at least one matching WordPress role. Logged-out-only posts are excluded for signed-in users. This direct check does not apply UM's author/admin bypasses, inherited taxonomy restrictions, or custom access filters.

== PHP Logging ==

The plugin includes a standalone application logger at src/logger.php. It is intended for general application-level logging, not authentication-specific logging.

Use the plugin singleton to access the logger from any plugin class:

<pre><code>use DmbcTools\Plugin;

$logger = Plugin::instance()->logger();
$logger->info( 'Member update digest sent successfully.' );
$logger->warn( 'Song list directory was not writable.', array( 'path' => $directory ) );
$logger->error( 'Unable to process transaction request.', array( 'request_id' => $request_id ) );
</code></pre>

The logger supports the standard application levels:

* DEBUG
* INFO
* WARN
* ERROR

Each log call can include structured context values. The message may include placeholders such as {path} or {request_id}, and the context is serialized for the WordPress/PHP logging pipeline:

<pre><code>$logger->info(
    'Processing request for {request_id}.',
    array( 'request_id' => $request_id )
);
</code></pre>

When WooCommerce is active, log entries are forwarded through wc_get_logger(). Otherwise they fall back to PHP error_log() so they still appear in normal WordPress/PHP logs.

== Rehearsal song list forms ==

On individual song-list pages, members can toggle sorting by song name, ignoring leading "A", "An", and "The". Interleaved notes move with the following song, and turning sorting off restores the original order. Playlist downloads retain the original song-list order.

Song-folder links on song list pages and in song list emails always end with a trailing slash, including links from previously saved lists.

For members with a vocal part selected in their profile, song lists show all PDFs and files labelled for that part, including files in part-named subfolders. Playlists contain only MP3 files matching the selected part. With no part selected, all files are shown and playlists include all MP3s. This does not restrict access to the song library.

Place downloaded playlists in the root of a local copy of the song library. Their entries are relative to that root.

Members with a vocal part selected can download the playlist and matching MP3s together as a ZIP; extract the ZIP together to preserve the paths. ZIP downloads require the PHP ZIP extension.

Song list editors can use Add New Song List above the song list table to open a blank list. Successful Publish Song List and Save Draft submissions return to the song list table with a confirmation message. The song list editor offers Publish Song List and Save Draft buttons. Save Draft creates or updates a draft; Publish Song List publishes the list and sends the normal song list email. Drafts appear with a Draft label in the song list table for editors, are not shown to other members, and do not send email. Drafts use the same title and rehearsal-item validation as published lists.

Song list forms and edit/delete links include WordPress nonces. Create, update, and delete submissions verify the corresponding nonce before changing data. Invalid or expired submission nonces return an error; reload the page before trying again.

== Permalink rules ==

Activation registers the song list and member update post types, then refreshes WordPress rewrite rules so their archive and individual post URLs work immediately. Rewrite rules are not flushed on normal requests. For an already-active installation, deactivate and reactivate the plugin or save Settings > Permalinks to refresh the rules.

== Mailster member group synchronization ==

The scheduled member group sync and the Run Member Groups Sync tool add WordPress users with the um_member role to the WP Mailster "members" group and remove WordPress-linked entries whose users no longer hold that role. Cleanup also runs when no users hold the member role. Only membership in the configured group is removed: WordPress accounts, Mailster contacts, other groups, and manually added non-WordPress contacts are left unchanged. The existing group-name and member-role filters still apply. Addition and removal counts, along with database write failures, are logged.

== Member Update layouts ==

Individual Member Updates and the Member Updates archive use the active WordPress theme's header and footer template parts, including Site Editor customizations. The plugin supplies the update title, date, and content layout; header and footer parts are not tied to a particular theme.

== IDE development ==

Run composer install with development dependencies to install php-stubs/wordpress-stubs. The package supplies WordPress function, class, and constant declarations for IDE completion and static analysis, including template functions such as language_attributes() and wp_head(). Let the PHP language server index vendor/php-stubs/wordpress-stubs; reload the VS Code window if stale unknown-function warnings remain. These declarations must not be included or required at runtime.

== Donations ==

Under Settings > DMBC Tools > DMBC Tools notifications, administrators can select separate published posts for the ticket and donation confirmation templates. The selected post's title supplies the subject and its content supplies the email body. Default retains lookup by "Ticket Purchase Confirmation Email" or "Donation Confirmation Email". A deleted or unpublished selected post is logged as unavailable and no confirmation is sent until the setting is corrected.

Approved Deluxe notifications whose SubmissionMethod contains "Donation" are recorded in the prefixed dmbc_donation table. A donor account is created or retrieved when the donation includes an email address; donations without an email are still recorded without creating a user. Transaction IDs are unique; repeated notifications do not send another confirmation. Ticket purchases continue to create or retrieve a user and assign the donor role as before.

For ticket purchases and donations, Customer.EmailAddress takes precedence; when it is empty, the Email custom field supplies the user, transaction, and confirmation email address.

Online form submissions store the form name from the FormTitle custom field, or from SubmissionMethod when FormTitle is empty. Form names containing "donation" (case-insensitive) are recorded as donations; other online forms are recorded as ticket purchases. Existing non-form submission methods retain their previous routing.

Administrators can view Donations at wp-admin/admin.php?page=dmbc-donations. The page shows date, donor name, email, amount, transaction ID, donation count, and total amount. Records are private to users with manage_options; no public donation listing is added.

The Donations page defaults to the last 30 calendar days, including today according to the WordPress site date. Choose Last 90 days or Custom date range and apply the filter. Custom start and end dates are inclusive and filter the stored transaction date (tx_date), not the processing date. The displayed count and total cover only donations within the selected range.

Create a WordPress post titled "Donation Confirmation Email" to enable confirmation emails. The existing mailer supports {{CustomerName}}, {{PurchaseAmount}}, {{PurchaseDate}}, and {{ItemList}}{{ItemName}} / {{ItemQuantity}} / {{ItemPrice}}{{/ItemList}}. Notifications without SaleItems receive a single Donation line item. The configured plugin email recipient is copied. Missing templates and delivery failures are logged; donations remain recorded.

The donation table is created by the existing schema setup on init.
The public Donate link and Deluxe payment form are unchanged.
