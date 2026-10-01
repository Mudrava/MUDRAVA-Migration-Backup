# Architecture

MUDRAVA Migration & Backup is a self-contained WordPress plugin for exporting, importing and restoring a single site. The runtime does not require an account or an external migration service.

## Archive format

Archives use the portable `.mudrava` container. Files and database rows are written as streaming frames with integrity checks. A split archive is one logical archive with numbered continuation parts. The reader validates part identity, continuity and the end marker before a restore starts.

## Job execution

Export and import jobs use durable checkpoints. The admin page and WP-CLI use the same job runner. A job can resume after a supported interruption, while job locking prevents conflicting writers.

## Storage and restore safety

Archives are stored in a private directory outside the public WordPress content root. The importer verifies the archive and supported paths before replacing site data. A destination restore point is created when storage allows it. If it cannot be created, the operator must explicitly accept the higher risk.

## Integration

The public PHP integration surface is versioned. It exposes local export operations and allowlisted status data. Extensions must keep credentials and destination-specific state outside transferable site content.
