# ScDataDumper

A PHP CLI tool for extracting and converting Star Citizen XML data into structured JSON.

## Quickstart

For the legacy workflow, use the [unp4k](https://github.com/dolkensp/unp4k) and `unforge` versions that produce `Data/Game2.xml`:
```shell
./unp4k.exe 'C:\Program Files\Roberts Space Industries\StarCitizen\LIVE\Data.p4k' *.xml
./unp4k.exe 'C:\Program Files\Roberts Space Industries\StarCitizen\LIVE\Data.p4k' *.ini
./unp4k.exe 'C:\Program Files\Roberts Space Industries\StarCitizen\LIVE\Data.p4k' *.socpak
./unforge.exe .
```

Put the unforged SC XML files (`Data` and `Engine` folders) in the `import` directory.

Start the container:
```shell
docker compose up -d --build --force-recreate
```

Dump everything in one go:
```shell
docker compose exec scdatadumper php cli.php load:data import export
```

Or run individual commands (see [Commands](#commands) below).

## Upstream import (opt-in)

Use the `unp4k` and `unforge` binaries from [v5.0.5](https://github.com/dolkensp/unp4k/releases/tag/v5.0.5).
The Linux commands below assume both binaries are on `PATH`.

1. Create a fresh import directory.
2. Run these commands from that directory:

   ```shell
   unp4k /path/to/Data.p4k '*.xml'
   unp4k /path/to/Data.p4k '*.ini'
   unp4k /path/to/Data.p4k '*.socpak'
   unforge.cli .
   ```

3. Verify that `Data/Game2.xml` is absent.
4. Run `php cli.php load:data /path/to/import /path/to/export` from this checkout.

The `*.xml` filter also extracts `Data/Game2.dcb`. `unforge` writes the record XML under `Data/libs/foundry/records/`.
Cache generation splits grouped XML into the top-level `Game2/` without changing the source XML.
Reserve `Game2/` for generated files in upstream imports.
A rebuild refuses to replace a tree that contains unowned files.
Use a separate import directory for the legacy workflow.

### Shared contract properties

`unforge.cli --paths Data/Game2.dcb` writes owner paths for weak pointers when it can find their targets.
ScDataDumper follows paths to shared properties within the same contract generator when the XML identifies each source slot.
Each requested element under `generators`, `contracts`, and `paramOverrides/propertyOverrides` needs a unique `__slot` attribute.
This attribute is the zero-based slot in the source array, not the position in the XML.

Stock v5.0.5 does not write `__slot`. The `--paths` option alone does not recover the missing spawn rows.
Use the legacy import if you need those rows and your XML does not include source slots.

### FTL career board

For 5.0.0, use an `unforge` build that writes the FTL career board's location exclusions as compact weak references.
Run `unforge.cli Data/Game2.dcb` with that build to replace XML that has expanded exclusions.

## Non-Docker installation

```shell
composer install --no-dev
```

## Commands

All commands take `scDataPath` as the path to the unpacked SC data directory (e.g. `import`). Most also take a `jsonOutPath` for output (e.g. `export`).

### `load:data`

Umbrella command that runs all load commands in sequence.

```shell
php cli.php load:data <scDataPath> <jsonOutPath> [--overwrite]
```

### `generate:cache`

Run this command first when you call the export commands individually.
It generates record maps, entity metadata, and `socpak_mappings.json`.
It reuses the record maps if all six exist and you omit `--overwrite`.

```shell
php cli.php generate:cache <scDataPath> [--overwrite]
```

Run `generate:cache --overwrite` after you change the source XML. This rebuilds the maps and removes obsolete files from the generated upstream `Game2/` tree.

### `load:items`

Dumps SC items to individual JSON files plus index files (`items.json`, `fps-items.json`, `ship-items.json`).

```shell
php cli.php load:items <scDataPath> <jsonOutPath> [--overwrite] [-f|--filter FILTER] [-t|--typeFilter TYPE]
```

- `--filter` / `-f`: Only include items whose name contains this substring
- `--typeFilter` / `-t`: Exclude items of the given type (repeatable)

### `load:vehicles`

Dumps ships to a `ships/` directory plus `ships.json` index.

```shell
php cli.php load:vehicles <scDataPath> <jsonOutPath> [--overwrite] [-f|--filter FILTER] [--with-raw]
```

- `--filter` / `-f`: Only include vehicles whose name contains this substring
- `--with-raw`: Include raw XML->JSON data in output

### `load:blueprints`

Dumps crafting blueprints to individual files plus `blueprints.json` index.

```shell
php cli.php load:blueprints <scDataPath> <jsonOutPath> [--overwrite] [-f|--filter FILTER]
```

### `load:commodities`

Dumps commodities (ResourceType) with mineable element data, quality tiers, cargo containers, etc. to `resources/commodities.json`.

```shell
php cli.php load:commodities <scDataPath> <jsonOutPath> [--overwrite]
```

### `load:commodity-trade-locations`

WIP

Links commodities to trade locations via tag hierarchy matching. Outputs `resources/commodity_trade_locations.json`.

```shell
php cli.php load:commodity-trade-locations <scDataPath> <jsonOutPath> [--overwrite]
```

### `load:contracts`

Dumps contract generator data (contracts, intro, legacy, PVP bounty) with mission chain index to `contracts/` directory.

```shell
php cli.php load:contracts <scDataPath> <jsonOutPath> [--overwrite]
```

### `load:factions`

Dumps factions to a `factions/` directory.

```shell
php cli.php load:factions <scDataPath> <jsonOutPath> [--overwrite]
```

### `load:starmap`

Dumps starmap objects (`starmap.json`), trade locations (`trade_locations.json`), and world positions / jump point connections (`starmap_positions.json`).

```shell
php cli.php load:starmap <scDataPath> <jsonOutPath> [--overwrite] [-f|--filter FILTER]
```

### `load:translations`

Dumps English translations to `labels.json`.

```shell
php cli.php load:translations <scDataPath> <jsonOutPath>
```

### `load:manufacturers`

Dumps manufacturers to `manufacturers.json`.

```shell
php cli.php load:manufacturers <scDataPath> <jsonOutPath>
```

### `load:tags`

Dumps tag database to `tags.json`.

```shell
php cli.php load:tags <scDataPath> <jsonOutPath> [--overwrite]
```

### `load:resources`

Dumps mineables, harvestables, and salvage resources (`resources/resources.json`) and mining/gathering locations (`resources/locations.json`).

```shell
php cli.php load:resources <scDataPath> <jsonOutPath> [--overwrite]
```

### `schema:diff`

Check for XML schema drift before releasing a new import:

```shell
php -d memory_limit=1G cli.php schema:diff import-4.10.3 import --output schema-diff.md
```

The command reads Foundry records, legacy `Data/Game2.xml`, vehicle implementations, vehicle patches, and standalone loadouts.
When both legacy sources contain a UUID, the split Foundry record takes precedence.
Directories always use live XML. The command does not read or generate export caches.
Large imports can exceed PHP's default memory limit.

The report covers record additions and removals, matched record shapes, paths, cardinality in both directions, and fields on every element.
It compares observed field presence, scalar kinds, and selected XML discriminators instead of sampling values.
Code read hints help find affected readers. They do not determine the exit status.

The comparison returns these exit codes:

| Code | Meaning |
|------|---------|
| `0`  | The inputs are usable and the selected scope shows no drift. |
| `1`  | The report contains changes. Review them before accepting a new baseline. |
| `2`  | An input is invalid or incomplete, or the command cannot write the report. |

An extraction error marker blocks the gate, even when both inputs contain it.
The report still shows changes in readable records when the command encounters these markers.

The command saves a complete `schema-snapshot.json` when the directory is writable and the file does not exist.
Pass that file explicitly to compare a saved snapshot, for example `php cli.php schema:diff old/schema-snapshot.json new/`.
The command rejects snapshots from older formats. Move them aside before capturing replacements.

These options control the comparison and output:

- `--type` / `-t`: Compare specific document types on both sides. A filter does not narrow saved snapshots.
- `--output` / `-o`: Write the report outside the input directories. The command does not overwrite input snapshots.
- `--quiet` / `-q`: Suppress console output apart from errors.

The gate does not compare tuning values, arbitrary text, sibling order, archive contents, or exported JSON.
Compare the JSON exports separately before release.

## Common options

| Option                | Description                                                  |
|-----------------------|--------------------------------------------------------------|
| `--overwrite`         | Overwrite existing output files (most commands)              |
| `--filter` / `-f`     | Name substring filter (items, vehicles, blueprints, starmap) |
| `--typeFilter` / `-t` | Exclude types (items only)                                   |
