# Backend layout

Restructured from the original flat `ctrl1/` + `ctrl2/` layout into two
clear modules plus shared config/legacy. Nothing about the live user/auth
Supabase wiring was touched — it was moved as-is.

```
backend/
├── config/
│   ├── db.php              # live Postgres connection ($pdo) — was db_config.php
│   └── ingest.php          # active (non-Supabase) settings for the ingest module
├── legacy/
│   ├── ingest_supabase_legacy.php   # OLD BACKEND — disabled Supabase config/notes
│   │                                 # for the ingest module, kept for reference only.
│   │                                 # Not required by any entrypoint.
│   └── deprecated/
│       └── 111.php.bak     # byte-for-byte duplicate of reports/export_csv.php
├── logs/
│   ├── ingest-error.log
│   └── backend-error.log
└── modules/
    ├── ingest/              # sensor ingestion + RDF/TTL export pipeline (was ctrl1)
    │   ├── beans/           # Authenticator, Validator, Sensor, RDFGenerator, EasyRdf, ...
    │   ├── entrypoints/
    │   │   ├── master.php   # POST endpoint: validates, resolves kit/sensor, writes
    │   │   │                #   Postgres + Firebase, generates a .ttl export
    │   │   └── test.php
    │   ├── exports/
    │   │   └── rdf_exports/ # ~91,900 generated .ttl files (data, not code)
    │   ├── processors/
    │   │   └── process_control_file.php   # NEW — see below
    │   └── reports/
    │       └── export_csv.php
    └── users/                # user management, OTP, secure file hashing/download (was ctrl2)
        ├── beans/            # add/edit/delete_user, OTP, sensor metadata, Supabase-backed (LIVE)
        ├── hashing/          # generate_secure_download, verify_uploaded_file, PhpSpreadsheet vendor
        └── entrypoints/
            ├── ldauth.php
            └── reset.html
```

## Why this split

- **`ingest` vs `users`** were previously named `ctrl1`/`ctrl2` with no
  indication of what they do. `ingest` is the sensor-data → Postgres →
  Firebase → RDF/TTL pipeline; `users` is auth, OTP, and secure file
  hashing/download, and **actively uses Supabase** for `users` records —
  that part was left completely alone.
- **`config/db.php`** is shared by both modules (confirmed via grep before
  moving anything), so it now lives at the shared root instead of inside
  `ctrl1/`.
- **`legacy/ingest_supabase_legacy.php`** holds the old, already-disabled
  Supabase write path that used to live commented-out inside
  `ctrl1/config.php` and `ctrl1/master.php` (step 8, "Store in Supabase").
  It is **not** included by any entrypoint — it's there purely so the old
  URLs/keys aren't lost if you ever need to look at what the pre-Postgres
  backend did. If you resurrect it, rotate the credentials first (see the
  security note below).
- **`legacy/deprecated/111.php.bak`** — `ctrl1/111.php` was a byte-for-byte
  copy of `export_csv.php`. Kept out of the live path as dead code.

## `modules/ingest/processors/process_control_file.php`

Reads a control file listing ~91,000+ files (a mix of `.ttl` exports and
other files), **skips every `.ttl` entry**, and processes everything else.

```
php modules/ingest/processors/process_control_file.php /path/to/control_file.txt [base_dir]
```

- Streams the control file line-by-line (`fgets`), so it doesn't load
  tens of thousands of lines into memory at once.
- Blank lines and lines starting with `#` are ignored (not counted as
  processed or skipped).
- `.ttl` matching is case-insensitive (`.TTL`, `.Ttl`, etc. also skipped).
- For each surviving (non-`.ttl`) file it verifies the file exists, hashes
  it (SHA-256), and appends a row to a timestamped manifest CSV in the same
  directory. The actual "processing" logic is a single, clearly-marked hook
  (`processFile()`) — wire in a DB insert, upload, etc. there.
- Does **not** eagerly connect to Postgres: `config/db.php` currently
  `die()`s the whole process if the DB is unreachable, which would be a bad
  failure mode for an unrelated batch job. If you extend `processFile()` to
  write to the DB, uncomment the `require_once` at the top of the file.
- Tested against a sample of 500 real `.ttl` filenames from
  `exports/rdf_exports/` plus 4 non-`.ttl` files: all 500 were skipped, all
  4 were processed, blank/comment lines were ignored correctly.

## ⚠️ Security note (pre-existing, not introduced by this restructure)

`config/db.php`, `config/ingest.php`, `legacy/ingest_supabase_legacy.php`,
and `modules/users/beans/config.php` all contain **live secrets in
plaintext** (Postgres password, Firebase key, Supabase service-role keys).
Recommend rotating these and moving to environment variables /
a secrets manager independent of this restructure.
