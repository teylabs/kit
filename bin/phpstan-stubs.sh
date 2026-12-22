#!/bin/sh
# PHPStan over the PHP stubs, as a host that analyses the files the kit generated would: copies each *.php.stub to a scratch tree with the `.stub`
# dropped and analyses it at level 8 against the kit's vendor. There is no Larastan, so `config()` and the facades stay loosely typed (level 9 needs its types).
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
# The feature stubs, and the adopt files kit:scaffold --adopt writes (resources/adopt).
cd "$root/resources"
find features adopt -name '*.php.stub' | while read -r stub; do
    mkdir -p "$work/stubs/$(dirname "$stub")"
    cp "$stub" "$work/stubs/${stub%.stub}"
done
if [ -z "$(find "$work/stubs" -name '*.php' | head -n 1)" ]; then
    echo "No PHP stubs found under resources/features." >&2
    exit 1
fi
printf 'parameters:\n    level: 8\n    paths:\n        - %s/stubs\n' "$work" > "$work/phpstan.neon"
"$root/vendor/bin/phpstan" analyse -c "$work/phpstan.neon" --autoload-file="$root/vendor/autoload.php" --no-progress --memory-limit=1G
echo "PHP stubs pass PHPStan level 8."
# A host's own code against the kit's shapes (tests/fixtures/phpstan-host): a caller that reads a key PageShell::choices() no longer carries (`url`, gone
# in 0.23) must fail analysis, where it used to pass and fail only at sign-in; the caller the Upgrading notes describe (landings(), by id) must pass.
host="$root/tests/fixtures/phpstan-host"
analyse_host() {
    printf 'parameters:\n    level: 8\n    paths:\n        - %s\n' "$host/$1" > "$work/host.neon"
    "$root/vendor/bin/phpstan" analyse -c "$work/host.neon" --autoload-file="$root/vendor/autoload.php" --no-progress --memory-limit=1G --error-format=raw
}
analyse_host ChoicesLandingCaller.php
if out=$(analyse_host ChoicesUrlCaller.php 2>&1); then
    echo "PHPStan passed a host reading \$choice['url'] from PageShell::choices(); its return shape must name the keys a choice carries." >&2
    exit 1
fi
case "$out" in
    *"Offset 'url' does not exist"*) echo "PHPStan catches a host reading \$choice['url'] from PageShell::choices()." ;;
    *) echo "$out" >&2; echo "PHPStan failed the url caller for another reason." >&2; exit 1 ;;
esac
