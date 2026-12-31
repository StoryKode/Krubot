#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────
# test-local.sh — Krubot local test runner (works in TWO contexts)
#
#   Mode "repo"     → cwd = Krubot source checkout
#                     uses ./vendor/bin/phpunit + ./phpunit.xml.dist
#   Mode "consumer" → cwd = Laravel project (krubist) with
#                     vendor/storykode/krubot installed
#                     uses ./vendor/bin/phpunit + Krubot's phpunit config
#                     registers autoload for Krubot's tests (relative, cross-OS)
#
# Usage:
#   cd /path/to/krubist && bash vendor/storykode/krubot/.github/scripts/test-local.sh
#   cd /path/to/Krubot      && bash .github/scripts/test-local.sh
#
#   bash ... 8.5                # PHP 8.5 FutureProof
#   bash ... -v | -vv | -vvv    # stream phpunit output after every shard
#   bash ... --verbose          # same as -vvv
#   bash ... -xv                # per-file / per-test detail + timing (from JUnit XML)
#   bash ... -xvr               # same as -xv, PLUS live phpunit stream (raw)
#   VERBOSE=1 bash ...          # env-var form still works
#   MEMORY_LIMIT=1G bash …      # higher per-shard memory
# ─────────────────────────────────────────────────────────────────────────────
set -u

GREEN=$'\e[32m'; RED=$'\e[31m'; YELLOW=$'\e[33m'; CYAN=$'\e[36m'; BOLD=$'\e[1m'; DIM=$'\e[2m'; RESET=$'\e[0m'

PHP_VER="8.2"
MEMORY_LIMIT="${MEMORY_LIMIT:-512M}"
VERBOSE="${VERBOSE:-0}"
XVERBOSE="${XVERBOSE:-0}"
SHARD_DIR="junit-parts-local"

# ── CLI argument parsing ────────────────────────────────────────────────────
#   8.5 / 8.2 / ...     → PHP version
#   -v | -vv | -vvv     → verbose (stream phpunit output per shard)
#   --verbose           → same as -vvv
#   -xv | --xverbose    → x-verbose: per-file / per-test detail + timing
#   -xvr                → x-verbose + raw stream (same as -xv + -vvv)
# Environment variables still work (VERBOSE=1, XVERBOSE=1, MEMORY_LIMIT=1G, ...).
for arg in "$@"; do
    case "$arg" in
        -v|-vv|-vvv|--verbose)
            VERBOSE=1
            ;;
        -xv|--xverbose)
            XVERBOSE=1
            ;;
        -xvr)
            XVERBOSE=1
            VERBOSE=1
            ;;
        [0-9]*.[0-9]*)
            PHP_VER="$arg"
            ;;
    esac
done

OUT_JUNIT="junit-${PHP_VER}.xml"

# ── Auto-normalize: if we're inside any vendor/ path, jump to project root ──
if [[ "$(pwd)" == */vendor/* ]]; then
    PROJECT_ROOT="${PWD%%/vendor/*}"
    if [ -d "$PROJECT_ROOT/vendor" ]; then
        echo "  ${DIM}(cd → $PROJECT_ROOT)${RESET}"
        cd "$PROJECT_ROOT" || exit 1
    fi
fi

MODE=""; PACKAGE_ROOT=""; CONFIG=""; TESTS_DIR=""; PHPUNIT_BIN=""; BOOTSTRAP_ARG=""

# ── Mode detection (paths relative to cwd) ──────────────────────────────────
if [ -f phpunit.xml.dist ] && { [ -d tests/Zone ] || [ -d tests/Materials ]; }; then
    MODE="repo"
    PACKAGE_ROOT="."
    PHPUNIT_BIN="./vendor/bin/phpunit"
    if [ "$PHP_VER" = "8.5" ]; then
        for c in phpunit.php85.xml phpunit.php85.xml.xml; do [ -f "$c" ] && { CONFIG="$c"; break; }; done
    else
        for c in phpunit.xml.dist phpunit.xml.dist.xml; do [ -f "$c" ] && { CONFIG="$c"; break; }; done
    fi
    TESTS_DIR="tests"

elif [ -d vendor/storykode/krubot ] && { [ -x vendor/bin/phpunit ] || [ -f vendor/bin/phpunit ]; }; then
    MODE="consumer"
    PACKAGE_ROOT="vendor/storykode/krubot"
    PHPUNIT_BIN="./vendor/bin/phpunit"
    if [ "$PHP_VER" = "8.5" ]; then
        for c in phpunit.php85.xml phpunit.php85.xml.xml; do [ -f "$PACKAGE_ROOT/$c" ] && { CONFIG="$PACKAGE_ROOT/$c"; break; }; done
    else
        for c in phpunit.xml.dist phpunit.xml.dist.xml; do [ -f "$PACKAGE_ROOT/$c" ] && { CONFIG="$PACKAGE_ROOT/$c"; break; }; done
    fi
    TESTS_DIR="$PACKAGE_ROOT/tests"

else
    echo "${RED}❌ Cannot detect Krubot context${RESET}"
    echo "   Run from either:"
    echo "     ${CYAN}cd /path/to/krubist${RESET}   (consumer with storykode/krubot in vendor/)"
    echo "     ${CYAN}cd /path/to/Krubot${RESET}      (Krubot source repo)"
    exit 1
fi

# ── Validate ────────────────────────────────────────────────────────────────
if [ -z "$CONFIG" ] || [ ! -f "$CONFIG" ]; then
    echo "${RED}❌ PHPUnit config not found (PHP $PHP_VER)${RESET}"
    echo "   Looked in: $PACKAGE_ROOT"
    exit 1
fi
if [ ! -f "$PHPUNIT_BIN" ] && [ ! -x "$PHPUNIT_BIN" ]; then
    echo "${RED}❌ PHPUnit not found: $PHPUNIT_BIN  (run: composer install)${RESET}"
    exit 1
fi
if [ ! -d "$TESTS_DIR" ]; then
    echo "${RED}❌ Tests dir not found: $TESTS_DIR${RESET}"
    exit 1
fi

# merge-junit.php: try package first (consumer), then repo root
MERGE_SCRIPT=""
for cand in "$PACKAGE_ROOT/.github/scripts/merge-junit.php" \
            ".github/scripts/merge-junit.php" \
            "vendor/storykode/krubot/.github/scripts/merge-junit.php"; do
    [ -f "$cand" ] && { MERGE_SCRIPT="$cand"; break; }
done
if [ -z "$MERGE_SCRIPT" ]; then
    echo "${RED}❌ merge-junit.php not found${RESET}"
    exit 1
fi

# ── Banner ──────────────────────────────────────────────────────────────────
echo ""
echo "${BOLD}── Krubot local test runner ──${RESET}"
echo "  ${CYAN}Mode${RESET}    : $MODE  ($(pwd))"
echo "  ${CYAN}PHP${RESET}     : $(php -r 'echo PHP_VERSION;')"
echo "  ${CYAN}PHPUnit${RESET} : $("$PHPUNIT_BIN" --version 2>/dev/null | head -1)"
echo "  ${CYAN}Config${RESET}  : $CONFIG"
echo "  ${CYAN}Tests${RESET}   : $TESTS_DIR"
echo "  ${CYAN}Merge${RESET}   : $MERGE_SCRIPT"
echo "  ${CYAN}Memory${RESET}  : $MEMORY_LIMIT per shard"
echo "  ${CYAN}Verbose${RESET} : $([ "$VERBOSE" = "1" ] && echo "ON (streaming phpunit output)" || echo "off")"
echo "  ${CYAN}XVerbose${RESET}: $([ "$XVERBOSE" = "1" ] && echo "ON (per-file / per-test detail + timing)" || echo "off")"
echo "  ${CYAN}Output${RESET}  : $OUT_JUNIT"
echo ""

# ── Bootstrap generator — relative paths + DIRECTORY_SEPARATOR ──────────────
# Uses __DIR__ at runtime so PHP resolves native Windows path itself.
write_bootstrap() {
    local f="$1"
    local tests_subpath="$2"   # e.g. "vendor/storykode/krubot/tests"
    cat > "$f" <<PHP
<?php
// Krubot tests bootstrap — consumer context
// Paths are fully relative; PHP resolves __DIR__ natively (Win/Linux safe).
\$ds      = DIRECTORY_SEPARATOR;
\$root    = dirname(__DIR__);          // <project-root>
\$loader  = require \$root . \$ds . 'vendor' . \$ds . 'autoload.php';
\$testsDir = \$root . \$ds . str_replace('/', \$ds, '$tests_subpath');

foreach ([
    'Krubot\\\\Tests\\\\',
    'StoryKode\\\\Krubot\\\\Tests\\\\',
    'Tests\\\\',
] as \$ns) {
    \$loader->addPsr4(\$ns, \$testsDir);
}
PHP
}

# ── XVERBOSE detail printer ────────────────────────────────────────────────
# Parses a JUnit XML file and prints per-file / per-test results + timing,
# styled like Laravel's `php artisan test` / Collision output.
print_shard_details() {
    local xml="$1"
    [ -f "$xml" ] || return 0
    php -r '
    $xml = @simplexml_load_file($argv[1]);
    if (!$xml) { echo "    \033[2m(no junit xml)\033[0m\n"; exit; }

    $groups = [];
    $tcs = $xml->xpath("//testcase") ?: [];
    foreach ($tcs as $tc) {
        $cls  = (string)($tc["class"] ?? "Unknown");
        $file = (string)($tc["file"]  ?? "");
        $name = (string)($tc["name"]  ?? "");
        $time = (float)($tc["time"]   ?? 0);

        $status = "PASS";
        $reason = "";
        if (isset($tc->failure)) {
            $status = "FAIL";
            $reason = trim((string)$tc->failure);
        } elseif (isset($tc->error)) {
            $status = "ERROR";
            $reason = trim((string)$tc->error);
        } elseif (isset($tc->skipped)) {
            $status = "SKIP";
        }

        if (!isset($groups[$cls])) {
            $groups[$cls] = ["file" => $file, "tests" => []];
        }
        $groups[$cls]["tests"][] = [
            "name"   => $name,
            "time"   => $time,
            "status" => $status,
            "reason" => $reason,
        ];
    }

    foreach ($groups as $cls => $g) {
        $rel = $g["file"] ?: $cls;
        foreach (["/vendor/", "\\vendor\\"] as $needle) {
            $p = strpos($rel, $needle);
            if ($p !== false) { $rel = substr($rel, $p + 1); break; }
        }

        printf("    \033[1m%s\033[0m\n", $rel);
        $sum = 0.0;
        $pass = $fail = $err = $skip = 0;
        foreach ($g["tests"] as $t) {
            $sum += $t["time"];
            if     ($t["status"] === "PASS")  { $icon = "\033[32m✓\033[0m"; $color = "\033[2m"; $pass++; }
            elseif ($t["status"] === "FAIL")  { $icon = "\033[31m✗\033[0m"; $color = "\033[31m"; $fail++; }
            elseif ($t["status"] === "ERROR") { $icon = "\033[31m💥\033[0m"; $color = "\033[31m"; $err++; }
            else                              { $icon = "\033[33m⏭\033[0m"; $color = "\033[33m"; $skip++; }

            $extra = "";
            if (($t["status"] === "FAIL" || $t["status"] === "ERROR") && $t["reason"] !== "") {
                $first = explode("\n", $t["reason"])[0];
                $first = preg_replace("/\s+/", " ", trim($first));
                $extra = "  \033[2m" . substr($first, 0, 90) . "\033[0m";
            }

            printf("      %s  %s%-58s\033[0m \033[2m%.3fs\033[0m%s\n",
                $icon, $color, $t["name"], $t["time"], $extra);
        }
        $cnt = count($g["tests"]);
        $parts = [];
        if ($pass) $parts[] = "\033[32m{$pass} ✓\033[0m";
        if ($fail) $parts[] = "\033[31m{$fail} ✗\033[0m";
        if ($err)  $parts[] = "\033[31m{$err} 💥\033[0m";
        if ($skip) $parts[] = "\033[33m{$skip} ⏭\033[0m";
        printf("      \033[2m── %d test%s  %.3fs  %s\033[0m\n\n",
            $cnt, $cnt === 1 ? "" : "s", $sum, implode("  ", $parts));
    }
    ' "$xml"
}

# ── Bootstrap (before 8.5 single-run) ──────────────────────────────────────
if [ "$MODE" = "consumer" ]; then
    mkdir -p "$SHARD_DIR"
    BOOTSTRAP_FILE="$SHARD_DIR/__bootstrap.php"
    write_bootstrap "$BOOTSTRAP_FILE" "vendor/storykode/krubot/tests"
    BOOTSTRAP_ARG="--bootstrap=$BOOTSTRAP_FILE"
fi

# ── PHP 8.5 single-run ─────────────────────────────────────────────────────
if [ "$PHP_VER" = "8.5" ]; then
    echo "${BOLD}── PHP 8.5 FutureProof — full suite ──${RESET}"
    if [ "$VERBOSE" = "1" ]; then
        php -d "memory_limit=$MEMORY_LIMIT" "$PHPUNIT_BIN" \
            --configuration="$CONFIG" \
            $BOOTSTRAP_ARG \
            --log-junit "$OUT_JUNIT" \
            --no-progress 2>&1 | tee "$SHARD_DIR/php85.log"
        RC=${PIPESTATUS[0]}
    else
        php -d "memory_limit=$MEMORY_LIMIT" "$PHPUNIT_BIN" \
            --configuration="$CONFIG" \
            $BOOTSTRAP_ARG \
            --log-junit "$OUT_JUNIT" \
            --no-progress
        RC=$?
    fi
    echo ""
    if [ "$XVERBOSE" = "1" ] && [ -f "$OUT_JUNIT" ]; then
        print_shard_details "$OUT_JUNIT"
    fi
    if [ -f "$OUT_JUNIT" ]; then
        php -r '
            $x = @simplexml_load_file($argv[1]);
            $ts = ($x && $x->getName() === "testsuites") ? ($x->testsuite[0] ?? null) : $x;
            if (!$ts) exit;
            printf("  Tests=%d  Assertions=%d  Failures=%d  Errors=%d  Skipped=%d\n",
                (int)$ts["tests"], (int)$ts["assertions"],
                (int)$ts["failures"], (int)$ts["errors"], (int)$ts["skipped"]);
        ' "$OUT_JUNIT"
    fi
    exit $RC
fi

# ── PHP 8.2+ contract — 22 shards ──────────────────────────────────────────
DIRS=(
    "Materials/Conversation"
    "Materials/Middleware"
    "Materials/Nexus"
    "Zone/Attributes"
    "Zone/Enums"
    "Zone/Filters/Attributes"
    "Zone/Filters/Base"
    "Zone/Filters/Builtin/Basis"
    "Zone/Filters/Builtin/Fallible"
    "Zone/Filters/Builtin/Logic"
    "Zone/Filters/Builtin/Map"
    "Zone/Filters/Core"
    "Zone/Filters/EdgeCases"
    "Zone/Filters/MagicFilter"
    "Zone/Filters/Skills/DpTree"
    "Zone/Filters/Skills/Operations"
    "Zone/Filters/Skills/Provisioners"
    "Zone/Filters/Skills/RMagic"
    "Zone/Filters/Skills/Sources"
    "Zone/Filters/Titanium"
    "Zone/Invocation"
    "Zone/Testability"
)

rm -rf "$SHARD_DIR"
mkdir -p "$SHARD_DIR"

# recreate bootstrap after rm -rf
if [ "$MODE" = "consumer" ]; then
    BOOTSTRAP_FILE="$SHARD_DIR/__bootstrap.php"
    write_bootstrap "$BOOTSTRAP_FILE" "vendor/storykode/krubot/tests"
    BOOTSTRAP_ARG="--bootstrap=$BOOTSTRAP_FILE"
fi

FAILED=0; PASSED=0; TOTAL_FILES=0
START_ALL=$(date +%s)

for d in "${DIRS[@]}"; do
    full_dir="$TESTS_DIR/$d"
    [ -d "$full_dir" ] || { printf "  ${DIM}[SKIP]${RESET} %-45s\n" "$d"; continue; }

    FILES=()
    while IFS= read -r line; do FILES+=("$line"); done < <(
        find "$full_dir" -type f -name '*Test.php' \
            ! -path '*/EmFilterPhp85Test.php' \
            ! -path '*/FPMagicPipe85Test.php' \
            2>/dev/null | sort
    )
    [ "${#FILES[@]}" -eq 0 ] && { printf "  ${DIM}[SKIP]${RESET} %-45s (no tests)\n" "$d"; continue; }

    name=$(echo "$d" | tr '/' '_')
    TOTAL_FILES=$((TOTAL_FILES + ${#FILES[@]}))

    if [ "$VERBOSE" = "1" ] || [ "$XVERBOSE" = "1" ]; then
        printf "  ${CYAN}[RUN ]${RESET} %-45s (%2d files)\n" "$d" "${#FILES[@]}"
    else
        printf "  ${CYAN}[RUN ]${RESET} %-45s (%2d files)  " "$d" "${#FILES[@]}"
    fi

    T0=$(date +%s)
    if [ "$VERBOSE" = "1" ]; then
        # Stream phpunit output live to the terminal AND persist it to the shard log.
        # PIPESTATUS[0] preserves phpunit's real exit code across the pipe.
        php -d "memory_limit=$MEMORY_LIMIT" "$PHPUNIT_BIN" \
            --configuration="$CONFIG" \
            $BOOTSTRAP_ARG \
            --exclude-group=php85 \
            --log-junit "$SHARD_DIR/${name}.xml" \
            --no-progress \
            "${FILES[@]}" 2>&1 | tee "$SHARD_DIR/${name}.log"
        RC=${PIPESTATUS[0]}
    else
        php -d "memory_limit=$MEMORY_LIMIT" "$PHPUNIT_BIN" \
            --configuration="$CONFIG" \
            $BOOTSTRAP_ARG \
            --exclude-group=php85 \
            --log-junit "$SHARD_DIR/${name}.xml" \
            --no-progress \
            "${FILES[@]}" > "$SHARD_DIR/${name}.log" 2>&1
        RC=$?
    fi
    T1=$(date +%s)

    # XVERBOSE: print per-file / per-test detail from this shard's JUnit XML
    if [ "$XVERBOSE" = "1" ]; then
        print_shard_details "$SHARD_DIR/${name}.xml"
    fi

    if [ $RC -eq 0 ]; then
        PASSED=$((PASSED + 1))
        printf "${GREEN}✅  %2ds${RESET}\n" $((T1 - T0))
    else
        FAILED=1
        printf "${RED}❌  exit=%d  %2ds${RESET}  →  %s\n" "$RC" $((T1 - T0)) "$SHARD_DIR/${name}.log"
    fi
done

# ── Merge ───────────────────────────────────────────────────────────────────
shopt -s nullglob
PARTS=("$SHARD_DIR"/*.xml)
shopt -u nullglob

if [ "${#PARTS[@]}" -gt 0 ]; then
    php "$MERGE_SCRIPT" "$OUT_JUNIT" "${PARTS[@]}"
fi

# ── Summary ─────────────────────────────────────────────────────────────────
ELAPSED_ALL=$(($(date +%s) - START_ALL))
echo ""
if [ -f "$OUT_JUNIT" ]; then
    php -r '
        $x = @simplexml_load_file($argv[1]);
        $ts = ($x && $x->getName() === "testsuites") ? ($x->testsuite[0] ?? null) : $x;
        if (!$ts) exit;
        $t = (int)($ts["tests"] ?? 0);
        $a = (int)($ts["assertions"] ?? 0);
        $f = (int)($ts["failures"] ?? 0);
        $e = (int)($ts["errors"] ?? 0);
        $s = (int)($ts["skipped"] ?? 0);
        printf("  Tests=%d  Assertions=%d  Passed=%d  Failures=%d  Errors=%d  Skipped=%d\n",
            $t, $a, $t-$f-$e-$s, $f, $e, $s);
    ' "$OUT_JUNIT"
fi
printf "  Shards=%d  Files=%d  Time=%ds\n" "$PASSED" "$TOTAL_FILES" "$ELAPSED_ALL"
echo ""
if [ $FAILED -eq 0 ]; then
    echo "${GREEN}${BOLD}🎉 All green.${RESET}"
else
    echo "${RED}${BOLD}⚠️  Some shard(s) failed — see $SHARD_DIR/*.log${RESET}"
fi

exit $FAILED