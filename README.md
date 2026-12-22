<p align="center">
  <a href="https://wordpress.org/plugins/mudrava-migration-backup/">
    <img src="wordpress-org/assets/banner-1544x500.png" alt="MUDRAVA Migration & Backup" />
  </a>
</p>

<h1 align="center">MUDRAVA Migration & Backup</h1>

<p align="center">
  Portable WordPress migration, backup and restore with resumable archives, optional encryption, split files and database cleanup.
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/mudrava-migration-backup/"><img src="https://img.shields.io/wordpress/plugin/v/mudrava-migration-backup" alt="WordPress plugin version"></a>
  <a href="https://wordpress.org/plugins/mudrava-migration-backup/"><img src="https://img.shields.io/wordpress/plugin/dt/mudrava-migration-backup" alt="WordPress plugin downloads"></a>
  <a href="https://wordpress.org/plugins/mudrava-migration-backup/"><img src="https://img.shields.io/badge/WordPress-6.0%2B-blue?logo=wordpress" alt="WordPress 6.0+"></a>
  <img src="https://img.shields.io/badge/Tested%20up%20to-WordPress%207.2-21759B?logo=wordpress&logoColor=white" alt="Tested up to WordPress 7.2">
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white" alt="PHP 7.4+"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPLv2-green" alt="GPL-2.0-or-later"></a>
  <a href="https://mudrava.com/en/"><img src="https://img.shields.io/badge/by-MUDRAVA-021D69" alt="MUDRAVA"></a>
</p>

## Features

The plugin provides streaming exports, resumable jobs, optional password encryption, split archives, exclusions, URL rewriting, database cleanup and destination restore points. Archives can be downloaded, uploaded to another site, or restored directly from the Archives screen when they are already stored on the current site.

## Installation

1. Install MUDRAVA Migration & Backup from the WordPress plugin directory or upload the plugin ZIP.
2. Activate the plugin and open **MUDRAVA** in the admin menu.
3. Review the **Environment** report.
4. Create a backup on the source site.
5. On the destination, upload the archive or all split parts under **Import**. If the archive is already listed under **Archives**, choose **Restore** instead.
6. Review the restore point information and confirm the restore.
7. Inspect pages, media, accounts and integrations after migration.

## Requirements

Standalone WordPress 6.0 or newer, 64-bit PHP 7.4 or newer, and the PHP extensions required by WordPress. Encrypted archives also need their recorded encryption backend on the destination.

Private archive storage must be writable and outside the public web root. Configure `MUDRAVA_MB_STORAGE_DIR` in `wp-config.php` for durable storage.

## Documentation

- [Compatibility](docs/compatibility.md)
- [Architecture](docs/architecture.md)
- [Archive format](docs/mudrava-format.md)
- [Recovery](docs/recovery.md)
- [Security](SECURITY.md)
- [Privacy](docs/privacy.md)
- [Development](docs/development.md)
- [Testing](docs/testing.md)
- [Release process](docs/release.md)

## Development

```bash
composer install
npm ci
composer check
composer dist
```

For the Docker lab and browser tests, see [development](docs/development.md) and [testing](docs/testing.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
