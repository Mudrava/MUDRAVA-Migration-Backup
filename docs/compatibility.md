# Compatibility

## Requirements

The plugin supports standalone WordPress 6.0 or newer with PHP 7.4 or newer on a 64-bit runtime. The PHP JSON, zlib and database extensions required by WordPress must be available. Multisite migration is rejected before a job starts.

Libsodium is recommended for encrypted archives. The supported OpenSSL fallback is recorded in the archive header when it is used.

## Database and host resources

The archive format stores table definitions and row data. Restoring across database engines requires compatible SQL syntax, collations and storage engines. Available disk space, PHP memory, request limits and database row size determine whether a particular site can be migrated safely.

Configure `MUDRAVA_MB_STORAGE_DIR` in `wp-config.php` for durable private archive storage. The directory must be writable by WordPress and outside the public web root.

## Known limitations

A single database value is not streamed in chunks. Very large rows can exceed the current frame limits. Filesystems must support the publication operations used by the importer. Persistent object caches can serve stale URLs after a restore, so flush caches when necessary.

Pause writes on the source during the final export. Inspect pages, media, accounts, custom fields and integrations after every restore.
