# Buyer outcome checks

The site availability timer remains independent. This additional check runs only on trusted operations hosts. It holds no customer credentials or snapshots in Git.

## Automatic collection

The web host reads the native WordPress records and the existing private Chester mail profile. The service host schedules collection and independently runs the live meter checks. This path needs no personal login session.

On the web host, install the reviewed collect.php, collect.py, hosted.py and watch.py together outside the public directory. The reader expects the existing owner-only customer-smtp.env in the site's private configuration directory. It verifies the owner address and mail host and opens INBOX read-only. Only Message-ID and Subject headers are examined. It returns validated categories, affected internal identifiers and verified stage names. No mailbox credential, mail header, customer address or body crosses the reader connection.

The web host accepts a dedicated source-restricted service key with forwarding, user startup scripts and interactive access disabled. The fixed command runs the site reader in isolated Python mode with --site. It accepts only the literal buyer-status-v1 operation. Keep the identity on the service host. Pin the web host key and configure the private reader/ssh_config alias buyer-receipts to use only that dedicated identity. Before activating, check a denied operation and a valid response. If access is revoked, remove only that service authorization and retire its identity after the collector is disabled.

On the service host, keep the existing watcher, state and independent notification timer. Install the same watch.py, collect.py and hosted.py under reader with refresh.py, run_meter.py and both linker-buyer-receipts units. The isolated meter-runtime contains the original meter.mjs, a compatible Node binary under bin, playwright-core pinned by the E2E lock, its matching browser under browsers and any required shared libraries under libs. Keep the install read-only to the browser. A transient dynamic user receives only the runtime bind mount and restricted network access. No dependency on the operator's private SSH configuration is required.

Run the isolated browser and read-only site checks first. Confirm that their incident sets agree with the existing observation. Stop the old collector, enable the new receipts timer, and verify a natural cycle against the delivery and meter timestamps. The receipts service runs once every ten minutes. Its precheck reuses a valid meter reading for up to 55 minutes. A failed browser check cannot prevent the inbox inspection. A failed website read cannot clear outstanding inbox incidents. The separate five-minute notification timer keeps the existing queue and detects an overdue collector.

## Optional local recovery

If the service-side reader needs to be rolled back, stop its timer and wait for the running cycle to finish. Re-enable only the original operator collector after confirming it can independently check WordPress, the owner inbox and both templates. The original collect.py command accepts --push for this fallback. Only one source should write the delivery observation. Never clear pending incidents during a handover.

The check covers received inquiries, issued quotations and landing rows between fifteen minutes and seven days old. Handled and erased orders are left alone. A matching item proves presence in the monitored inbox at scan time. Archiving a message can make it disappear from this check. Open an affected record and verify staff ownership, review, and delivery before any manual response. The checker never resends an inquiry. A full inbox scan or order query beyond its limit reports unavailability.

## Service host

Keep watch.py under /opt/linker-buyer-watch with a private state directory. Install linker-buyer-watch.service and its timer under /etc/systemd/system. Verify the read-only collector, send one observation, then start the service and enable the timer. Use systemctl status and journalctl for the unit and inspect status.json for active categories and pending messages. When the collector misses a full hour the service raises a separate alert. An unreadable check cannot clear previously outstanding order alerts.

Each cycle verifies the expected SKU and language link in both live catalogs, scans recent Planner HTTP server errors, and checks up to 500 Genie turns from the last 25 minutes. The checker reads service logs without replaying prompts or creating leads. It cannot detect every wrong answer, missing browser request or inappropriate recommendation.

Genie v2 can mark a turn as grounded whenever a tool ran. The monitor raises `genie_retrieval` when `linker/search-knowledge` reports `ok: false` and `index_unavailable`, even if another call succeeded. A keywords-only search signals degraded retrieval even when it has hits. A new turn must have RRF results to prove recovery. The earlier embedding and fallback signals remain in scope. Tool arguments and document text stay in SQLite.

After the failure leaves the observation window, a later grounded turn must show a successful document search with a nonempty chunk ID and no fallback, recorded failure or index outage. Quiet periods, product searches, conversation alone and empty results cannot clear the alert. Only schemas without a `tool_calls` column retain the earlier model or document route check. For this update, replace the service host's `/opt/linker-buyer-watch/watch.py` while preserving its state directory. The next scheduled run loads the script. The timer, Mac observation format and Genie database schema are unchanged.

Alerts use the existing site-alert.py transport and its server-side configuration. They go to the operations mailbox that receives business notices and use only categories and record numbers. SMTP failures retain a bounded queue. The monitor distinguishes an incident disappearing from its observation window from confirmation by a staff member.

To retire the collector, disable its dedicated receipts timer, stop the receipts service and retain pending alerts for review. Leave the original availability units and their state intact. Run the isolated unit suite from the repo root with python3 -B -m unittest discover -s tools/buyer-watch.

## Live template check and stopped notifications

The service host runs meter.mjs on the first cycle and after 55 minutes. Install the same playwright-core version as the E2E lockfile alongside it and use the matching Chromium runtime. Without --record the script prints the result. With --review it uses the isolated site at port 8900 and cannot replace a live reading. Each language gets a fresh browser context. Requests other than same-origin GET and HEAD are blocked. A known 600 kW import and zero export are inserted in the current official template. Both the control value and the attached estimate are checked. A missing or outdated reading raises a separate incident.

WooCommerce's staff review screen and PendingNotifications::ids supply the additional outstanding notification list outside the seven-day mail comparison. Those rows stay in scope until disposition, erasure or a change of applicable business status. The Mac does not upload addresses or message digests. The planner keeps the latest server time and fixed reason for each of 24 possible stage and result pairs in non-autoloaded options. Each pair overwrites its own slot. Collection ignores readings older than one day. Only the one-day transient includes a short digest of the random attempt ID. Losing that cache entry does not remove the failure from the next check. A separate native session proof is required for each batch. There are no public read, retry or write operations on business records in this diagnostic route. Stopped checks do not establish recovery. A browser closed before its one-second batch flush can lose its last diagnostic.
