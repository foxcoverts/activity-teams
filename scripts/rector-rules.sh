#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'USAGE'
Usage: bash scripts/rector-rules.sh --set=SET [--dry-run | --commit [--unsigned]] [--allow=RULES]
  --set       Composer-based set to enable: twig, doctrine, phpunit, symfony, laravel, drupal or pest.
  --dry-run   List the rules the set would apply, with their diffs. Changes nothing.
  --commit    Sign a local commit for each rule, then one adding the set to rector.php.
  --unsigned  With --commit only: defer signing. Re-sign with bash scripts/rector-step.sh --resign.
  --allow     Comma-separated short rule names to apply even though they need review.

Finds the rules the set applies with one dry run, then applies them one at a time with --only.
After each rule, a normal pass of rector.php lets the other configured rules finish its output.
Each rule runs Pint, Rector dry runs, PHPStan and the full suite before its commit. A final
commit adds the set to ->withComposerBased(...) in rector.php once it proposes no more changes.
Stops on the first failure and leaves the tree for inspection; rerun after fixing to continue
with the remaining rules. Never pushes.
USAGE
}

fail() {
    echo "$*" >&2
    exit 1
}

set_name=
mode=apply
commit=false
signing=-S
allow=,
for option in "$@"; do
    case "$option" in
        --help|-h) usage; exit 0 ;;
        --set=*) set_name=${option#*=} ;;
        --dry-run) mode=--dry-run ;;
        --commit) commit=true ;;
        --unsigned) signing=--no-gpg-sign ;;
        --allow=*) allow+="${option#*=}," ;;
        *) usage >&2; exit 2 ;;
    esac
done
# Declaration order of withComposerBased(), which SortCallLikeNamedArgsRector expects.
order=(twig doctrine phpunit symfony laravel drupal pest)
[[ " ${order[*]} " == *" $set_name "* ]] || fail "Use --set with one of: ${order[*]}."
[[ $signing == -S ]] || $commit || fail "--unsigned requires --commit."
[[ $mode == apply ]] || ! $commit || fail "--commit cannot be combined with --dry-run."

# Short rule names that can change behaviour, not just names or formatting.
careful=,RenameMethodRector,AssertSeeToAssertSeeHtmlRector,DispatchNonShouldQueueToDispatchSyncRector,ChangeQueryWhereDateValueWithCarbonRector,

cd "$(dirname "$0")/.."
command -v jq >/dev/null || fail "jq is required."
if [[ $OSTYPE == darwin* ]]; then
    /usr/bin/caffeinate -i -w "$$" &
fi

run() {
    if [[ ${LARAVEL_SAIL:-} == 1 ]]; then
        case "$1" in
            bin) "vendor/bin/$2" "${@:3}" ;;
            artisan) php "$@" ;;
        esac
    else
        vendor/bin/sail "$@"
    fi
}

pending=$(git status --porcelain --untracked-files=all -- '*.php' ':!rector.php')
[[ -z $pending ]] || fail "Commit or set aside other PHP changes first:
$pending"

if $commit; then
    branch=$(git branch --show-current)
    [[ -n $branch && $branch != main ]] || fail "Use a feature branch for commits."
    head=$(git rev-parse HEAD)
    record="$(git rev-parse --git-path rector-step-unsigned)/$branch"
    base=$head
    if [[ -f $record ]]; then
        read -r base tip < "$record"
        [[ $tip == "$head" ]] || fail "HEAD moved since the unsigned run. Run bash scripts/rector-step.sh --resign first."
        [[ $signing == --no-gpg-sign ]] || fail "Run bash scripts/rector-step.sh --resign before adding signed commits."
    fi
fi

# Keep the probe beside rector.php so its __DIR__ paths still resolve in Sail.
probe=$(mktemp .rector-rules.XXXXXXXX)
mv "$probe" "$probe.php"
probe="$probe.php"
trap 'rm -f "$probe" "$probe.json"' EXIT

existing=$(grep -Ec '^[[:space:]]*->withComposerBased\(' rector.php || true)
(( existing <= 1 )) || fail "Keep a single ->withComposerBased(...) line in rector.php."
if grep -Eq '^[[:space:]]*->withComposerBased\(\)' rector.php; then
    cp rector.php "$probe"
else
    flags=" $set_name "
    if (( existing == 1 )); then
        for part in $(sed -En 's/^[[:space:]]*->withComposerBased\((.*)\)[[:space:]]*$/\1/p' rector.php | tr -d ' ' | tr ',' ' '); do
            [[ $part =~ ^[a-zA-Z]+:true$ ]] || fail "Expected only name: true flags in ->withComposerBased(...)."
            flags+="${part%:true} "
        done
    fi
    list=
    for name in "${order[@]}"; do
        if [[ $flags == *" $name "* ]]; then list+="${list:+, }$name: true"; fi
    done
    awk -v call="    ->withComposerBased($list)" -v existing="$existing" '
        /^[[:space:]]*->withComposerBased\(/ { print call; done = 1; next }
        { print }
        /^[[:space:]]*->withPhpSets\(/ && !existing { print call; done = 1 }
        END { if (!done) exit 4 }
    ' rector.php > "$probe" || fail "Could not add the set to rector.php. Keep ->withPhpSets() on one line."
fi

rector=(bin rector process --clear-cache --no-progress-bar --memory-limit=1G --no-ansi)

dry_run() {
    local status=0
    run "${rector[@]}" "$@" --dry-run --output-format=json </dev/null > "$probe.json" || status=$?
    jq -se --argjson status "$status" '
        length == 1 and (.[0].totals | .errors == 0 and
            (($status == 0 and .changed_files == 0) or ($status == 2 and .changed_files > 0)))
    ' "$probe.json" >/dev/null || { cat "$probe.json" >&2; fail "Rector dry run failed (exit $status)."; }
}

settled() {
    dry_run "$@"
    jq -e '.totals.changed_files == 0' "$probe.json" >/dev/null ||
        { jq -r '.file_diffs[] | .file, .diff' "$probe.json" >&2; fail "Rector still proposes changes ($*). Inspect the working tree."; }
}

echo "Checking the $set_name composer-based set..."
dry_run --config="$probe"
rules=$(jq -r '[.file_diffs[]?.applied_rectors[]?] | unique[]' "$probe.json")
if [[ -z $rules ]]; then
    echo "The $set_name set proposes no changes."
    if [[ $mode == --dry-run ]] || cmp -s "$probe" rector.php; then exit 0; fi
else
    echo "Rules with changes:"
    sed 's/^/ - /' <<< "$rules"
fi
if [[ $mode == --dry-run ]]; then
    jq -r '.file_diffs[] | .file, .diff' "$probe.json"
    exit 0
fi
review=$(while IFS= read -r rule; do
    short=${rule##*\\}
    if [[ $careful == *",$short,"* && $allow != *",$short,"* ]]; then echo "$short"; fi
done <<< "$rules")
if [[ -n $review ]]; then
    echo "Stopped: needs review ($(paste -sd, - <<< "$review"))."
    echo "Inspect with --dry-run. To apply after review, rerun with --allow=$(paste -sd, - <<< "$review")."
    exit 3
fi

apply() {
    run "${rector[@]}" "$@" --output-format=json </dev/null > "$probe.json" ||
        { cat "$probe.json" >&2; fail "Rector failed. Inspect the working tree."; }
    jq -e '.totals.errors == 0' "$probe.json" >/dev/null ||
        { cat "$probe.json" >&2; fail "Rector reported errors. Inspect the working tree."; }
    jq -r '.changed_files[]?' "$probe.json"
}

commit_paths() {
    if ! $commit; then return; fi
    git --literal-pathspecs commit --only "$signing" -m "$1" -m "$2" -- "${@:3}"
    head=$(git rev-parse HEAD)
    if [[ $signing == --no-gpg-sign ]]; then
        mkdir -p "$(dirname "$record")"
        printf '%s %s\n' "$base" "$head" > "$record"
        echo "Unsigned $base..$head. Before sharing: bash scripts/rector-step.sh --resign"
    fi
}

# rector.php gains the set only at the end, so the second pass below runs every other configured
# rule over each rule's output without pulling in the rest of the set. The rules come in on fd 3
# because Sail's docker exec reads stdin.
while IFS= read -r rule <&3; do
    [[ -n $rule ]] || continue
    short=${rule##*\\}
    echo "Applying $short..."
    paths=()
    while IFS= read -r path; do paths+=("$path"); done < <(apply --config="$probe" --only="$rule")
    if (( ${#paths[@]} == 0 )); then
        echo "$short changed nothing after earlier rules. Skipping."
        continue
    fi
    while IFS= read -r path; do
        if [[ " ${paths[*]} " != *" $path "* ]]; then paths+=("$path"); fi
    done < <(apply)
    run bin pint --dirty --format agent
    settled --config="$probe" --only="$rule"
    settled
    run bin phpstan analyse --no-progress --memory-limit=1G
    run artisan test --compact </dev/null
    commit_paths "(chore) Apply $short" "Rector composer-based set: $set_name

- $rule" "${paths[@]}"
done 3<<< "$rules"

echo "Enabling the $set_name set in rector.php..."
settled --config="$probe"
cp "$probe" rector.php
commit_paths "(chore) Enable Rector's $set_name composer-based set" \
    "All of its rules are applied in the commits before this one." rector.php
echo "Applied the $set_name composer-based set."
