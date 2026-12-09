#!/bin/bash
# G8: the running EnvKit site works end to end over HTTPS with real Sanctum CSRF + session
# cookies (which PHPUnit bypasses): SPA pages, public API, employer login, protected
# endpoints, a seeker's multipart application and the employer email in Mailpit.
set -euo pipefail
BASE=https://jobboard.test
TMP=$(mktemp -d /private/tmp/jobboard-smoke-XXXXXX)
trap 'rm -rf "$TMP"' EXIT
fail() { echo "FAILED: $*" >&2; exit 1; }

code() { curl -sk -o "$TMP/body" -w '%{http_code}' "$@"; }
expect() { local want=$1; shift; local got; got=$(code "$@"); [ "$got" = "$want" ] || fail "$* -> HTTP $got (expected $want): $(head -c 300 "$TMP/body")"; }

for p in / /jobs /login /register /about /contact /profile /updates /jobs/anything; do
  expect 200 "$BASE$p"
  grep -q '<div id="app"></div>' "$TMP/body" || fail "$p did not serve the SPA shell"
done
expect 404 "$BASE/api/does-not-exist" -H 'Accept: application/json'

expect 200 "$BASE/api/jobs" -H 'Accept: application/json'
SLUG=$(python3 -c "import json;print(json.load(open('$TMP/body'))['data'][0]['slug'])")
expect 200 "$BASE/api/jobs/$SLUG" -H 'Accept: application/json'
python3 - "$TMP/body" <<'EOF' || fail "job detail payload incomplete"
import json,sys
d=json.load(open(sys.argv[1]))['data']
for k in ('id','title','company','category','type','skills','status'): assert k in d, k
EOF
for p in categories job-types companies; do expect 200 "$BASE/api/$p" -H 'Accept: application/json'; done

session() { # $1 = jar, $2 = email
  local jar=$TMP/$1
  curl -sk -c "$jar" -b "$jar" -o /dev/null -H 'Accept: application/json' -H "Referer: $BASE/login" "$BASE/sanctum/csrf-cookie"
  local x; x=$(python3 -c "import urllib.parse,sys;print(urllib.parse.unquote([l.split('\t')[6].strip() for l in open('$jar') if 'XSRF-TOKEN' in l][-1]))")
  local got; got=$(curl -sk -c "$jar" -b "$jar" -o "$TMP/body" -w '%{http_code}' -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Origin: $BASE" -H "Referer: $BASE/login" -H 'Sec-Fetch-Site: same-origin' -H "X-XSRF-TOKEN: $x" \
    -d "{\"email\":\"$2\",\"password\":\"password\"}" "$BASE/api/login")
  [ "$got" = 200 ] || fail "login $2 -> HTTP $got: $(head -c 300 "$TMP/body")"
}
xsrf() { python3 -c "import urllib.parse;print(urllib.parse.unquote([l.split('\t')[6].strip() for l in open('$TMP/$1') if 'XSRF-TOKEN' in l][-1]))"; }
authed() { local jar=$1; shift; curl -sk -c "$TMP/$jar" -b "$TMP/$jar" -o "$TMP/body" -w '%{http_code}' -H 'Accept: application/json' \
  -H "Origin: $BASE" -H "Referer: $BASE/" -H 'Sec-Fetch-Site: same-origin' -H "X-XSRF-TOKEN: $(xsrf "$jar")" "$@"; }

session emp employer@example.com
[ "$(authed emp "$BASE/api/user")" = 200 ] || fail "/api/user as employer"
python3 -c "import json;d=json.load(open('$TMP/body'));assert d['role']=='employer' and 'skills' in d and d['company']" || fail "/api/user payload"
for p in employer/applications candidates alerts conversations; do
  [ "$(authed emp "$BASE/api/$p")" = 200 ] || fail "employer GET /api/$p"
done
[ "$(authed emp "$BASE/api/employer/applications")" = 200 ] || fail "employer applications"
JOB_ID=$(python3 -c "import json;print(json.load(open('$TMP/body'))[0]['id'])")
[ "$(authed emp "$BASE/api/jobs/$JOB_ID/matches")" = 200 ] || fail "employer GET matches"

session seek seeker@example.com
[ "$(authed seek "$BASE/api/seeker/applications")" = 200 ] || fail "seeker applications"
APPLIED=$(python3 -c "import json;print(','.join(str(a['job_id']) for a in json.load(open('$TMP/body'))))")
[ "$(authed seek "$BASE/api/candidates")" = 403 ] || fail "seeker must not search candidates"
authed emp "$BASE/api/employer/applications" >/dev/null
TARGET=$(python3 -c "
import json
applied=set(x for x in '$APPLIED'.split(',') if x)
jobs=[j for j in json.load(open('$TMP/body')) if str(j['id']) not in applied]
print(jobs[0]['id'] if jobs else '')")
[ -n "$TARGET" ] || fail "seeker has already applied to every employer job; reseed the database"
MAIL_BEFORE=$(curl -s "http://127.0.0.1:8025/api/v1/search?query=to%3Aemployer%40example.com" | python3 -c "import json,sys;print(json.load(sys.stdin)['messages_count'])")
printf '%%PDF-1.4\n%%%%EOF\n' > "$TMP/resume.pdf"
got=$(authed seek -F "resume=@$TMP/resume.pdf;type=application/pdf" -F 'cover_letter=Smoke test' "$BASE/api/jobs/$TARGET/apply")
[ "$got" = 201 ] || fail "seeker apply -> HTTP $got: $(head -c 300 "$TMP/body")"
RESUME=$(python3 -c "import json;print(json.load(open('$TMP/body'))['application']['resume_path'])")
expect 200 "$BASE/storage/$RESUME"
sleep 1
MAIL_AFTER=$(curl -s "http://127.0.0.1:8025/api/v1/search?query=to%3Aemployer%40example.com" | python3 -c "import json,sys;print(json.load(sys.stdin)['messages_count'])")
[ "$MAIL_AFTER" -gt "$MAIL_BEFORE" ] || fail "no employer email reached Mailpit ($MAIL_BEFORE -> $MAIL_AFTER)"

[ "$(authed seek -X POST "$BASE/api/logout")" = 200 ] || fail "logout"
[ "$(authed seek "$BASE/api/user")" = 401 ] || fail "session still valid after logout"

echo "applied to job $TARGET, mail $MAIL_BEFORE -> $MAIL_AFTER"
echo "LIVE SMOKE OK"
