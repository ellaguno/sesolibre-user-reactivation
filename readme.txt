=== SesoLibre User Reactivation ===
Contributors: ellaguno
Tags: users, email, engagement, authors, inactive users
Requires at least: 5.3
Tested up to: 7.2
Requires PHP: 7.0
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Invite inactive authors back to your blog with a personalized email that shows their previous posts and the latest articles.

== Description ==

SesoLibre User Reactivation helps keep a multi-author blog active. It finds registered users who have not published anything for a while and sends them a friendly email with:

* Your own message, written in the visual editor (use `{display_name}` to include their name).
* A selection of their latest posts.
* The latest posts from the rest of the blog.
* A one-click unsubscribe link.

Features:

* Choose the inactivity period, the user roles to include and whether only users with published posts qualify.
* Weekly automatic sending, or send manually from the settings page.
* Emails are sent in the background in small batches, so large sites do not time out.
* Respects your users: a user who received an email will not get another one until the interval you choose has passed, and anyone can unsubscribe from the email link or from their profile.
* Custom sender name and address, and a test email to preview the result.
* Responsive email design (one to three columns).

The interface is in English and includes Spanish translations (Spain and Mexico).

This plugin does not connect to any external service. Emails are sent with your site's own mail configuration (`wp_mail`).

== Installation ==

1. Upload the `sesolibre-user-reactivation` folder to `/wp-content/plugins/`, or install the plugin from the Plugins screen.
2. Activate the plugin.
3. Go to Settings → User Reactivation, adjust the options and send yourself a test email.

== Frequently Asked Questions ==

= How often are emails sent? =

When automatic sending is enabled, the plugin checks for inactive users once a week. Each user receives at most one email per "Minimum days between emails" period (30 days by default).

= How can users stop receiving these emails? =

Every email includes an unsubscribe link that works without logging in. Users can also tick "Do not send me emails inviting me to write again" on their profile.

= Emails are not arriving. What can I check? =

Send a test email first. If it does not arrive, your server may not be able to send mail: an SMTP plugin usually fixes this. Automatic and manual sending rely on WP-Cron, which runs when your site receives visits.

= Can I customize the email content? =

Yes. Write your own message in the settings and choose how many of the user's posts and blog posts to include.

== Screenshots ==

1. Settings page.
2. Example of the reactivation email.

== Changelog ==

= 1.3.0 =
* Renamed to SesoLibre User Reactivation (text domain `sesolibre-user-reactivation`). Settings are kept.
* Fixed: automatic weekly sending never sent any email.
* New: unsubscribe link in every email (also as a List-Unsubscribe header) and an opt-out option on the user profile.
* New: "Minimum days between emails" so the same user is not emailed every week.
* Emails are now sent in the background in batches instead of in a single long request.
* Only published posts count when checking a user's activity.
* Logging only happens when WP_DEBUG is enabled.
* Security and coding-standards improvements.

= 1.2.5 =
* Visual editor (TinyMCE) for the message.
* Posts shown in up to three columns.
* Responsive email.

= 1.2.0 =
* Message editor.
* Code split into several files.
* Shows the next scheduled sending date.

= 1.0.0 =
* Initial release with Spanish translation.

== Upgrade Notice ==

= 1.3.0 =
Fixes automatic sending and adds unsubscribe links and a re-send interval. If you install it from WordPress.org, deactivate and delete the old "User Reactivation Email" plugin first: your settings are kept.
