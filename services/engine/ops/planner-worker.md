# Managed planning worker deployment contract

The paired deployment operator is [planner_release.py](planner_release.py).
Its source/configuration and activation contract is in
[548-service-hosting](../../../docs/specs/548-service-hosting.md). It prepares
and controls a dedicated non-root HTTP/worker namespace without restarting the
existing engine or Genie. The [candidate unit](linker-planner-worker.service.in)
remains the standalone template reference. Its systemd semantics are in the
[hosting research](../../../docs/research/2026-10-24-managed-worker/HOSTING.md).
The complete workbench still needs production workload limits, staged site
acceptance and deployment/readback. The existing HTTP service alone does not
execute queued numerical jobs.

Before staging a unit, replace `@RELEASE_PATH@` with the absolute immutable
engine release path whose environment was installed at that location. Replace
`@STOP_BUDGET_SECONDS@` with the measured/approved operator stop budget. The
2-second restart delay is an operational choice inherited from the existing
engine unit; neither it nor the local 30-second drain is a production capacity
claim. Do not point retained workers at `current` or move a virtual environment.
Bind executable, working directory and imported package/source to that release.
Reject unexpanded placeholders, whitespace/control characters in the release
path and nonpositive/nonfinite stop budgets before installing a rendered file.

The private `/etc/linker-planner-worker.env` contains five non-secret settings:
`LINKER_PLANNER_CONFIG`, `LINKER_PLANNER_WORKER_CONFIG`,
`LINKER_PLANNER_RUNTIME_SHA256`, `LINKER_PLANNER_EXECUTION_KEY` and
`LINKER_PLANNER_STORAGE_BINDING`. The two JSON paths must identify the intended
workspace and worker policy. The three hashes must match the authenticated
HTTP `/planning/version` response. Do not supply `INVOCATION_ID`; systemd
generates it. Do not copy service, provider or model credentials into this file.
Distinct retained workers need distinct policy names/readiness paths and unit
names; their execution keys route their tasks within the same compatible store.

For a planned replacement, use the **currently retained executable** and its
configuration to run `python -m linker_engine.planning.worker_host control
drain`. This closes new evaluations transactionally while preserving exact
receipt replay, reads, cancellation and already queued execution. Read `control
status` until pending is zero. A deadline, missing matching executor or a
foreign-version queued task refuses replacement: preserve the executable,
configuration and queue, resolve the missing version, and keep admission closed.
Do not infer queue completion from `systemctl stop` or a clean SIGTERM.

After the queue is drained, keep the prior executable/configuration recoverable
and stage the new matching HTTP and worker. Validate the rendered unit with the
actual host's `systemd-analyze verify` before installation. `Type=exec` proves
invocation only. Read the worker readiness record and verify its live process,
systemd invocation ID, runtime hash, execution key and storage binding against
the new HTTP identity. Exercise an authenticated synthetic queue/result and
lease/cancellation check in the staging environment. Only then use the matching
executable's `control resume` and publish the site's service address.

Unexpected process loss leaves leases durable. Restart the retained matching
release so it can recover its tasks; a new release cannot silently relabel or
calculate an old job. Keep each release/configuration while a pending job needs
its execution key. Schema compatibility and routing tests are prerequisites
for retained releases sharing a store. Rollback likewise uses the previous
executable and matching configuration after a successful drain; never rewrite
frozen request or result bytes to make a version appear compatible.

## Workspace capacity

The publisher sets `minimum_free_bytes` in the deployed runtime policy to the
free space it needs for a release. New projects, revisions, imports and queued
calculations use available workspace storage. Under storage pressure, an
uncommitted command returns HTTP 503 and can be retried with its original key.
Reads, committed receipts and authorised deletions remain available. Workers
resume the same queued calculation once the host has space, for example after
retired deployment artifacts are reclaimed. A storage retry waits for the
configured retry delay and preserves the calculation's remaining attempts.
Collection of unreferenced project blobs follows the existing maintenance
procedure with the queue drained.

## Expanded clear-roof jobs

The optional `geometric_pv_clear_flat_roof` runtime policy may only be enabled
with an explicit `expanded_job` worker policy. Absence keeps the ordinary
worker and its existing work limits unchanged.

The separate `geometric_pv_clear_pitched_roof` policy is disabled when absent
and also requires the same isolated worker mechanism. Do not enable it on a
host until a representative pitched-roof job has completed under that host's
configured isolation and resource guard; flat-roof measurements do not prove
the pitched-roof envelope.

The measured flat-roof host envelope uses:

```json
{
  "cpu_quota_percent": 20,
  "memory_max_bytes": 1258291200,
  "minimum_available_bytes": 1610612736,
  "timeout_seconds": 600,
  "health_ports": [8901, 8911]
}
```

Ports must be the deployment's two actual loopback `/health` endpoints. The
resource maxima and memory floor cannot be relaxed beyond this measured
envelope. The release operator adds `Delegate=cpu memory pids` and
`DelegateSubgroup=supervisor` only when the expanded policy is configured;
the host must support systemd's delegated cgroup-v2 subgroups. A missing
delegate or worker policy prevents worker readiness, rather than running an
expanded task without limits.

An expanded run has a distinct frozen execution class. The ordinary worker
continues to claim ordinary jobs while one expanded lease is renewed in the
same service; its child alone enters the bounded cgroup and starts with one
numerical thread and nice 19. Ordinary execution freezes the child and then
resumes it. Two failed/slow health checks also freeze it; persistent pressure,
the configured deadline, low host memory, loss of the lease, or service stop
terminates the child and empties its cgroup. The child performs the existing
lease-fenced publication transaction inside its cgroup; the parent confirms the
same completed lease and output without re-reading the large witness. A resource failure is recorded
as `expanded_resource_unavailable`; cancellation or loss of lease cannot
publish a result. `KillMode=control-group` remains required for service loss.
The child labels temporary CAS writes with its unique lease token. Once the
child cgroup is empty the worker removes only that attempt's exact temporary
names, leaving other writers and published blobs untouched. Sudden service or
host loss still uses the existing stopped-window CAS retention procedure.

The cgroup proof is a host capability, not a capacity claim for all roofs.
For synthetic host verification, use `systemd-run --collect`; after collecting
the journal, verify that the owned temporary root and cgroup are absent and the
transient unit is `not-found`. This does not change persistent production units.
Production activation additionally needs the actual native queue, pause,
cancellation, timeout, normal-job latency, health, result and cleanup evidence
for the selected release. The 96-module synthetic measurement and its scope
are recorded in the existing 548 acceptance index.

## Bounded routine maintenance

The VPS runs `linker-planner-backup.timer` independently of a desktop login.
One minute after activation and hourly from 02:00 through 23:00 UTC, it checks
for a completed backup. The first successful verification and rotation sets
`backup_day` and `last_success_at`. A busy queue, service error or interrupted
attempt leaves the day open for the next check. The timer persists across
reboots. The online runner cannot stage recovery, drain a queue, stop the
planner or collect live objects.

### Installing the VPS timer

Stage the reviewed `planner_backup.py`, `planner_maintenance.py`,
`planner_maintenance_source.py`,
`linker-planner-backup.service.in` and `linker-planner-backup.timer` together in
a new, root-owned `/opt/linker-planner-backup/releases/<commit>/`. Replace
`@REVISION@` with that full Git commit in the service template and run
`systemd-analyze verify` on the resulting service and timer. The launcher uses
the environment of the selected planner for each invocation. No permanent
reference to a disposable release or SSH credential is required.

At first installation only, run `/usr/bin/python3 -I -B planner_backup.py
--initialize` there. This creates a mode-0700 archive directory and a stable
owner. Never initialize over existing files. Preserve the registry and owner
on upgrades. Check for existing units, install the verified pair under
`/etc/systemd/system`, reload systemd and enable only the backup timer with
`systemctl enable --now linker-planner-backup.timer`. Check its next activation,
the oneshot exit status, the journal and the private registry. To roll back,
disable the timer, let any current verification finish and restore the previous
unit pair or remove just the two new units. Reload systemd. Preserve archives
and both planner services throughout.

The native source operation has 30 minutes and the whole service has 40.
The initial point copies all blob bytes. Later points hardlink identical bytes
only from the preceding verified archive. The runner estimates the new point
including allocation overhead and refuses it if the archive tree would exceed
8 GiB or leave less than 4 GiB free. On `archive_capacity`, check the disk
and report growth before adjusting the budget. Previous points stay intact.

### Checking recovery

Read `/opt/linker-planner-backup/archives/RECOVERY-POINTS.json` under the shared
`maintenance.lock`. Verify the latest registered manifest and database hashes.
Use `archive.restore(point, new_directory)` to restore into an empty, private
sibling location outside the live workspace and archive tree. Compare project,
revision, run and job counts, database integrity, referenced blobs and a known
report. Remove only the temporary exercise copy. A same-disk archive covers
application recovery. Verify the provider's separate weekly VPS backups in
the hosting account for whole-server recovery. These operate on a different
schedule and a full VPS restore replaces the server. Never test one by
overwriting the running site.

An idle pair receives a low-priority advisory scan followed by a verified
online backup, even when the scan has no deletion candidates. The scan records
counts and bytes, never buyer data or object identifiers. Read the last
`complete` result with `mode=backup` and check the archive's manifest, source
and timestamp. A busy or unavailable service does not count as a successful
backup. An old remote staging marker is reported as `cleanup_pending` and stays
in place for the operator. A complete marker protects its verified local
archive during rotation, including recovery after interrupted publication. If
that binding cannot be verified, rotation stops before retiring any archive.

To collect objects, use the separate SSH mode of the runner manually in an agreed low-traffic UTC
window. Supply all the installed host, root, archive, owner and timing options,
and add `--collect-seconds N`. This option is never included in launchd. Choose
N for the offline collector alone and allow additional time for draining, stopping
and recovering the HTTP and worker services. A separate daily marker limits manual
collection to one attempt. A release whose native operator lacks this bounded
mode must be upgraded before collection. Online backups continue to work.

Manual collection first checks selected readiness, queue state and the full
read-only plan. A busy or empty plan keeps the pair up. Rechecking the plan and
verifying recovery coverage inside the native operator use the remaining work
budget, independently of the service startup deadline. The operator checks idle
state again, and skips a shutdown if the online checks already took at least N
seconds or the work budget cannot cover draining, stopping and collection.
The offline collector gets at most N seconds and never more than the remaining
work budget. Paired recovery has its own reserve. A second work alarm must not
interrupt the operator's `finally` recovery. A skipped or failed operation
requires inspection before another attempt. The archive registry's source
host and root must match.

Each backup reuses immutable CAS bytes from the latest independently
verified archive. A fresh SQLite backup-to-memory and missing CAS bytes travel
under the source's shared CAS lock until the archive writer completes native verification,
atomic publish and acknowledgement. An identical complete archive is reused.
There is at most one incoming candidate; a lost publish reply is reconciled
against that verified candidate and the registry before another copy is made.
The owner is persisted for this namespace before any snapshot/staging work;
reuse it across utility-source upgrades rather than generating a daily owner.
Managed archives keep N=3, with explicit database baselines and current recovery
bindings protected. Unknown files and peer evidence are not retirement targets.
Original archives are never edited, and no extra full audit copy is created.

Only manual collection uses a temporary, owner-bound remote recovery root.
It contains independent single-link DB and
manifest files plus immutable source CAS hardlinks. The selected native
`retention SPEC --apply --when-idle --recovery PATH` owns `operator.lock`, rechecks
idle/zero/independent coverage before closing admission, stops and verifies both
writers, recomputes the strict full closure offline, and restores the pair in
`finally`. Removing the temporary root after reliable recovery releases the
remaining hardlinks. Only then can physical space be reported. An ambiguous
network outcome must be investigated before another deletion. The next manual
collection resolves the owned root against a verified local archive first.

Safe events use the existing system syslog with prefix
`linker-planner-maintenance`; stdout is only a foreground convenience. Operators
can read the Mac unified log using that exact prefix. One private
`maintenance-<owner>.json` in the archive root holds the last local check,
last real maintenance result and most recent failure. Hourly outside-window and
zero-work checks do not erase the failure. It has no customer data, credentials,
candidate lists, event-history array or user notification. The singleton lock
inode stays with the registry; temporary files and SSH process groups do not.

### Legacy desktop caller

The legacy SSH caller has a single attempt in the 02:00–03:00 UTC window.
Its launchd installer remains available for an explicit fallback. Keep that
timer unloaded while the VPS schedule owns the backups. Existing desktop
recovery points are separate and remain readable.

### Stable Mac deployment inputs

Do not install a plist pointing into a disposable development worktree or keep
its large development environment for this utility. Prepare a small immutable
source at
`~/de-linker-ops/planner-maintenance/releases/<merged-commit>/`, retaining only
current and previous utility sources. It needs engine `src/`, `schemas/`,
`pyproject.toml`, `uv.lock` and the maintenance runner, source payload, installer and release operator in
`ops/`; exclude tests, node_modules, vendor, caches and a copied venv. The original
engine `RuntimeSnapshot` does not include these operator files, so this ops-only
change does not require relabelling numerical preparation fixtures.

The scheduler's interpreter must be a **dedicated environment outside every
`releases/` root**, created from this source's lock:

```
cd ~/de-linker-ops/planner-maintenance
UV_PROJECT_ENVIRONMENT=$PWD/venv uv sync --frozen --no-dev \
  --no-install-project --project releases/<merged-commit>
# -> ~/de-linker-ops/planner-maintenance/venv/bin/python
```

`UV_PROJECT_ENVIRONMENT` is required: without it `uv sync --project` places the
environment inside the release directory, where the next rotation deletes it.

Pass it as `--python .../planner-maintenance/venv/bin/python`. Do not borrow a
knowledge-worker release interpreter: each service prunes its own `releases/`
directory (keeping the live version, its rollback target and one spare), so a
borrowed interpreter satisfies rendering while that release is current and is
then deleted. The scheduler keeps a plist pointing at the now-absent file, never
starts the runner, and reports exit 78 (EX_CONFIG) once per wakeup. That is the
failure the 2026-11-11 instance repair found: the definition still named
`knowledge-worker/releases/1418dc26e14c/.venv/bin/python` months after that
release was reaped, and no maintenance round had run since. An interpreter
under a release root is refused outright; the shared environment is 243 MB and
costs nothing to rebuild from `uv.lock`.

Installation now verifies the deployed source before the scheduler owns it: the
runner's real `import linker_engine.planning.{archive,retention,workspace}` must
succeed with that release's `src`, which turns a silent post-install exit 78 into
an installation error. It also reads back the loaded definition and requires the
`launchctl print` path to be the installed plist, so a label still holding the
retained `.previous.plist` fails instead of leaving the edited definition unused.

Rendering the plist changes no scheduler. Inspect the exact source, interpreter,
owner, archive root and UTC options before explicit installation. A failed or
interrupted bootstrap is read back: only the exact newly installed argument list
can be unloaded, and its label/process exit must be confirmed before restoring
the prior disk plist. An unknown/foreign loaded definition is left untouched and
reported as unconfirmed. Real scheduler installation, backup, GC and deployed
log/readiness readback are separate rollout acceptance, not local-test claims.

## Planner source closure

For every new candidate, use the reviewed Git source entrypoint to pack the
complete runtime, including `src`, `schemas`, `data`, `ops`, `.python-version`,
`pyproject.toml`, and `uv.lock`. Do not assemble this list manually. The entrypoint
uses the shared standard-library module `ops/release_source.py`. It accepts an
exact merged commit and checks the Planner packer and shared module against
that commit. The Engine operator is ordinary archived data. Packing never
executes it. The Planner uses one Git inventory for both manifest snapshots.
Both controllers pin the helper before executing it. See the
[helper review procedure](legacy-release.md) when changing shared code.
Native `prepare` checks the selected release’s own verifier and archive before
preparing a new release. Later preflight rechecks the source
and the frozen manifest. Previously prepared releases without the new manifest
remain readable for normal rollback; do not add one to an old release.

After the recovery point and release-window checks, stream the archive directly
into the one newly created, unselected final release directory. For example,
with `repo`, `revision`, and `candidate` set to the reviewed absolute checkout,
full merged commit, and unique remote `/opt/linker-planner/releases/<64-hex>`:

```sh
set -o pipefail
python3 "$repo/services/engine/ops/planner_source.py" --repository "$repo" \
  --revision "$revision" | ssh -T linker-services \
  "mkdir '$candidate' && tar -xf - -C '$candidate'"
```

Create the final-path locked environment and copy the approved runtime/worker
policies before invoking the candidate's `planner_release.py prepare`, `activate`
and `status`. Keep the current/previous pair and the native input floor; the
source archive does not substitute for backup, service readiness or consumer
readback. On an interrupted stage, preserve or remove only the identified,
unselected candidate after checking ownership and active readers.

## Preparation fixture exports

Run the existing exporter from `services/engine` with that host's existing
environment and `PYTHONPATH=src:tests`:

```sh
python -c 'from tests.planning.export_preparation_fixture import rendered; print(rendered(), end="")'
```

The browser fixture runs the real kernels with a stable synthetic runtime
identity. Each platform baseline records the SHA-256 of the engine file list
and bytes used for its native export. The test compares every generated field,
including artifact hashes, on the recorded runtime. Other runtimes retain the
explicit exceptions for measured differences in native floating-point results.
Regenerate when this comparison changes. Production releases continue to bind
each run to the full source, platform and dependency snapshot.

An isolated Linux export needs `src/`, `tests/` (including its fixtures),
`schemas/`, `pyproject.toml` and `uv.lock` at their original engine paths.
Its helpers also read exactly these four repository-relative originals:

- `fixtures/planning/geometry-flat.json`
- `docs/research/2026-10-24-pv-generation/raw/berlin-2005-2023-nohorizon.tmy.json`
- `docs/research/2026-10-24-pv-generation/raw/weather-provenance.json`
- `docs/research/2026-10-23-pv-inputs/raw/era5-berlin-2020.seriescalc.json`

Reuse the existing Linux interpreter only for dependencies; ensure imports
resolve to the isolated `src`, rather than installed production code. Keep one
task-owned temporary repository, set its `TMPDIR` inside it, run at nice 19
with numerical library threads set to one and a 60-second exporter deadline.
Terminate and reap the owned process group on timeout/cancellation. Remove the
source package and synthetic SQLite/CAS in `finally`, with caller-side cleanup
and a final absence check. Do not copy a venv or touch live workspaces/services.

## Retained panel designs and reports

Run the candidate’s panel migration against an isolated copy of the private workspace.
Use the same interpreter, PDF fonts and rendering dependencies as the planner service.

```sh
python -m linker_engine.planning.panel_migration --workspace "$planner_workspace"
python -m linker_engine.planning.panel_migration --workspace "$planner_workspace" --apply
python -m linker_engine.planning.panel_migration --workspace "$planner_workspace"
```

The first command counts affected revisions, current projects and report files.
Applying it appends one revision to each current project with a catalog-linked panel.
Roof measurements, panel assignments, project IDs and ownership carry over. A recorded
temperature coefficient carries over from the matching project's saved calculation.
The migration creates new owned report files and records the original ID and byte
digest on each reissue. An existing inquiry or account link resolves to that reissue.
Original report bytes, signed handoff snapshots and prior revisions remain in the
private archive. On the final read, all change counts should be zero. The historical
revision count continues to describe the retained originals.

For cutover, retain the paired database and blob recovery point described above.
Drain the planner and stop both HTTP and worker writes. Apply the migration, activate
the matched planner and cable-only Woo feed, then resume. Before admitting new
writes, check a retained project's roof, filled positions and owner from its normal
entry, including its previous report, materials download, inquiry link and Genie.
Restore the pre-cutover database and blob snapshot with the previous release if the
cutover verification fails before writes resume.
