#!/usr/bin/env bash
#
# Run the whole PHPUnit suite in several processes at once.
#
# Do not run this directly: bin/test-local.sh --parallel prepares the test
# environment, checks the MySQL container and then runs this script.
#
# The test files are divided into shards. Each shard has its own database and
# its own copy of WordPress and the test library, because tests write to the
# options, the tables and the uploads directory. The copies and the databases
# belong to this run only and are deleted when it ends.
#
# A shard runs only some of the files in one PHP process, so a test that passes
# here and fails in "composer test-local" (or the other way round) depends on
# what another file left behind. CI runs the suite in one process.
#
# Usage: composer test-parallel
#
# Environment:
#   JP4WC_TEST_SHARDS  Number of processes, 1 to 16 (default: 4).

set -euo pipefail

die() {
	echo "test-parallel: $*" >&2
	exit 1
}

SHARDS="${JP4WC_TEST_SHARDS:-4}"
if ! [[ "$SHARDS" =~ ^[1-9][0-9]?$ ]] || [ "$SHARDS" -gt 16 ]; then
	die "JP4WC_TEST_SHARDS must be a number from 1 to 16, got '$SHARDS'."
fi
for name in WP_TESTS_DIR WP_CORE_DIR JP4WC_TEST_CONTAINER JP4WC_TEST_DB_USER JP4WC_TEST_DB_PASS; do
	[ -n "${!name:-}" ] || die "$name is not set. Run 'composer test-parallel'."
done

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

RUN_DIR=""
PIDS=()
DB_PREFIX="jp4wc_parallel_$$"

mysql_query() {
	docker exec -e MYSQL_PWD="$JP4WC_TEST_DB_PASS" "$JP4WC_TEST_CONTAINER" mysql -u"$JP4WC_TEST_DB_USER" -e "$1" </dev/null
}

cleanup() {
	local code=$? pid i sql=""
	trap '' INT TERM HUP
	trap - EXIT
	# Processes in the background ignore Ctrl-C, so stop them here.
	for pid in ${PIDS[@]+"${PIDS[@]}"}; do
		kill "$pid" 2>/dev/null || true
	done
	wait 2>/dev/null || true
	if [ -n "$RUN_DIR" ]; then
		for ((i = 0; i < SHARDS; i++)); do
			sql+="DROP DATABASE IF EXISTS ${DB_PREFIX}_$i;"
		done
		mysql_query "$sql" || echo "test-parallel: could not drop the databases ${DB_PREFIX}_*." >&2
		rm -rf "${RUN_DIR:?}"
	fi
	exit "$code"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

RUN_DIR="$(mktemp -d "$(dirname "$WP_CORE_DIR")/parallel.XXXXXX")"

# The configuration PHPUnit would take by itself.
CONFIG="$ROOT_DIR/phpunit.xml"
[ -f "$CONFIG" ] || CONFIG="$ROOT_DIR/phpunit.xml.dist"

# One configuration per shard, with the files of its test suite divided so that
# each shard has about the same number of test methods. Prints the number of
# shards, which is smaller when there are fewer files.
# shellcheck disable=SC2016 # The PHP code is meant to be single-quoted.
COUNT="$(php -r '
	list( , $source, $out, $shards ) = $argv;
	$root   = dirname( $source );
	$config = new DOMDocument();
	$config->load( $source ) || exit( 1 );
	$xpath = new DOMXPath( $config );
	$full  = static function ( $path ) use ( $root ) {
		return realpath( "/" === $path[0] ? $path : "$root/$path" );
	};
	$files = array();
	foreach ( $xpath->query( "//testsuite/directory" ) as $node ) {
		$prefix = $node->getAttribute( "prefix" );
		$suffix = $node->getAttribute( "suffix" ) ?: "Test.php";
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $full( trim( $node->textContent ) ), FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$name = $file->getFilename();
			if ( 0 === strpos( $name, $prefix ) && substr( $name, -strlen( $suffix ) ) === $suffix ) {
				$files[ $file->getRealPath() ] = 1;
			}
		}
	}
	foreach ( $xpath->query( "//testsuite/file" ) as $node ) {
		$files[ $full( trim( $node->textContent ) ) ] = 1;
	}
	foreach ( $xpath->query( "//testsuite/exclude" ) as $node ) {
		unset( $files[ $full( trim( $node->textContent ) ) ] );
	}
	if ( ! $files ) {
		fwrite( STDERR, "no test files found through $source\n" );
		exit( 1 );
	}
	foreach ( $files as $file => $weight ) {
		$files[ $file ] = max( 1, preg_match_all( "/function\s+test/", file_get_contents( $file ) ) );
	}
	ksort( $files );
	arsort( $files );
	$shards = min( (int) $shards, count( $files ) );
	$load   = array_fill( 0, $shards, 0 );
	$lists  = array_fill( 0, $shards, array() );
	foreach ( $files as $file => $weight ) {
		$i             = array_search( min( $load ), $load, true );
		$load[ $i ]   += $weight;
		$lists[ $i ][] = $file;
	}
	$phpunit = $config->documentElement;
	$phpunit->setAttribute( "bootstrap", $full( $phpunit->getAttribute( "bootstrap" ) ) );
	$suites = $xpath->query( "/phpunit/testsuites" )->item( 0 );
	foreach ( $lists as $i => $list ) {
		$suites->textContent = "";
		$suite               = $suites->appendChild( $config->createElement( "testsuite" ) );
		$suite->setAttribute( "name", "shard-$i" );
		sort( $list );
		foreach ( $list as $file ) {
			$suite->appendChild( $config->createElement( "file" ) )->appendChild( $config->createTextNode( $file ) );
		}
		$config->save( "$out/$i.xml" ) || exit( 1 );
	}
	echo $shards;
' "$CONFIG" "$RUN_DIR" "$SHARDS")" || die "could not divide the tests. $COUNT"
[[ "$COUNT" =~ ^[0-9]+$ ]] || die "could not divide the tests. $COUNT"
SHARDS="$COUNT"

# Clones that share their blocks with the original where the file system can
# (APFS, Btrfs, XFS), plain copies elsewhere.
copy_tree() {
	cp -cR "$1" "$2" 2>/dev/null || cp -R --reflink=auto "$1" "$2" 2>/dev/null || {
		rm -rf "${2:?}"
		cp -R "$1" "$2"
	}
}

echo "Preparing $SHARDS copies of the test environment..."
sql=""
for ((i = 0; i < SHARDS; i++)); do
	sql+="CREATE DATABASE ${DB_PREFIX}_$i;"
done
mysql_query "$sql" || die "could not create the databases."

for ((i = 0; i < SHARDS; i++)); do
	copy_tree "$WP_CORE_DIR" "$RUN_DIR/core$i"
	copy_tree "$WP_TESTS_DIR" "$RUN_DIR/lib$i"
	config="$RUN_DIR/lib$i/wp-tests-config.php"
	sed -e "s#^define( 'DB_NAME', .*#define( 'DB_NAME', '${DB_PREFIX}_$i' );#" \
		-e "s#^define( 'ABSPATH', .*#define( 'ABSPATH', '$RUN_DIR/core$i/' );#" \
		"$WP_TESTS_DIR/wp-tests-config.php" >"$config"
	# Two shards on one database would break each other's tests.
	if ! grep -qF "'${DB_PREFIX}_$i'" "$config" || ! grep -qF "'$RUN_DIR/core$i/'" "$config"; then
		die "could not point the copy $i of wp-tests-config.php at its own database and WordPress."
	fi
done

echo "Running the tests in $SHARDS processes..."
SECONDS=0
for ((i = 0; i < SHARDS; i++)); do
	WP_CORE_DIR="$RUN_DIR/core$i" \
		WP_TESTS_DIR="$RUN_DIR/lib$i" \
		WC_PLUGIN_DIR="$RUN_DIR/core$i/wp-content/plugins/woocommerce/woocommerce.php" \
		vendor/bin/phpunit -c "$RUN_DIR/$i.xml" >"$RUN_DIR/$i.log" 2>&1 &
	PIDS+=("$!")
done

failed=0
tests=0
assertions=0
for ((i = 0; i < SHARDS; i++)); do
	code=0
	wait "${PIDS[$i]}" || code=$?
	# "OK (12 tests, 34 assertions)" or "Tests: 12, Assertions: 34, Failures: 1."
	# A process that died without a result can still have exited with 0.
	summary="$(grep -E '^(OK \([0-9]+ tests?, |Tests: [0-9]+, )' "$RUN_DIR/$i.log" | tail -n 1 || true)"
	if [ "$code" -ne 0 ] || [ -z "$summary" ]; then
		failed=$((failed + 1))
		echo
		echo "=== Shard $i failed (exit $code) ==="
		cat "$RUN_DIR/$i.log"
	else
		echo "Shard $i: $summary"
	fi
	if [[ "$summary" =~ ([0-9]+)[^0-9]+([0-9]+) ]]; then
		tests=$((tests + BASH_REMATCH[1]))
		assertions=$((assertions + BASH_REMATCH[2]))
	fi
done
PIDS=()

echo
echo "Total: $tests tests, $assertions assertions in $SHARDS processes, ${SECONDS}s."
if [ "$failed" -ne 0 ]; then
	die "$failed of $SHARDS shards failed (see above)."
fi
