#!/usr/bin/env bash
# Read-only count of visits to infodot.co.za from the raw web-server logs that already exist on the shared cPanel host.
#
#   site-visits-host.sh [--since YYYY-MM-DD]
#
# It runs ON the host (piped over SSH by .github/workflows/site-visits.yml) and writes nothing there. It prints COUNTS only:
# per day, per public page group, per arriving site. Never an address, a user agent, a query string or a signed-in page's path.
# The same browser on the same day is one visitor; that comparison happens in memory and ends with the script.
#   visitors   a browser-like client, not a known robot, that opened at least one page
#   confirmed  the same, and it also loaded the page's own style or script file that day, which simple robots do not do.
#              A returning visitor whose browser kept those files is missed, so the true number lies between the two.
# The owner's and the team's own visits are in the numbers: the logs cannot tell them apart.
set -u -o pipefail

SINCE=""
while [ $# -gt 0 ]; do
  case "$1" in
    --since) SINCE="${2:-}"; shift 2 ;;
    *) echo "usage: $0 [--since YYYY-MM-DD]" >&2; exit 2 ;;
  esac
done
if [ -n "$SINCE" ]; then printf '%s\n' "$SINCE" | grep -Eq '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' || { echo "--since must look like 2027-01-01" >&2; exit 2; }; fi

files=()
for d in "$HOME/access-logs" "$HOME/logs"; do
  [ -d "$d" ] || continue
  for f in "$d"/*; do
    [ -f "$f" ] || continue
    printf '%s\n' "$(basename "$f")" | grep -Eq '^(www\.)?infodot\.co\.za([-_]ssl(_log)?)?(-[A-Z][a-z]{2}-[0-9]{4})?(\.gz)?$' && files+=("$f")
  done
done
if [ "${#files[@]}" -eq 0 ]; then echo "no access log found for infodot.co.za"; exit 0; fi

for f in "${files[@]}"; do
  case "$f" in *.gz) gzip -dc -- "$f" ;; *) cat -- "$f" ;; esac 2>/dev/null
done | sort -u | awk -v since="$SINCE" -v nfiles="${#files[@]}" '
  function host_of(u) { u = tolower(u); sub(/^[a-z]+:\/\//, "", u); sub(/[\/?#:].*/, "", u); return u }
  function source_of(ref, q,   h) {
    if (match(tolower(q), /(^|[?&])utm_source=[a-z0-9_-]+/)) { h = tolower(substr(q, RSTART, RLENGTH)); sub(/.*utm_source=/, "", h); return named(h) " (our link)" }
    h = host_of(ref)
    if (h == "" || h == "-") return "not known (typed, app or saved link)"
    if (h ~ /(^|\.)infodot\.co\.za$/) return ""
    return named(h)
  }
  function named(h) {
    if (h ~ /facebook|^fb$|fb\.me/) return "Facebook"
    if (h ~ /instagram|^ig$/) return "Instagram"
    if (h ~ /linkedin|lnkd/) return "LinkedIn"
    if (h ~ /tiktok/) return "TikTok"
    if (h ~ /youtube|youtu\.be/) return "YouTube"
    if (h ~ /twitter|^t\.co$|^x$|^x\.com$/) return "X"
    if (h ~ /whatsapp/) return "WhatsApp"
    if (h ~ /google/) return "Google"
    if (h ~ /bing|duckduckgo|yahoo|ecosia|brave/) return "Other search"
    if (h ~ /chatgpt|openai|perplexity|claude|copilot|gemini/) return "AI assistant"
    return "Other site"
  }
  function group_of(p) {
    if (p == "/" || p == "") return "/"
    if (p ~ /^\/(register|login|faqs|about|contact|features|topics|skills|find-your-customers|solution-results|business-processes|business-tools|businesses|security|policy|terms|cookies)$/) return p
    if (match(p, /^\/(question|solution|business-processes|topics|business)\//)) return substr(p, 1, RLENGTH) "*"
    return "other pages"
  }
  {
    n = split($0, q, "\""); if (n < 6) next
    split(q[2], r, " "); split(q[3], st, " "); status = st[1] + 0; ua = tolower(q[6])
    if (!match($0, /\[[0-9][0-9]\/[A-Za-z][A-Za-z][A-Za-z]\/[0-9][0-9][0-9][0-9]:/)) next
    split(substr($0, RSTART + 1, 11), d, "/")
    iso = sprintf("%04d-%02d-%02d", d[3], (index("JanFebMarAprMayJunJulAugSepOctNovDec", d[2]) + 2) / 3, d[1])
    if (since != "" && iso < since) next
    if (min == "" || iso < min) min = iso; if (iso > max) max = iso
    if (ua !~ /mozilla/ || ua ~ /bot|spider|crawl|scan|externalhit|preview|headless|monitor|uptime|lighthouse|python|curl|wget|http-client|zgrab|facebookexternal|gptbot|archiver/) { robots[iso]++; next }
    who = iso SUBSEP $1 SUBSEP ua
    path = r[2]; qs = ""; if ((i = index(path, "?")) > 0) { qs = substr(path, i); path = substr(path, 1, i - 1) }
    if (path ~ /^\/build\/.*\.(css|js)$/ && (status == 200 || status == 304)) { real[who] = 1; next }
    if (r[1] == "POST" && path == "/register" && status == 302) { sent[iso]++; next }
    if (r[1] != "GET" || status != 200 || path ~ /\.[a-zA-Z0-9]+$/ || path ~ /^\/(build|livewire|api|up|storage|vendor|\.well-known|broadcasting)(\/|$)/) next
    days[iso] = 1; views[iso]++; seen[who]++; day[who] = iso
    g = group_of(path); if (!((who SUBSEP g) in gs)) { gs[who SUBSEP g] = 1; glist[who] = glist[who] "\t" g }
    s = source_of(q[4], qs); if (s != "" && (!(who in src) || src[who] ~ /^not known/)) src[who] = s
  }
  function show(title, arr, carr,   m, k, i, j, v, o) {
    print ""; print title; printf "%-42s %9s %9s\n", "", "visitors", "confirmed"
    m = 0; for (k in arr) o[++m] = k
    for (i = 2; i <= m; i++) { v = o[i]; j = i - 1; while (j >= 1 && (arr[o[j]] < arr[v] || (arr[o[j]] == arr[v] && o[j] > v))) { o[j + 1] = o[j]; j-- } o[j + 1] = v }
    for (i = 1; i <= m; i++) printf "%-42s %9d %9d\n", o[i], arr[o[i]], carr[o[i]]
  }
  END {
    for (w in seen) {
      c = (w in real); v[day[w]]++; cv[day[w]] += c; pages[day[w]] += (c ? seen[w] : 0)
      s = (w in src) ? src[w] : "not known (typed, app or saved link)"; sv[s]++; sc[s] += c
      k = split(glist[w], gg, "\t"); for (i = 2; i <= k; i++) { gv[gg[i]]++; gc[gg[i]] += c }
    }
    print "visits to infodot.co.za, counted from the web server logs (counts only)"
    print "log files read: " nfiles "; they cover " (min == "" ? "nothing" : min " to " max)
    print ""; printf "%-12s %9s %9s %9s %13s %9s\n", "day", "visitors", "confirmed", "pages", "sign-up sent", "robots"
    m = 0; for (d1 in days) o[++m] = d1
    for (i = 2; i <= m; i++) { x = o[i]; j = i - 1; while (j >= 1 && o[j] > x) { o[j + 1] = o[j]; j-- } o[j + 1] = x }
    for (i = 1; i <= m; i++) printf "%-12s %9d %9d %9d %13d %9d\n", o[i], v[o[i]], cv[o[i]], pages[o[i]], sent[o[i]], robots[o[i]]
    print "pages = pages opened by confirmed visitors; a sign-up form sent is not always an account made"
    show("WHERE THEY CAME FROM (first known source that day)", sv, sc)
    show("WHAT THEY OPENED (a visitor counts once per line per day)", gv, gc)
  }
'
