#!/usr/bin/env bash
set -euo pipefail

usage() {
    cat <<'USAGE'
Usage: bash scripts/rector-step.sh [--with=TRACK] [--all] [--to=LEVEL] [--commit [--unsigned]] [--allow=RULES]
       bash scripts/rector-step.sh [--with=TRACK] --dry-run
       bash scripts/rector-step.sh --resign | --check-signatures
  --with     Level to raise: php (default), type-coverage, docblock-types, dead-code,
             code-quality or coding-style.
  default    Check levels in order, skipping empty ones. Apply the first with changes.
  --dry-run  Show the next step and its diff without changing the working tree.
  --all      Repeat until the track is finished, a check fails, or a rule needs review.
  --to       Stop after this level: no later level and no prepared-set switch. Use it to
             end a branch at a level that belongs in its own PR.
  --commit   Sign a local commit for each passing step, including rector.php.
  --unsigned With --commit only: defer signing until --resign. Keep these commits local.
  --allow    Comma-separated short rule names to apply even though they need review.
  --resign   Re-sign this branch's recorded local steps, then check the PR range.
  --check-signatures  Verify every commit in origin/main..HEAD. Refresh origin/main first.

The php track finishes by switching to withPhpSets(). Other tracks finish by replacing their
level call with their single-line ->withPreparedSets(...) flag, which must change no code.
A track without a level call in rector.php starts at level 0.
Diffs from rules that need extra care stop the run (exit 3) before anything is applied.
Rector runs need Sail, jq and no pending PHP changes except rector.php.
Clean levels are remembered locally, including during --dry-run. Interrupted levels retry.
Commits made by hand on top of an unsigned run join its range, so --resign covers them too.
A branch that contains another branch's unsigned run takes on its range. A branch moved back
within its run keeps the part it still holds. Re-sign from the branch holding the newest
commits: local branches inside the range move with it.
On macOS, idle system sleep is prevented during the run. The screen can lock.
Without --commit, changes accumulate in the working tree. Never pushes.
Failed checks leave the attempted step in place for inspection.
USAGE
}

fail() {
    echo "$*" >&2
    exit 1
}

mode=step
commit=false
signing=-S
with=php
to=
allow=,
args=("$@")
for ((i = 0; i < ${#args[@]}; i++)); do
    option=${args[i]}
    case "$option" in
        --help|-h) usage; exit 0 ;;
        --dry-run|--resign|--check-signatures)
            [[ $mode == step ]] || fail "Use only one of --dry-run, --all, --resign and --check-signatures."
            mode=$option ;;
        --all)
            [[ $mode == step ]] || fail "Use only one of --dry-run, --all, --resign and --check-signatures."
            mode=--all ;;
        --commit) commit=true ;;
        --unsigned) signing=--no-gpg-sign ;;
        --with=*) with=${option#*=} ;;
        --with) i=$((i + 1)); with=${args[i]:-} ;;
        --to=*) to=${option#*=} ;;
        --to) i=$((i + 1)); to=${args[i]:-} ;;
        --allow=*) allow+="${option#*=}," ;;
        --allow) i=$((i + 1)); allow+="${args[i]:-}," ;;
        *) usage >&2; exit 2 ;;
    esac
done
if [[ $signing == --no-gpg-sign ]] && ! $commit; then
    fail "--unsigned requires --commit."
fi
if $commit && [[ $mode != step && $mode != --all ]]; then
    fail "--commit cannot be combined with $mode."
fi
if [[ -n $to ]]; then
    [[ $to =~ ^(0|[1-9][0-9]*)$ ]] || fail "--to needs a level number."
    [[ $mode != --resign && $mode != --check-signatures ]] || fail "--to cannot be combined with $mode."
fi

# Short rule names from the ratchet plan that need a human decision before they change code.
case "$with" in
    php)
        method=withPhpLevel
        name=PHP
        careful=, ;;
    type-coverage)
        method=withTypeCoverageLevel
        name='type coverage'
        flag=typeDeclarations
        rules_class='Rector\Config\Level\TypeDeclarationLevel'
        careful=,NarrowObjectReturnTypeRector,ReturnUnionTypeRector,AddMethodCallBasedStrictParamTypeRector,AddParamTypeFromPropertyTypeRector,TypedPropertyFromAssignsRector, ;;
    docblock-types)
        method=withTypeCoverageDocblockLevel
        name='type docblocks'
        flag=typeDeclarationDocblocks
        rules_class='Rector\Config\Level\TypeDeclarationDocblocksLevel'
        careful=,MergePhpstanDocTagIntoNativeRector,NarrowArrayCollectionUnionReturnDocblockRector,NarrowBoolDocblockReturnTypeRector, ;;
    dead-code)
        method=withDeadCodeLevel
        name='dead code'
        flag=deadCode
        rules_class='Rector\Config\Level\DeadCodeLevel'
        careful=,RemoveUnusedPublicMethodParameterRector,RemoveUnusedConstructorParamRector,RemoveUnusedPromotedPropertyRector,RemoveUnusedPrivateMethodRector,RemoveUnusedPrivatePropertyRector,RemoveUnusedPrivateClassConstantRector,RemoveEmptyClassMethodRector,RemoveParentDelegatingClassMethodRector,RemoveUselessParamTagRector,RemoveUselessReturnTagRector,RemoveUselessVarTagRector,RemoveMixedDocblockOverruledByNativeTypeRector,NarrowWideUnionReturnTypeRector, ;;
    code-quality)
        method=withCodeQualityLevel
        name='code quality'
        flag=codeQuality
        rules_class='Rector\Config\Level\CodeQualityLevel'
        careful=,SafeDeclareStrictTypesRector,LocallyCalledStaticMethodToNonStaticRector,VarToPublicPropertyRector,InlineConstructorDefaultToPropertyRector,NewStaticToNewSelfRector,ConvertStaticToSelfRector,RemoveExtraParametersRector,ExplicitReturnNullRector, ;;
    coding-style)
        method=withCodingStyleLevel
        name='coding style'
        flag=codingStyle
        rules_class='Rector\Config\Level\CodingStyleLevel'
        careful=,StrictArraySearchRector,StrictInArrayRector,CatchExceptionNameMatchingTypeRector, ;;
    *) fail "Unknown --with track: $with. Use php, type-coverage, docblock-types, dead-code, code-quality or coding-style." ;;
esac

cd "$(dirname "$0")/.."
if [[ $OSTYPE == darwin* ]]; then
    /usr/bin/caffeinate -i -w "$$" &
fi

verify_range() {
    local range=$1 commits revision failed=false
    commits=$(git rev-list --reverse "$range")
    for revision in $commits; do
        if ! git "${verify_options[@]}" verify-commit "$revision" >/dev/null 2>&1; then
            git log -1 --format='Missing or unverifiable signature: %h %s' "$revision" >&2
            failed=true
        fi
    done
    if $failed; then fail "Resolve signatures before opening or updating a PR."; fi
    echo "Signature check passed: $range"
}

records=$(git rev-parse --git-path rector-step-unsigned)
if $commit || [[ $mode == --resign ]]; then
    branch=$(git branch --show-current)
    [[ -n "$branch" && "$branch" != main ]] || fail "Use a feature branch for commits."
    head=$(git rev-parse HEAD)
    record="$records/$branch"
    base=$head
    if [[ ! -f $record && ( $signing == --no-gpg-sign || $mode == --resign ) ]]; then
        # A branch containing another branch's unsigned run inherits its range, so one --resign covers both.
        while IFS= read -r -d '' other; do
            read -r other_base other_tip < "$other"
            if git merge-base --is-ancestor "$other_tip" HEAD 2>/dev/null &&
                git merge-base --is-ancestor "$other_base" "$other_tip" 2>/dev/null; then
                mkdir -p "$(dirname "$record")"
                printf '%s %s\n' "$other_base" "$other_tip" > "$record"
                echo "Including the unsigned run recorded for ${other#"$records/"}."
                break
            fi
        done < <(find "$records" -type f ! -name '*.tmp' -print0 2>/dev/null)
    fi
    if [[ -f $record ]]; then
        read -r base tip < "$record"
        if [[ $tip == "$head" ]]; then
            :
        elif git merge-base --is-ancestor "$tip" HEAD && git merge-base --is-ancestor "$base" "$tip"; then
            # Commits added on top stay inside the range that --resign rewrites.
            echo "Extending the unsigned range to HEAD: $(git rev-list --count "$tip..HEAD") commit(s) added since the run."
            printf '%s %s\n' "$base" "$head" > "$record.tmp"
            mv "$record.tmp" "$record"
        elif git merge-base --is-ancestor HEAD "$tip" && git merge-base --is-ancestor "$base" HEAD; then
            # Re-signing only this branch would leave the dropped commits unsigned on the branch that holds them.
            holders=$(git for-each-ref --contains="$tip" --format='%(refname:short)' refs/heads/ | paste -sd, -)
            [[ -z $holders ]] ||
                fail "Part of the unsigned run ($base..$tip) is on $holders. Run --resign there; it moves $branch too."
            echo "Trimming the unsigned range to HEAD: $(git rev-list --count "HEAD..$tip") commit(s) dropped since the run."
            if [[ $base == "$head" ]]; then
                rm -f "$record"
            else
                printf '%s %s\n' "$base" "$head" > "$record.tmp"
                mv "$record.tmp" "$record"
            fi
        else
            fail "History changed since the unsigned run ($base..$tip). Review it, then delete $record."
        fi
    fi
    if [[ -f $record ]]; then
        if [[ $mode != --resign && $signing == -S ]]; then
            fail "Run bash scripts/rector-step.sh --resign before adding signed commits."
        fi
    else
        base=$head
    fi
    if [[ ! -f $record && $mode == --resign ]]; then
        fail "No temporary commits recorded for $branch."
    fi
fi

if [[ $mode == --resign || $mode == --check-signatures ]]; then
    git merge-base origin/main HEAD >/dev/null || fail "Fetch origin/main before checking this branch."
    verify_options=(-c log.showSignature=false)
    # Without an allowed-signers file, trust only the configured public SSH key for this check.
    if [[ $(git config --get gpg.format) == ssh ]] && ! git config --get gpg.ssh.allowedSignersFile >/dev/null; then
        key=$(git config --get user.signingkey)
        key=${key#key::}
        [[ $key == ssh-* ]] || fail "Configure gpg.ssh.allowedSignersFile to verify SSH signatures."
        signers=$(mktemp)
        trap 'rm -f "$signers"' EXIT
        printf 'rector-step %s\n' "$key" > "$signers"
        verify_options+=(-c "gpg.ssh.allowedSignersFile=$signers")
    fi
    if [[ $mode == --resign ]]; then
        git diff --quiet HEAD -- || fail "Commit or set aside tracked changes before re-signing."
        git merge-base --is-ancestor "$base" HEAD || fail "Recorded base is not an ancestor of HEAD."
        [[ -z $(git rev-list --merges "$base..HEAD") ]] || fail "Refusing to rewrite merges."
        first=$(git rev-list --reverse "$base..HEAD" | awk 'NR == 1 {print}')
        [[ -n $first ]] || fail "The recorded range is empty."
        published=$(git for-each-ref --contains="$first" --format='%(refname:short)' refs/remotes/)
        [[ -z $published ]] || fail "Refusing to rewrite commits already on $published."
        # Stacked local branches inside the range move with the rewrite.
        stacked=$(git for-each-ref --contains="$first" --merged=HEAD --format='%(refname:short)' refs/heads/ |
            grep -vxF "$branch" || true)
        echo "Re-signing local commits $base..$head on $branch"
        if [[ -n $stacked ]]; then echo "Also moving: $stacked"; fi
        git rebase --force-rebase --update-refs --no-autostash --no-autosquash --gpg-sign "$base" ||
            fail "Re-signing failed. If a rebase is in progress, run git rebase --abort before retrying."
        git diff --quiet "$head" HEAD -- || fail "Tree changed during re-signing. Original tip: $head"
        verify_range "$base..HEAD"
        rm -f "$record"
        while IFS= read -r other; do
            if [[ -n $other ]]; then rm -f "$records/$other"; fi
        done <<< "$stacked"
    fi
    verify_range origin/main..HEAD
    exit 0
fi

command -v jq >/dev/null || fail "jq is required."
[[ -f rector.php && ! -L rector.php ]] || fail "Expected a regular rector.php."

pending_php() {
    git status --porcelain --untracked-files=all -- '*.php' ':!rector.php'
}

check_tree() {
    local pending
    pending=$(pending_php)
    [[ -z "$pending" ]] || fail "Commit or set aside other PHP changes first:
$pending"
}

level_pattern="^[[:space:]]*->$method\\(([0-9]+)\\)[[:space:]]*\$"

if [[ "$mode" != --dry-run ]]; then
    check_tree
fi
if $commit; then
    git diff --quiet -I "^[[:space:]]*->${method}[(][0-9][0-9]*[)][[:space:]]*\$" HEAD -- rector.php ||
        fail "Review and commit unrelated rector.php changes first."
    if [[ $signing == --no-gpg-sign ]]; then
        mkdir -p "$(dirname "$record")"
        echo "Temporary unsigned commits after $base. Run bash scripts/rector-step.sh --resign before sharing."
    fi
fi

run() {
    if [[ ${LARAVEL_SAIL:-} == 1 ]]; then
        case "$1" in
            php) "$@" ;;
            artisan) php "$@" ;;
            bin) "vendor/bin/$2" "${@:3}" ;;
        esac
    else
        vendor/bin/sail "$@"
    fi
}

current=$(sed -En "s/$level_pattern/\\1/p" rector.php)
if [[ $with == php ]] && grep -Eq '^[[:space:]]*->withPhpSets\(' rector.php; then
    [[ -z "$current" ]] || fail "Use only one of withPhpLevel() and withPhpSets()."
    echo "rector.php already uses withPhpSets()."
    exit 0
fi
if [[ $with != php ]] && grep -Eq "^[[:space:]]*->withPreparedSets\\(.*[(, ]$flag: true" rector.php; then
    [[ -z "$current" ]] || fail "Use only one of $method() and withPreparedSets($flag: true)."
    echo "rector.php already uses withPreparedSets($flag: true)."
    exit 0
fi
if [[ $with != php && -z "$current" ]] && ! grep -Eq "^[[:space:]]*->$method\\(" rector.php; then
    current=-1
fi
[[ "$current" =~ ^(-1|0|[1-9][0-9]*)$ ]] || fail "Expected one active ->$method(N) line in rector.php."

# Levels are zero-based and inclusive, matching RectorConfigBuilder.
if [[ $with == php ]]; then
    last=$(run php -r '
        require "vendor/autoload.php";
        echo array_key_last((new Rector\Bridge\SetRectorsResolver)
            ->resolveFromFilePathIncludingConfiguration(Rector\Set\ValueObject\SetList::PHP_VERSION_BASED_SET));
    ' </dev/null)
else
    last=$(run php -r "require 'vendor/autoload.php'; echo count($rules_class::RULES) - 1;" </dev/null)
fi
[[ "$last" =~ ^[0-9]+$ ]] || fail "Could not determine the last installed $name level."
[[ -z $to ]] || (( to <= last )) || fail "--to must be a $name level from 0 to $last."

# Keep the probe beside rector.php so its __DIR__ paths still resolve in Sail.
tmp=$(mktemp -d .rector-step.XXXXXXXX)
probe="$tmp.php"
trap 'rm -f "$probe" "$tmp/base" "$tmp/result" "$tmp/applied"; rmdir "$tmp"' EXIT
cp -p rector.php "$tmp/base"
# A cached clean file at one level can hide changes from the next rule.
rector=(bin rector process --clear-cache --no-progress-bar --memory-limit=1G --no-ansi)

set_order=
switch_subject=
prepare() {
    if [[ $with == php ]]; then
        local call="$method($1)"
        if [[ $1 == sets ]]; then
            call='withPhpSets()'
        fi
        sed -E "/$level_pattern/s/$method\\([0-9]+\\)/$call/" "$tmp/base" > "$probe"
        return
    fi
    if [[ $1 == sets && -z $set_order ]]; then
        # SortCallLikeNamedArgsRector expects named arguments in declaration order.
        set_order=$(run php -r '
            require "vendor/autoload.php";
            foreach ((new ReflectionMethod(Rector\Configuration\RectorConfigBuilder::class, "withPreparedSets"))->getParameters() as $parameter) {
                echo $parameter->getName(), " ";
            }
        ' </dev/null)
        [[ " $set_order " == *" $flag "* ]] || fail "withPreparedSets() has no $flag flag."
    fi
    awk -v method="$method" -v level="$1" -v flag="$flag" -v order="$set_order" '
        function indent_of(text) { match(text, /^[[:space:]]*/); return substr(text, 1, RLENGTH) }
        BEGIN {
            level_re = "^[[:space:]]*->" method "\\([0-9]+\\)[[:space:]]*$"
            any_level_re = "^[[:space:]]*->with[A-Za-z]+Level\\([0-9]+\\)[[:space:]]*$"
            sets_re = "^[[:space:]]*->withPreparedSets\\("
        }
        { lines[NR] = $0 }
        $0 ~ level_re { found = NR }
        $0 ~ any_level_re { last_level = NR }
        $0 ~ sets_re { if (sets) { duplicate = 1 } sets = NR }
        /^[[:space:]]*->withRules\(/ && !rules { rules = NR }
        END {
            if (duplicate) { exit 4 }
            if (level != "sets") {
                if (found) { lines[found] = indent_of(lines[found]) "->" method "(" level ")" }
                else if (last_level) { insert_after = last_level; insert = indent_of(lines[last_level]) "->" method "(" level ")" }
                else if (rules) { insert_after = rules - 1; insert = indent_of(lines[rules]) "->" method "(" level ")" }
                else { exit 4 }
            } else {
                if (!found) { exit 4 }
                enabled[flag] = 1
                if (sets) {
                    text = lines[sets]
                    if (text !~ /^[[:space:]]*->withPreparedSets\([^()]*\)[[:space:]]*$/) { exit 4 }
                    inner = text
                    sub(/^[[:space:]]*->withPreparedSets\(/, "", inner)
                    sub(/\)[[:space:]]*$/, "", inner)
                    count = split(inner, parts, ",")
                    for (i = 1; i <= count; i++) {
                        part = parts[i]
                        gsub(/[[:space:]]/, "", part)
                        if (part == "") { continue }
                        if (part !~ /^[A-Za-z]+:true$/) { exit 4 }
                        sub(/:true$/, "", part)
                        enabled[part] = 1
                    }
                }
                listed = ""
                total = split(order, names, " ")
                for (i = 1; i <= total; i++) {
                    if (names[i] in enabled) {
                        listed = listed (listed == "" ? "" : ", ") names[i] ": true"
                        delete enabled[names[i]]
                    }
                }
                for (unknown in enabled) { exit 4 }
                call = "->withPreparedSets(" listed ")"
                if (sets) { lines[sets] = indent_of(lines[sets]) call; skip = found }
                else { lines[found] = indent_of(lines[found]) call }
            }
            for (i = 1; i <= NR; i++) {
                if (i != skip) { print lines[i] }
                if (i == insert_after) { print insert }
            }
            if (insert_after == 0 && insert != "") { exit 4 }
        }
    ' "$tmp/base" > "$probe" || fail "Could not rewrite rector.php for $name $1. Keep ->$method(N) and ->withPreparedSets(...) on single lines."
}

preview() {
    local status=0
    echo "Checking $1..."
    prepare "$1"
    run "${rector[@]}" --config="$probe" --dry-run --output-format=json </dev/null > "$tmp/result" || status=$?
    # Only exit 2 with actual changes is a successful non-zero dry run.
    if ! changed=$(jq -se --argjson status "$status" '
        select(length == 1) | .[0].totals | select(.errors == 0)
        | .changed_files | numbers
        | select(($status == 0 and . == 0) or ($status == 2 and . > 0))
    ' "$tmp/result"); then
        cat "$tmp/result" >&2
        fail "Rector dry run failed or returned unexpected output (exit $status)."
    fi
}

apply_step() {
    if ! run "${rector[@]}" --output-format=json </dev/null > "$tmp/applied"; then
        cat "$tmp/applied" >&2
        fail "Rector failed. Inspect the working tree."
    fi
    # Use the write run, not the discovery run, for commit metadata.
    if ! jq -se --arg target "$target" '
        length == 1 and (.[0] | .totals.errors == 0 and
            ($target == "sets" or .totals.changed_files > 0) and
            .totals.changed_files == (.changed_files // [] | length) and
            (all(.changed_files[]?; endswith(".php") and (test("[\r\n]") | not))) and
            (.totals.changed_files == 0 or ([.file_diffs[]?.applied_rectors[]?] | length > 0)))
    ' "$tmp/applied" >/dev/null; then
        cat "$tmp/applied" >&2
        fail "Unexpected Rector report. Inspect the working tree."
    fi
    paths=(rector.php)
    while IFS= read -r path; do
        paths+=("$path")
    done < <(jq -r '.changed_files[]?' "$tmp/applied")

    subject=$(jq -r --arg switch "$switch_subject" '
        [.file_diffs[]?.applied_rectors[]?] | unique | map(split("\\") | last)
        | if length == 0 then $switch
          elif length == 1 then "(chore) Apply \(.[0])"
          elif length == 2 then "(chore) Apply \(.[0]) and \(.[1])"
          else "(chore) Apply \(.[0]) and \(length - 1) more Rector rules"
          end
    ' "$tmp/applied")
    body=$(jq -r --arg label "$label" '
        "Rector \($label)", "", ([.file_diffs[]?.applied_rectors[]?] | unique[] | "- \(.)")
    ' "$tmp/applied")
}

step_diff() {
    git --literal-pathspecs diff --binary HEAD -- "${paths[@]}" | git hash-object --stdin
}

commit_step() {
    [[ $(git branch --show-current) == "$branch" && $(git rev-parse HEAD) == "$head" ]] ||
        fail "Branch or HEAD changed during the step. Stopping before commit."
    [[ $(step_diff) == "$tested_diff" ]] || fail "Files changed during checks. Review before committing."
    # --only takes just these tracked files from the working tree, ignoring other staged changes.
    git --literal-pathspecs commit --only "$signing" -m "$subject" -m "$body" -- "${paths[@]}"
    head=$(git rev-parse HEAD)
    if [[ $signing == --no-gpg-sign ]]; then
        printf '%s %s\n' "$base" "$head" > "$record.tmp"
        mv "$record.tmp" "$record"
        echo "Unsigned $base..$head. Before sharing: bash scripts/rector-step.sh --resign"
    fi
}

# Record cleared empty levels in rector.php so they ride along without a code change.
raise_to() {
    local level=$1
    if (( level <= current )) || [[ $mode == --dry-run ]]; then return; fi
    rm -f "$probe"
    check_tree
    cmp -s rector.php "$tmp/base" || fail "rector.php changed during discovery. Stopping."
    prepare "$level"
    mv "$probe" rector.php
    if ! $commit; then
        echo "Raised $name level to $level (no code changes)."
        return
    fi
    paths=(rector.php)
    subject="(chore) Raise Rector $name level to $level"
    body="Levels $((current + 1))-$level propose no changes."
    tested_diff=$(step_diff)
    commit_step
    current=$level
    cp -p rector.php "$tmp/base"
    key=$(scan_key)
    save_progress "$level"
}

# A re-sign changes commit IDs but not the tree. Never reuse a scan for different inputs.
scan_key() {
    local pending
    pending=$(pending_php)
    if [[ -n $pending ]]; then return; fi
    {
        echo "$with"
        git branch --show-current
        git rev-parse 'HEAD^{tree}'
        git hash-object rector.php
        git diff --binary HEAD -- composer.json composer.lock phpstan.neon
        echo "$last"
    } | git hash-object --stdin
}

save_progress() {
    if [[ -z $key || $key != "$(scan_key)" ]]; then return; fi
    printf '%s %s\n' "$key" "$1" > "$progress.tmp"
    mv "$progress.tmp" "$progress"
}

if [[ $with == php ]]; then
    progress=$(git rev-parse --git-path rector-step-progress)
else
    progress=$(git rev-parse --git-path "rector-step-progress-$with")
fi
key=$(scan_key)
start=$(( current < 0 ? 0 : current ))
if [[ -n $key && -f $progress ]] && read -r saved_key cleared < "$progress" &&
    [[ $saved_key == "$key" && $cleared =~ ^(0|[1-9][0-9]*)$ ]] &&
    (( cleared >= current && cleared <= last )); then
    start=$((cleared + 1))
    echo "Resuming after $name level $cleared."
fi
echo "Configured $name level: $current (last installed level: $last)."
for ((level = start; ; level++)); do
    if [[ -n $to ]] && (( level > to )); then
        raise_to "$to"
        echo "Stopped after $name level $to (--to)."
        break
    fi
    if (( level <= last )); then
        target=$level
        label="$name level $level"
        preview "$target"
        if (( changed == 0 )); then
            rm -f "$probe"
            save_progress "$level"
            continue
        fi
    elif [[ $with == php ]]; then
        target=sets
        label='withPhpSets()'
        switch_subject='(chore) Switch Rector to withPhpSets()'
        preview sets
    else
        target=sets
        label="withPreparedSets($flag: true)"
        switch_subject="(chore) Switch Rector $name to withPreparedSets()"
        preview sets
        if (( changed > 0 )); then
            jq -r '.file_diffs[]?.applied_rectors[]?' "$tmp/result" | sort -u >&2
            fail "The $flag prepared set proposes changes that $name level $last did not. Investigate before switching."
        fi
    fi

    echo "Next: $label"
    jq -r '"Changed files: \(.totals.changed_files)", ([.file_diffs[]?.applied_rectors[]?] | unique[] | " - \(.)")' "$tmp/result"
    review=$(jq -r --arg careful "$careful" --arg allow "$allow" '
        [.file_diffs[]?.applied_rectors[]? | split("\\") | last] | unique[]
        | select(("," + . + ",") as $rule | ($careful | contains($rule)) and ($allow | contains($rule) | not))
    ' "$tmp/result")
    if [[ "$mode" == --dry-run ]]; then
        jq -r '.file_diffs[]? | .file, .diff' "$tmp/result"
        exit 0
    fi
    if [[ -n $review ]]; then
        raise_to $((level - 1))
        echo "Stopped before $label: needs review ($(paste -sd, - <<< "$review"))."
        echo "Inspect with --dry-run. To apply after review, rerun with --allow=$(paste -sd, - <<< "$review")."
        exit 3
    fi

    rm -f "$probe"
    if $commit; then check_tree; fi
    cmp -s rector.php "$tmp/base" || fail "rector.php changed during discovery. Stopping."
    if [[ "$target" != "$current" ]]; then
        prepare "$target"
        mv "$probe" rector.php
    fi
    apply_step
    run bin pint --dirty --format agent
    if $commit; then tested_diff=$(step_diff); fi
    run "${rector[@]}" --dry-run
    run bin phpstan analyse --no-progress --memory-limit=1G
    run artisan test --compact </dev/null
    if $commit; then
        commit_step
        if [[ $target != sets ]]; then
            key=$(scan_key)
            save_progress "$target"
        fi
    else
        printf 'Checks passed. Suggested commit:\n%s\n\n%s\n' "$subject" "$body"
    fi

    if [[ $target == sets ]]; then
        rm -f "$progress"
        break
    fi
    if [[ "$mode" != --all ]]; then break; fi
    current=$target
    cp -p rector.php "$tmp/base"
done
