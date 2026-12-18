#!/usr/bin/env bash
# Sends a plug-forms form like a browser would, for local testing.
#
# usage: dev/submit.sh <page-url> <form> [json|plain] [curl -F fields…]
#
#   dev/submit.sh http://localhost:8000/contact contact json -F email=test@example.com -F message=Hi -F policy=on
#   dev/submit.sh http://localhost:8000/contact contact plain -F email=nope
#
# - loads the page (keeping the session cookie), reads the hidden fields of #form-<form>
# - waits PLUG_FORMS_WAIT seconds (default 3, the minimum fill time)
# - posts to the form's action; `json` sends Accept: application/json like the JS module
# Prints the status code, the redirect target (plain) and the response body.
set -euo pipefail

page=${1:?page url}; form=${2:?form name}; mode=${3:-json}; shift $(( $# >= 3 ? 3 : $# ))
jar=$(mktemp); html=$(mktemp); body=$(mktemp)
trap 'rm -f "$jar" "$html" "$body"' EXIT

curl -s -c "$jar" -b "$jar" "$page" -o "$html"

# the <form id="form-<name>"> … </form> block
block=$(awk -v id="id=\"form-$form\"" 'index($0, "<form") && index($0, id) {p=1} p {print} p && /<\/form>/ {exit}' "$html")
[ -n "$block" ] || { echo "form #form-$form not found on $page" >&2; exit 1; }

field() { printf '%s' "$block" | grep -o "name=\"$1\" value=\"[^\"]*\"" | head -1 | sed 's/.*value="//;s/"$//'; }
action=$(printf '%s' "$block" | grep -o 'action="[^"]*"' | head -1 | sed 's/action="//;s/"$//')

sleep "${PLUG_FORMS_WAIT:-3}"

headers=()
[ "$mode" = json ] && headers=(-H "Accept: application/json")

curl -s -c "$jar" -b "$jar" ${headers[@]+"${headers[@]}"} -o "$body" -w "%{http_code} %{redirect_url}\n" \
	-F "csrf_token=$(field csrf_token)" \
	-F "_t=$(field _t)" \
	-F "_page=$(field _page)" \
	"$@" "$action"
cat "$body"; echo
