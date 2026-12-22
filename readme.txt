=== MUDRAVA Migration & Backup ===
Contributors: mudrava
Tags: migration, backup, restore, site migration, database backup
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Portable WordPress migration, backup and restore with resumable archives, optional encryption, split files and database cleanup.

== Description ==

Move your WordPress site to another host or domain, keep a backup before a change, tidy a bloated database, or restore a saved copy. MUDRAVA Migration & Backup puts your database and selected site files into a portable `.mudrava` archive and runs the same workflow in the browser or from `wp mudrava` on the command line.

The plugin includes export, import and restore, a WP-CLI bridge for automation, and database cleanup. You do not need a MUDRAVA account. The plugin does not impose an archive size cap. Available disk, PHP and database resources still determine what your host can handle.

= A complete migration workflow =

* Export your database and selected site files, including media, themes and plugins.
* Upload archives in chunks rather than one large request.
* Resume supported interrupted jobs from saved checkpoints.
* Protect an archive with optional password encryption.
* Split a backup into parts when that makes transfer easier.
* Restore an archive already stored on the site directly from Archives, without downloading and uploading it again.
* Exclude tables or paths you do not want to copy.
* Rewrite URLs, including recognized PHP-serialized values.
* Check the full archive before the restore begins replacing site data.

= WP-CLI automation for agencies and CI =

Every workflow is a command, not only a button: `wp mudrava preflight`, `inventory`, `maintenance`, `export`, `import`, `status`, `resume`, `archives` and a machine-readable `report`. The commands use the same safety gates as the browser interface: proven split-set completeness, a restore point when disk affords one, and an explicit acknowledgement before a restore without it.

= Clean the database before you migrate =

The Maintenance screen counts post revisions, spam and trashed comments, auto-drafts, expired transients and orphaned post meta before deleting anything. You choose what to clean; the plugin never deletes on its own.

= Know what the archive contains before you restore =

Every archive carries a software inventory. Before the restore, the plugin compares that inventory with the destination and warns about missing plugins, older plugins and a different active theme.

= Check before you overwrite =

Import first verifies the archive and checks restore paths. A standard restore also saves a backup of the destination site before applying the imported data. If available storage cannot hold that restore point, the interface explains the risk and requires explicit acknowledgement to proceed without it.

After an import error, the plugin attempts recovery from the restore point when one exists. Always inspect the recovered site.

= Local backups without an account =

The plugin sends no telemetry and makes no external migration service requests. Archives are stored in a private directory outside the WordPress web root. You can choose a durable private storage path with `MUDRAVA_MB_STORAGE_DIR`.

= Compatibility and final migration checks =

MUDRAVA currently supports standalone WordPress installations. Multisite is not supported by this release.

The interface ships with hand-written translations in 27 languages. Migration fixtures with Elementor, Advanced Custom Fields and Polylang are covered by the public test suite. Inspect your pages, links, media, translated routes and custom data after restoring.

Pause writes during the final export. Orders, form submissions, uploads and background integrations can change the source while it is being read.

== Installation ==

1. Install MUDRAVA Migration & Backup from the WordPress plugin directory, or upload the plugin ZIP.
2. Activate the plugin and open **MUDRAVA** in the admin menu.
3. Review the **Environment** report for PHP, extensions, storage and permissions.
4. Create a backup on the source site.
5. Install the plugin on the destination. Upload the archive or all split parts, or choose Restore for an archive already listed under Archives. Check the restore settings and restore.
6. Inspect the destination before sending visitors to it.

Requires WordPress 6.0 or newer, 64-bit PHP 7.4 or newer and zlib. Encrypted archives need their recorded encryption backend on the destination.

== Frequently Asked Questions ==

= Can I restore an archive without uploading it again? =

Yes. Open **Archives**, choose **Restore** for a complete archive already stored on the site, and follow the same password, restore point and confirmation checks used for an uploaded archive.

= Is there an archive size limit? =

The plugin does not impose an archive size cap. Your host's available disk, memory and request limits still apply. Very large individual database rows can exceed the format's frame limits.

= Do I need an account or an external migration service? =

No. The plugin operates on your sites and your archives. You transfer the files yourself.

= What happens when a job is interrupted? =

The job saves durable checkpoints. Supported interruptions can resume from the last completed checkpoint. Errors caused by changed files, changed archive parts, storage failure or other failed safety checks may require intervention. Keep the original archive and inspect the reported error.

= Can I restore a backup on another domain? =

Yes, with URL rewriting. Recognized serialized values are handled without instantiating PHP objects. Inspect custom serialized and binary data after migration.

= Must I pause writes on the source? =

Yes, for a consistent final migration. Pause orders, submissions, uploads and external writers from export start to completion.

= Does verification guarantee a working website? =

No. Archive verification checks the archive and the supported restore paths. You still need to test the restored site's pages, accounts, media, integrations and business workflows.

== Screenshots ==

1. Create a backup and download the completed archive.
2. Upload an archive and review the destination restore point options.
3. Choose optional password encryption, splitting and exclusions.
4. Check PHP, extensions and private storage in the Environment report.
5. Browse local archives and restore a saved copy directly.

== Changelog ==

= 1.1.3 =
* Direct restore from Archives, archive safety improvements, Greek localization correction and public metadata updates.

= 1.1.2 =
* Maintenance and compatibility update.

= 1.1.1 =
* Metadata and compatibility update.

= 1.1.0 =
* WP-CLI bridge, maintenance tools and software inventory.

= 1.0.1 =
* Compatibility and storage fixes.

= 1.0.0 =
* Initial public release.
