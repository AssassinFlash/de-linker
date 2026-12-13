#!/usr/bin/env bash
# Run the HTTP price and product tests that need the local shop snapshot.
set -euo pipefail
umask 077
if [[ $# != 1 || ! $1 =~ ^[a-z][a-z0-9_]*$ ]]; then
    echo "Usage: bash plugins/linker-tools/tests/genie-snapshot.sh INSTANCE" >&2
    exit 2
fi
cd "$(dirname "$0")/.."
instance="$HOME/de-linker-local/$1"
export LINKER_WP_ROOT="$instance/wordpress"
[[ -s "$instance/snapshot.json" && -f "$instance/php.ini" && -f "$LINKER_WP_ROOT/wp-load.php" ]] || {
    echo "Load a local shop snapshot first." >&2
    exit 1
}
[[ "$(cd "$LINKER_WP_ROOT/wp-content/plugins/linker-tools" && pwd -P)" == "$(pwd -P)" ]] || {
    echo "The local site must run this checkout." >&2
    exit 1
}
export PHP="${PHP:-php}" WP_CLI_DISABLE_AUTO_CHECK_UPDATE=1
export WP_PHAR
WP_PHAR="$(command -v wp)"
work="$(mktemp -d)"
trap 'rm -f "$work/wp"; rmdir "$work"' EXIT
export LINKER_TOOLS_WP="$work/wp"
cat > "$LINKER_TOOLS_WP" <<'WP'
#!/usr/bin/env bash
set -eu
exec "$PHP" -c "$LINKER_WP_ROOT/../php.ini" "$WP_PHAR" --path="$LINKER_WP_ROOT" "$@"
WP
chmod 700 "$LINKER_TOOLS_WP"
export LINKER_TOOLS_SITE
LINKER_TOOLS_SITE="$("$LINKER_TOOLS_WP" eval '
if ( wp_get_environment_type() !== "local" || DB_NAME !== "linker_" . basename( dirname( rtrim( ABSPATH, "/" ) ) ) ) {
    throw new RuntimeException( "Not a local fixture database." );
}
echo home_url();
')"
[[ $LINKER_TOOLS_SITE =~ ^http://127\.0\.0\.1:[0-9]+$ ]] || { echo "Expected a loopback site." >&2; exit 1; }
"$PHP" -c "$instance/php.ini" vendor/bin/phpunit -c phpunit.integration.xml.dist \
    --fail-on-skipped --fail-on-warning --filter 'GenieCardLinksTest|GeniePricesTest'
