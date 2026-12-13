# Buyer outcome checks

The site availability timer remains independent. This additional check runs only on trusted operations hosts. It holds no customer credentials or snapshots in Git.

## Operations Mac

Install collect.py, collect.php and watch.py together under the operator's Application Support directory. Run collect.py using Python 3.11 or newer. With no arguments it prints only counts, failure categories and affected internal identifiers. The --push flag updates the server observation over the established linker-services SSH connection. Use a per-user LaunchAgent with a ten-minute interval. Its last.json file contains the latest result. The Mac uses its existing mailbox and WordPress SSH connections. The mailbox is opened read-only. The collector compares Message-ID digests for commercial inquiries and landing references in subject headers. No body or message header is forwarded.

The check covers received inquiries, issued quotations and landing rows between fifteen minutes and seven days old. Handled and erased orders are left alone. A matching item proves presence in the monitored inbox at scan time. Archiving a message can make it disappear from this check. Open an affected record and verify staff ownership, review, and delivery before any manual response. The checker never resends an inquiry. A full inbox scan or order query beyond its limit reports unavailability.

## Service host

Keep watch.py under /opt/linker-buyer-watch with a private state directory. Install linker-buyer-watch.service and its timer under /etc/systemd/system. Verify the read-only collector, send one observation, then start the service and enable the timer. Use systemctl status and journalctl for the unit and inspect status.json for active categories and pending messages. When the Mac misses a full hour the service raises a separate alert. An unreadable check cannot clear previously outstanding order alerts.

Each cycle verifies the expected SKU and language link in both live catalogs, scans recent Planner HTTP server errors, and checks up to 500 Genie turns from the last 25 minutes. The checker reads service logs without replaying prompts or creating leads. It cannot detect every wrong answer, missing browser request or inappropriate recommendation.

Genie v2 can mark a turn as grounded whenever a tool ran. The monitor raises `genie_retrieval` when `linker/search-knowledge` reports `ok: false` and `index_unavailable`, even if another call succeeded. A keywords-only search signals degraded retrieval even when it has hits. A new turn must have RRF results to prove recovery. The earlier embedding and fallback signals remain in scope. Tool arguments and document text stay in SQLite.

After the failure leaves the observation window, a later grounded turn must show a successful document search with a nonempty chunk ID and no fallback, recorded failure or index outage. Quiet periods, product searches, conversation alone and empty results cannot clear the alert. Only schemas without a `tool_calls` column retain the earlier model or document route check. For this update, replace the service host's `/opt/linker-buyer-watch/watch.py` while preserving its state directory. The next scheduled run loads the script. The timer, Mac observation format and Genie database schema are unchanged.

Alerts use the existing site-alert.py transport and its server-side configuration. They go to the operations mailbox that receives business notices and use only categories and record numbers. SMTP failures retain a bounded queue. The monitor distinguishes an incident disappearing from its observation window from confirmation by a staff member.

To remove, disable and stop the new timer and service, unload the specific user agent and retain pending alerts for review. Leave the original availability units and their state intact. Run the isolated unit suite from the repo root with python3 -B -m unittest discover -s tools/buyer-watch.

## Live template check and stopped notifications

The operations Mac also runs meter.mjs on the first cycle and after 55 minutes. Install the same playwright-core version as the E2E lockfile alongside it and use the matching Chromium runtime. Without --record the script prints the result. With --review it uses the isolated site at port 8900 and cannot replace a live reading. Each language gets a fresh browser context. Requests other than same-origin GET and HEAD are blocked. A known 600 kW import and zero export are inserted in the current official template. Both the control value and the attached estimate are checked. A missing or outdated reading raises a separate incident.

WooCommerce's staff review screen and PendingNotifications::ids supply the additional outstanding notification list outside the seven-day mail comparison. Those rows stay in scope until disposition, erasure or a change of applicable business status. The Mac does not upload addresses or message digests. The planner keeps the latest server time and fixed reason for each of 24 possible stage and result pairs in non-autoloaded options. Each pair overwrites its own slot. Collection ignores readings older than one day. Only the one-day transient includes a short digest of the random attempt ID. Losing that cache entry does not remove the failure from the next check. A separate native session proof is required for each batch. There are no public read, retry or write operations on business records in this diagnostic route. Stopped checks do not establish recovery. A browser closed before its one-second batch flush can lose its last diagnostic.
