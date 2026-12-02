# DigitalOcean → Coolify cutover runbook

**Current as of 2026-12-01.** First written 2026-10-30; every fact below was
re-checked on 1 Dec (read-only on production and on the Coolify host).
Supersedes the data-only approach in `COOLIFY_DB_MIGRATION_GUIDE.md` (see
"Why a full dump").

Goal (set 30 Oct): **users notice nothing.** Hiren says go before each step
that writes anywhere; production stays read-only until the cutover evening.

Hiren's own click list, in order, is at the end: **"Hiren's steps"**.

---

## Where things stand (checked 2026-12-01)

| | DigitalOcean (live) | Coolify (staging) |
|---|---|---|
| App | `sea-lion-app`, Heroku PHP buildpack, auto-deploys `main`, **does not run migrations** | app `rolanvmsrvx74kscy2wvblwj`, Dockerfile, branch still **`coolify`** (gone from GitHub), running commit `8acdb24` from October, auto-deploy on, `RUN_MIGRATIONS=true`, `/up` health check |
| URL | `https://app.use-vams.me`, CNAME → `sea-lion-app-h6f2o.ondigitalocean.app` at Porkbun, TTL 600 | `http://rolanvmsrvx74kscy2wvblwj.84.247.178.198.sslip.io` (`/up` 200, but `/api/albums` 500, see next row) |
| Database | Postgres **17.11**, db `main`, 166 MB (all but ~20 MB is `telescope_entries`) | Postgres **18.4** resource `mexbvg856ha0k8gpbr0b8txr`, db/user `postgres`, internal only. Holds **production data as of 2026-12-01 19:49 UTC** (restored that evening on Hiren's go; every count equal to production, Telescope excluded; 18 MB). **The app cannot log in to it**: its `DB_PASSWORD` is still stale (`password authentication failed`, checked today) |
| DO DB cluster | Also holds `hiren-strapi` (live connections today), `larsvp`, an old `vams` (9 MB) and `defaultdb`. **Never delete the cluster**, only the `main` database | – |
| Files | Spaces bucket `bengijzel` (ams3); image URLs stored absolute | same bucket. Coolify's key **reads** it (checked today on a recent album image); writing is tested in the rehearsal |
| Redis | – | resource exists, `exited`; the app uses `database` for cache, session and queue |
| Queue / schedule | no worker, no scheduler | `queue:work` under supervisor; no scheduler |
| Backups | DO managed daily backups | **none**: no S3 storage configured, no backup schedule for any database on the host |
| Ports on host | – | 22, 80, 443 (Traefik), 8000 (Coolify UI), 6001-6002 (Coolify realtime). App and DB publish nothing |
| Coolify | – | v4.7.10 (was 4.5.3 on 30 Oct; menu names may differ slightly) |
| Same host | – | Feetness (`work-it-out` app `gbvqkbpmen41pdhf1eqgkzca`, Postgres `8xjebo68de4epsymjzpwgf9j`). **Never touch these** |

Production row counts on 2026-12-01 11:53 (compare after every restore):

```
users 7 · albums 32 · album_images 261 · mosaics 4 · mosaic_items 20 · entries 8916
entry_types 16 · activities 460 · sessions 37 · cache 70 · migrations 7
telescope_entries 109050 (not copied)
```

Write traffic on production: **14 writes in the last 30 days** (9 of them ADE
usage counters), and none between 22:00 and 23:00 Amsterdam time. ADE is over,
so the planner barely posts counters any more.

Local repo: `main` is one commit ahead of GitHub (`d49a545`, Image Colors
seeder only, no app code). **Pushing `main` deploys to DO** while DO
auto-deploy is on.

The Mac's `.env`: the active `DB_*` lines point at the local docker Postgres;
the production DO credentials are the commented `# DB_*` block. (PROJECT.md's
"Watch out" line saying `.env` points at production is out of date.)

## What was verified on 2026-12-01

- **Data copied to Coolify** (20:49 Amsterdam, Hiren's go): dump
  `storage/backups/prod-20261201-204938.dump` (1.9 MB; a copy sits in
  `~/` on the Coolify host), restored into `mexbvg856ha0k8gpbr0b8txr` with
  `--exit-on-error`. Every table and sequence equals production except
  `telescope_*` (excluded): users 7, albums 32, album_images 261, entries
  8916, entry_types 16, activities 460, sessions 38, migrations 7. DO stays
  live and is still the real production; this copy goes stale as DO gets
  writes, and the cutover repeats the restore.

- **Dump**: `storage/backups/prod-20261201-115334.dump`, 1.9 MB, 6 s, with
  `postgres:17-alpine`. sha256 `f648456a…2ec557`.
- **Restore** into a throwaway local `postgres:18-alpine` (18.6): exit 0 with
  `--exit-on-error`, under a second. Every table's row count equals production
  except `telescope_entries*` (0, on purpose). Sequences carried over
  (`activities_id_seq` 463, `migrations_id_seq` 9).
- **Migrations** against the restored copy: `migrate:status` shows all 6 repo
  migrations as Ran, `migrate --pretend` says "Nothing to migrate". The boot
  `migrate --force` on Coolify is a no-op. The stray
  `2025_05_12_191000_initial_migration` row stays and is harmless.
- **ImageColorsSeeder** run on the restored copy (not on production): adds
  entry type `judgement`, changes `processed-image`'s field config
  (`source_image_url` optional), adds `judgement` to Itamar's permissions.
  Nothing else changes, no user is created. It prints Itamar's API key: always
  pipe it through `grep -v -i api_key` or `> /dev/null`.
- **Docker build** of committed `main` (`git archive main | docker build -`) on
  the Mac (arm64; Coolify builds x86): succeeds. Booted against the restored
  copy with a throwaway `APP_KEY`: entrypoint logs "Nothing to migrate",
  `/up` 200, `/login` 200, `/api/albums` 200 with Shawn's key,
  `/api/entries/by-type/ade-event` 200 (2.9 MB) with the ADE owner's key.
  Throwaway containers and image removed afterwards.

---

## Why a full dump

Production has 7 applied migrations and the repo has 6 files (an old
`2025_05_12_191000_initial_migration` ran on DO and no longer exists). A full
dump (schema + data, minus Telescope and job tables) restores exactly what the
app runs on today, sequences included. Restoring a PG 17 dump into PG 18 with
the PG 17 `pg_dump` and PG 18 `pg_restore` works (tested above).

## The commands

All run from the Mac. Docker Desktop must be running.

**Dump production** (read-only, ~6 s):

```bash
cd ~/Code/VAMS && eval "$(sed -n "s/^# \(DB_[A-Z_]*\)=\(.*\)$/export \1='\2'/p" .env)" && F=storage/backups/prod-$(date +%Y%m%d-%H%M%S).dump && docker run --rm -e PGPASSWORD="$DB_PASSWORD" postgres:17-alpine pg_dump "sslmode=require host=$DB_HOST port=$DB_PORT dbname=$DB_DATABASE user=$DB_USERNAME" -Fc --no-owner --no-privileges --exclude-table-data='telescope_entries*' --exclude-table-data=jobs --exclude-table-data=job_batches --exclude-table-data=failed_jobs > "$F" && ls -lh "$F" && date -u +%Y-%m-%dT%H:%M:%SZ
```

Note the UTC time it prints: the catch-up check below uses it.

**Restore into Coolify** (wipes the Coolify VAMS database; ~10 s):

```bash
scp "$(ls -t ~/Code/VAMS/storage/backups/prod-2*.dump | head -1)" hiren@84.247.178.198:~/
```

```bash
ssh hiren@84.247.178.198 'D=$(ls -t ~/prod-2*.dump | head -1); C=mexbvg856ha0k8gpbr0b8txr; docker exec $C psql -U postgres -d postgres -qc "DROP SCHEMA public CASCADE; CREATE SCHEMA public;" && docker exec -i $C pg_restore -U postgres -d postgres --no-owner --no-privileges --exit-on-error < "$D" && echo RESTORE_OK'
```

**Compare counts** (run against Coolify; compare with the dump-time production
counts, which the same SQL gives when pointed at DO):

```bash
ssh hiren@84.247.178.198 "docker exec mexbvg856ha0k8gpbr0b8txr psql -U postgres -d postgres -At -F' ' -c \"select table_name, (xpath('/row/c/text()', query_to_xml(format('select count(*) c from public.%I', table_name), false, true, '')))[1]::text from information_schema.tables where table_schema='public' and table_type='BASE TABLE' order by 1\""
```

**Seed Image Colors on Coolify** (after a restore, if decided; key hidden):

```bash
ssh hiren@84.247.178.198 'C=$(docker ps --format "{{.Names}}" | grep ^rolanvmsrvx74kscy2wvblwj); docker exec $C php artisan db:seed --class=ImageColorsSeeder --force | grep -v -i api_key'
```

**Smoke test** (staging over http before cutover; over https after):

- `/up` → 200
- log in to the admin, open an album, images load from Spaces
- `GET /api/albums` and `GET /api/entries/by-type/ade-event` with a real `X-API-Key` → 200 with data
- admin dashboard renders (Telescope tables exist but are empty)
- rehearsal only: upload one image to a test album, check it shows, delete it (proves the Spaces key can write)

---

## Gap 1 — Backups (must exist before cutover)

Without this the move is a downgrade: DO backs up the managed database daily,
Coolify backs up nothing today.

1. DO → Spaces → create bucket `vams-backups` in ams3, **private** (the media
   bucket `bengijzel` is public-read; keep backups out of it).
2. DO → API → Spaces Keys → create a key just for backups (so the media key
   never has to be shared with Coolify's backup job, and vice versa).
3. Coolify → **Storages** (S3) → Add: endpoint `https://ams3.digitaloceanspaces.com`,
   region `ams3`, bucket `vams-backups`, that key and secret → Validate.
4. Coolify → VAMS Postgres (`mexbvg856ha0k8gpbr0b8txr`) → **Backups** → Add
   schedule: `0 3 * * *` (03:00 daily), Save to S3 on, keep 7 locally and 30
   on S3.
5. **Backup now** once. Expected: the execution shows success and a file
   appears in `vams-backups`.
6. **Tested restore**: download that backup from the Coolify backup list,
   then (Claude does this) restore it into a throwaway local `postgres:18-alpine`
   and compare row counts with the Coolify database. The format is a
   `pg_dump` custom archive, so it is the same `pg_restore` as above.

Feetness's database on the same host has no backups either. Not part of this
job; the same S3 storage could serve it later (for the Feetness thread).

## Gap 2 — Everything that reads the production database directly

After the move the database has no public port. The new path is an **ssh
tunnel** from the Mac to the Postgres container, through the ssh key the Mac
already has. Nothing else changes: artisan and tinker run on the Mac as today,
with the `DB_*` variables pointed at the tunnel.

Open the tunnel (leave it running in its own terminal tab; the container's IP
is looked up each time because it can change after a reboot):

```bash
ssh -N -L 127.0.0.1:5433:$(ssh hiren@84.247.178.198 "docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' mexbvg856ha0k8gpbr0b8txr"):5432 hiren@84.247.178.198
```

Then the existing one-liner keeps working once the commented block in `.env`
points at the tunnel:

```
# DB_CONNECTION=pgsql
# DB_HOST=127.0.0.1
# DB_PORT=5433
# DB_DATABASE=postgres
# DB_USERNAME=postgres
# DB_PASSWORD=<Coolify Postgres password, Hiren pastes it>
```

```bash
cd ~/Code/VAMS && eval "$(sed -n "s/^# \(DB_[A-Z_]*\)=\(.*\)$/export \1='\2'/p" .env)" && php artisan tinker --execute 'echo App\Models\User::count();'
```

Do **not** set `DB_SSLMODE=require` any more (the tunnel is the encryption;
the Coolify Postgres has no TLS). The `postgres:17-alpine` dump command
changes to `host=host.docker.internal port=5433` and drops `sslmode=require`.

What to change where (the other repos are for their own threads):

| Where | What reads prod today | Change after cutover |
|---|---|---|
| VAMS `.env` (Hiren) | commented `# DB_*` block = DO | replace with the tunnel block above; keep the DO block (renamed `# DO_DB_*`) until DO's `main` is deleted |
| VAMS `PROJECT.md` | "ADE routine on the host", "New machine" step 3 (DO trusted sources), "Watch out" line | open the tunnel first; new-machine step becomes "ssh key on the Coolify host" (done in this repo after cutover) |
| hiren-ninja `scripts/ade-report/run.sh`, `SCHEDULED-TASK.md` | tinker in VAMS with prod env; comment says "DigitalOcean trusted sources"; default path `~/Documents/koala/VAMS` (old laptop) | default `~/Code/VAMS`; check the tunnel is open (`nc -z 127.0.0.1 5433`) before tinker; update the comment |
| image-colors `docs/experiments/README.md`, `docs/v2-core-audit-and-plan.md`, `docs/vams-cutover-plan.md:54` | tinker dumps with "the production DB env exported" | same: tunnel + export the block |
| memory notes `vams-prod-db-access`, `vams-deploy-and-errors` | DO host, port 25060, `DB_SSLMODE=require`, "deploy does not run migrations" | rewrite after cutover |
| `ade:*` commands from the Mac | DO via exported block | unchanged commands, tunnel open; `ade:sync` writes, so it is no longer "read-only" access |
| hiren-devs-strapi `config/database.js` | **same DO cluster**, its own `hiren-strapi` database | nothing, as long as only the `main` database is deleted later |

Clients over HTTP (not the database):

| Client | Uses | Moves with DNS? |
|---|---|---|
| **Shawn's portfolio** (`shawneyyy.portfolio`) | `PUBLIC_API_URL=https://sea-lion-app-h6f2o.ondigitalocean.app` (local `.env`; PROJECT.md e4 says the hosted one too) | **No.** It would keep reading DO after the cutover, miss Shawn's new uploads, and break when DO goes. Fix **before** cutover: Netlify env `PUBLIC_API_URL=https://app.use-vams.me`, redeploy (it is read at build time). Works against DO the same, so it is safe any day |
| benjamingijzel.nl | repo not on this laptop | Hiren checks its host's env for `ondigitalocean.app` |
| ItaGil (Itamar's site) | `NUXT_CMS_BASE_URL`, default `https://app.use-vams.me` | yes, unless the host env overrides it with the DO host: check |
| Image Colors v2 (Netlify functions) | `VAMS_BASE_URL`, default `https://app.use-vams.me` | yes, unless overridden: check |
| hiren.ninja ADE Planner | `VAMS_API_URL=https://app.use-vams.me` | yes |

Optional later: a read-only Postgres role for the report scripts, so only
`ade:*` uses the owner account.

## Gap 3 — Writes during the move

There is **no hard write freeze** and no maintenance page: `php artisan down`
on DO would show a 503 to everyone whose DNS still points at DO for up to ten
minutes, which users would notice. Instead:

- The final dump → restore takes about **one minute**. From the moment of the
  final dump until every DNS cache has expired (TTL 600, so ~10 minutes, call
  it 15) a write can still land on DO. That is the **at-risk window: ~15
  minutes**.
- Who could write in it: hiren.ninja's anonymous counters (`POST
  /api/ade-planner/stats`), Image Colors v2 presets/images, Shawn or Itamar
  saving in the admin, and logins (new `sessions` rows). On the current
  traffic (14 writes in 30 days, none 22:00-23:00) the expected number is
  zero.
- What happens to such a write if nobody acts: it is saved on DO and missing
  on Coolify. For an upload, the file itself is safe in Spaces (shared
  bucket); only the database row is missing. A login on DO just means logging
  in once more on Coolify (which everyone does anyway with the fresh key).
- **Catch-up check** (so nothing is lost): 15 minutes after the DNS change,
  and again the next day, list rows on DO changed after the final dump time
  `T` (UTC, printed by the dump command). Copy any by hand (or ask Claude).

```bash
cd ~/Code/VAMS && T='2026-12-03T20:30:00Z' && eval "$(sed -n "s/^# \(DB_[A-Z_]*\)=\(.*\)$/export \1='\2'/p" .env)" && docker run --rm -e PGPASSWORD="$DB_PASSWORD" postgres:17-alpine psql "sslmode=require host=$DB_HOST port=$DB_PORT dbname=$DB_DATABASE user=$DB_USERNAME" -At -c "select table_name, (xpath('/row/c/text()', query_to_xml(format('select count(*) c from public.%I where updated_at > %L', table_name, '$T'), false, true, '')))[1]::text from information_schema.columns where table_schema='public' and column_name='updated_at' order by 1"
```

(Run it while the `.env` block still points at DO. Expected: every count 0.)

## Gap 4 — Files

Uploads stay on Spaces bucket `bengijzel`. Code uses the `spaces` disk
explicitly (`ImageService`, `MediaController`), so Coolify's
`FILESYSTEM_DISK=local` does not matter, and `DO_SPACES_DRIVER` must stay
unset (s3). Coolify's own Spaces key was checked today: it can read objects
and their ACL. Writing is proven by the upload test in the rehearsal.

Note on PROJECT.md e2: the September incident leaked a Spaces key. If the key
in Coolify is the leaked one, rotate it (DO → API → Spaces Keys) before
cutover and paste the new pair into Coolify. Hiren knows which key is which.

## Gap 5 — Postgres 17 → 18, sequences, stray migration, Telescope

- 17 → 18: tested today (dump with 17 client, restore with 18 client into
  18.6) and on Coolify's 18.4 on 30 Oct. No errors, counts equal.
- Sequences: the full dump sets them; checked after restore.
- Stray migration row `2025_05_12_191000_initial_migration`: stays, harmless,
  `migrate` has nothing to run.
- Telescope: data excluded (`telescope_entries*`), tables kept. Nothing prunes
  Telescope on either side; follow-up: a scheduler program in
  `docker/supervisord.conf` running `telescope:prune`.
- Job tables: data excluded (empty on DO anyway).
- `sessions` and `cache` are copied (harmless; with the fresh `APP_KEY` the
  old sessions can no longer be read, so admin users log in once).

## APP_KEY (decided 2026-12-01: fresh key)

PROJECT.md item **e2** says the September cryptojacking leaked an `APP_KEY`,
so Coolify gets a **fresh key** instead of DO's.

What the key protects in this app: the encrypted session cookie, the
remember-me cookie, the CSRF cookie and signed URLs (the email-verification
link). What it does **not** touch: API keys (`X-API-Key` is matched as stored
in `users.api_key`), password hashes (bcrypt), and stored data (no
`encrypted` casts or `Crypt::` calls). So the client sites, Image Colors and
hiren.ninja are unaffected.

Effect at cutover: everyone logged in to the admin (7 users; in practice
Hiren, Shawn, Itamar) is logged out once and logs in again. An unused
email-verification link from before the cutover stops working. Nothing else.
If a single re-login ever matters, putting DO's key in `APP_PREVIOUS_KEYS`
avoids it, at the cost of still accepting the leaked key for a while; not
planned.

Hiren generates the key himself (`php artisan key:generate --show` on the
Mac, or Coolify's generate button) and pastes it into Coolify. Claude never
reads, prints or moves it. Rehearse with this same key, so R3's login test
also proves it.

## Gap 6 — Rollback

Keep DO's app and database running, unchanged, for a week after cutover (DO
auto-deploy off; leave `app.use-vams.me` listed under the DO app's domains so
it keeps serving it).

1. Porkbun: delete the `app` A record, add back `CNAME app →
   sea-lion-app-h6f2o.ondigitalocean.app`, TTL 600. Within ~10 minutes all
   traffic is on DO again.
2. Writes made on Coolify between cutover and rollback: run the catch-up
   check the other way round (same SQL, through the tunnel against Coolify,
   `T` = cutover time) and copy those rows to DO by hand. With today's
   traffic that is a handful of rows at most.
3. If rollback happens after days of real use, a full dump of Coolify
   restored into DO's `main` (`pg_restore --clean --if-exists --no-owner`) is
   the fallback; rehearse that on a throwaway container first.

## Gap 7 — After the move

- Same evening: DO auto-deploy is already off (step P1), so a push to `main`
  now only reaches Coolify.
- +1 day: catch-up check again; confirm the 03:00 backup ran and reached S3.
- +7 days, Hiren: final DO dump (keep it in `storage/backups/`), then DO →
  Apps → `sea-lion-app` → Destroy; DO → Databases → cluster → **Databases tab
  → delete `main` only** (the cluster also serves `hiren-strapi`, `larsvp`).
  Remove this Mac from the cluster's trusted sources if nothing else on the
  Mac needs it. Delete the `# DO_DB_*` block from `.env`.
- Repo docs (Claude, after cutover): PROJECT.md Hosting line, the deploy note
  (Coolify **does** run `migrate --force` on boot, unlike DO), "New machine"
  steps (ssh key instead of DO trusted IP), the "Watch out" line; this
  runbook marked done; the two memory notes.
- Later: Coolify UI on its own HTTPS subdomain and close port 8000; Telescope
  pruning; a read-only DB role for reports.

---

## Hiren's steps

Every click below is Hiren's. Claude runs the shell commands in this runbook
and reports after each. Expected result after each step in *italics*.

### Prep (any day before; nothing changes for users)

- **P1. DO** → Apps → `sea-lion-app` → Settings → Source/App spec → turn
  **Autodeploy off**. *The app keeps running; pushes to `main` no longer
  deploy to DO.* (Manual "Deploy" still works if production needs a fix.)
- **P2. Shawn's portfolio** (Hiren edits it): `PUBLIC_API_URL` =
  `https://app.use-vams.me` in Netlify's env and the local `.env` →
  Deploys → Trigger deploy (the value is read at build time).
  *Site looks identical; network tab shows calls to `app.use-vams.me`.* Also
  check benjamingijzel.nl, ItaGil and Image Colors env vars for any
  `ondigitalocean.app` value.
- **P3. Decide**: Image Colors seeder before or after the move (Claude recommends: push `main`
  after P1, so Coolify builds it, and seed on Coolify right after the final
  restore); and whether the Coolify Spaces key needs rotating (e2).
- **P4. Coolify** → VAMS app → Configuration → General → Branch: `main` →
  Save. *Shows `main`.*
- **P5. Coolify** → VAMS Postgres resource → copy its password → VAMS app →
  Environment Variables → `DB_PASSWORD` → paste → Save. Also save it in the
  password manager (the tunnel needs it). *No deploy yet.*
- **P6. Coolify** → VAMS app → Environment Variables → `APP_KEY` = a fresh
  key you generate (see "APP_KEY") → Save. *Admin users will log in once
  after cutover; API clients are unaffected.*
- **P7. DO Spaces + Coolify**: Gap 1 steps 1-5 (bucket, key, S3 storage,
  schedule, Backup now). *Validate is green; "Backup now" succeeds; a file is
  in `vams-backups`.* Then download that backup file and tell Claude where it
  is → Claude restores it locally and compares counts.
- **P8. Porkbun** → `use-vams.me` → add `A staging → 84.247.178.198`, TTL
  600. **Coolify** → VAMS app → Domains:
  `https://staging.use-vams.me` → Save. *(This proves Let's Encrypt works on
  this server before the real name depends on it.)*
- **P9.** (optional) Coolify → delete the unused Redis resource.
- **P10. Say "go rehearsal".**

### Rehearsal (staging only, ~30 minutes, production read-only)

- **R1.** Claude: fresh production dump, scp, restore into Coolify, compare
  counts, run the seeder if decided.
- **R2. Coolify** → VAMS app → **Redeploy**. *Build from `main` succeeds,
  container healthy, deploy log shows "Nothing to migrate".*
- **R3.** Claude: smoke test on `https://staging.use-vams.me` (certificate
  from Let's Encrypt), including the upload-and-delete test. Hiren logs in
  once in a browser to confirm the session works.
- **R4.** Claude: open the ssh tunnel and run one read via artisan from the
  Mac (proves Gap 2's path).
- *Result: a short report. Anything written on staging is wiped by the final
  restore.*

### Cutover evening (~30 minutes, a weekday 21:30-22:30; **date not set**)

**Upgrade decision made (2026-12-02): no Contabo upgrade is needed.** The
host thread ("Contabo server: storage instead of Dropbox") patched and
rebooted the server at 01:56 CET on 2 Dec. Checked after the reboot: the VAMS
Postgres still holds the 1 Dec copy (7 users, 32 albums, 261 album images,
8916 entries, 460 activities) and keeps IP 10.0.1.7; the app still fails on
the stale `DB_PASSWORD` (P5 fixes it; its queue worker went FATAL for the
same reason and comes back with the redeploy). Docker is held at 28.5.2
until after the cutover. Still to come from that thread, with notice: moving
the Coolify UI off port 8000 to its own domain, which changes the Coolify
URL and the GitHub webhook URL used by auto-deploy. The slot now only waits
for Hiren's prep (P1-P10) and the rehearsal. The VAMS database's backup
schedule inside Coolify (Gap 1) stays part of this runbook.

- **C1. Coolify** → VAMS app → Domains:
  `https://app.use-vams.me,https://staging.use-vams.me`. Environment:
  `APP_URL=https://app.use-vams.me`,
  `SANCTUM_STATEFUL_DOMAINS=app.use-vams.me`, `SESSION_SECURE_COOKIE=true` →
  Save → **Redeploy**. *Deploy green; staging still works. (The certificate
  for `app.use-vams.me` cannot be issued yet; that is expected.)*
- **C2. Say "go restore".** Claude: final dump (notes time `T`), restore,
  counts equal, seeder if decided. *~1 minute.*
- **C3. Porkbun** → `use-vams.me` → delete `CNAME app`, add `A app →
  84.247.178.198`, TTL 600. *`dig app.use-vams.me @1.1.1.1` shows the IP
  within a minute or two.*
- **C4. Coolify** → VAMS app → **Restart** (makes Traefik ask Let's Encrypt
  for `app.use-vams.me` now that the name points here). *Within a minute
  `https://app.use-vams.me` serves a Let's Encrypt certificate.* Between C3
  and the end of C4 a visitor whose DNS already moved could see a certificate
  warning; keep C3 → C4 back to back.
- **C5.** Claude: smoke test on `https://app.use-vams.me`, plus Shawn's
  portfolio, benjamingijzel.nl, Itamar's site and Image Colors load content,
  and a counter post from hiren.ninja succeeds.
- **C6.** +15 minutes: Claude runs the catch-up check on DO. *All counts 0,
  or the few rows get copied.*
- *Done. DO stays as rollback for a week (Gap 6).*

### After

- **A1.** Next day: Coolify → Postgres → Backups shows the 03:00 run, file in
  S3. Claude repeats the catch-up check.
- **A2.** Paste the Coolify DB password into the `.env` tunnel block (Gap 2).
- **A3.** +7 days: the DO shutdown in Gap 7 (app destroyed, `main` database
  deleted, cluster kept).
