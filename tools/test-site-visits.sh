#!/usr/bin/env bash
# Fake-host test of tools/site-visits-host.sh: made-up logs in a temporary HOME. Proves the counts, and that no address, user agent,
# query string or private path can reach the output and that nothing is written.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; TOOL="$ROOT/tools/site-visits-host.sh"
W="$(mktemp -d)"; trap 'rm -rf "$W"' EXIT
export HOME="$W/home"; mkdir -p "$HOME/access-logs" "$HOME/logs"
FAIL=0
has() { if printf '%s\n' "$OUT" | grep -Eq -- "$2"; then echo "ok   - $1"; else echo "FAIL - $1"; printf '%s\n' "$OUT" | sed 's/^/       | /'; FAIL=1; fi; }
hasnt() { if printf '%s\n' "$OUT" | grep -Eq -- "$2"; then echo "FAIL - $1"; FAIL=1; else echo "ok   - $1"; fi; }
L() { printf '%s - - [%s/Jan/2027:12:00:%s +0200] "%s %s HTTP/2" %s 900 "%s" "%s"\n' "$1" "$2" "$3" "$4" "$5" "$6" "$7" "$8"; }
FF='Mozilla/5.0 (Windows NT 10.0) Firefox/140.0'; PH='Mozilla/5.0 (Linux; Android 15) Mobile'; BOT='Mozilla/5.0 (compatible; Googlebot/2.1)'
{
  L 203.0.113.7 01 01 GET '/?utm_source=facebook&utm_medium=social&x=secretword' 200 - "$PH"
  L 203.0.113.7 01 02 GET /build/assets/app-1.css 200 https://infodot.co.za/ "$PH"
  L 203.0.113.7 01 03 GET /question/12/how-to-price 200 https://infodot.co.za/ "$PH"
  L 203.0.113.7 01 04 GET /register 200 https://infodot.co.za/ "$PH"
  L 203.0.113.7 01 05 POST /register 302 https://infodot.co.za/register "$PH"
  L 203.0.113.8 01 06 GET /question/99/x 200 https://www.google.com/ "$FF"
  L 203.0.113.8 01 07 GET /teams/44/private-name 200 https://infodot.co.za/ "$FF"
  L 203.0.113.9 01 08 GET / 200 - "$BOT"
  L 203.0.113.8 01 09 GET /up 200 - "$FF"
  L 203.0.113.8 01 10 GET /missing 404 - "$FF"
} > "$HOME/access-logs/infodot.co.za-ssl_log"
{ L 203.0.113.7 02 01 GET / 200 - "$PH"; L 203.0.113.7 02 01 GET / 200 - "$PH"; } | gzip -c > "$HOME/logs/infodot.co.za-ssl_log-Jan-2027.gz"
L 203.0.113.50 01 01 GET / 200 - "$FF" > "$HOME/access-logs/tasks.infodot.co.za-ssl_log"
sum() { (cd "$HOME" && find . -type f -exec cksum {} + | sort | cksum); }
B="$(sum)"; OUT="$(bash "$TOOL")" || FAIL=1
has 'reads only infodot.co.za itself' '^log files read: 2; they cover 2027-01-01 to 2027-01-02'
has 'day one: two visitors, one confirmed, three pages, one sign-up, one robot' '^2027-01-01 +2 +1 +3 +1 +1$'
has 'day two: one visitor, a repeated log line counted once' '^2027-01-02 +1 +0 +0 +0 +0$'
has 'our own tagged link is named' '^Facebook \(our link\) +1 +1$'
has 'a search visit is named' '^Google +1 +0$'
has 'questions are grouped' '^/question/\* +2 +1$'
has 'a signed-in page is never named' '^other pages +1 +0$'
hasnt 'no address, agent, query or private path' '203\.0\.113|Mozilla|secretword|private-name|how-to-price|/teams'
OUT="$(bash "$TOOL" --since 2027-01-02)"; hasnt '--since leaves earlier days out' '2027-01-01 +[0-9]'
if bash "$TOOL" --since yesterday >/dev/null 2>&1; then echo 'FAIL - a bad date is refused'; FAIL=1; else echo 'ok   - a bad date is refused'; fi
[ "$B" = "$(sum)" ] && echo 'ok   - nothing was written' || { echo 'FAIL - something was written'; FAIL=1; }
exit $FAIL
