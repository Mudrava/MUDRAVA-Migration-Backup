# Release process

## Versioning

SemVer. The format version (`MUDRAVA\0` magic + header layout) is a
separate contract from the plugin version: a minor plugin release must
never break reading older archives; breaking the format requires a major
version and a reader that still accepts the previous format.

## Pre-release checklist

```bash
composer check                 # tests + phpstan + phpcs
bin/dist.sh                    # build the runtime zip
bin/verify-dist.sh             # lint every php file inside the zip
```

- Golden fixture unchanged (`tests/GoldenArchives`) unless the format
  change is intentional and documented in `docs/mudrava-format.md`.
- `readme.txt` stable tag and `Version:` header match the tag.
- CHANGELOG.md updated.

## Tagging

```bash
git tag -s v1.0.0 -m "v1.0.0"
git push origin v1.0.0
```

The `release.yml` workflow is currently manual. Run it in the release tag
context to build and check the ZIP, verify identical bytes across two builds,
and attach it to a GitHub release. Pushing a tag alone does not run this workflow.

## WordPress.org

The Free plugin is committed to the plugin's SVN `trunk` (and tagged
under `tags/1.0.0`) from the release zip. Only runtime files ship:
`mudrava-migration-backup.php`, `uninstall.php`, `readme.txt`,
`LICENSE`, `includes/`, `assets/`, `languages/`. Tests, tooling, and
dev dependencies never enter the SVN tree.

## Distribution

`bash bin/dist.sh` builds the runtime ZIP and regenerates the translation template
from the exact staged files. The package contains the self-contained migration,
backup, restore, encryption, splitting and verification workflow.

Verify an explicit artifact with `bash bin/verify-dist.sh dist/<filename>.zip`.
Reproducibility: `bash bin/verify-reproducible-dist.sh 1.0.0 clean`.
The first submission must be finalized only after assets, public source review
and the exact-ZIP Plugin Check and browser checks.
