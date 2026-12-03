#!/usr/bin/env bash
#
# Replace the LOCAL dev database with a copy of the LIVE database, from a .sql / .sql.gz dump.
#
#   scripts/import-live-dump.sh ~/Downloads/live.sql
#
# The dump holds real student data (names, phones, emails, password hashes, private messages):
# keep it out of git (*.sql is gitignored), keep FileVault on, delete the file when done.
#
# Safety rails — it refuses to run unless:
#   * .env says APP_ENV=local and DB_HOST is this Mac (never touches a remote database);
#   * .env says MAIL_MAILER=log, so nothing in the copy can e-mail a real student.
# Before wiping, it saves the current local database to database/dumps/ (gitignored).
# Afterwards it clears sessions, cache and reset tokens that came across from live.
#
set -euo pipefail
cd "$(dirname "$0")/.."

dump="${1:-}"
[ -n "$dump" ] && [ -f "$dump" ] || { echo "Usage: scripts/import-live-dump.sh path/to/dump.sql[.gz]" >&2; exit 1; }

env_val() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | tr -d '"' || true; }
fail() { echo "REFUSING: $1" >&2; exit 1; }

[ "$(env_val APP_ENV)" = "local" ] || fail "APP_ENV in .env is not 'local'."
case "$(env_val DB_HOST)" in 127.0.0.1|localhost) ;; *) fail "DB_HOST in .env is not this Mac." ;; esac
[ "$(env_val MAIL_MAILER)" = "log" ] || fail "set MAIL_MAILER=log in .env first (a live copy must never send real mail)."

db="$(env_val DB_DATABASE)"; user="$(env_val DB_USERNAME)"; port="$(env_val DB_PORT)"; port="${port:-3306}"
export MYSQL_PWD="$(env_val DB_PASSWORD)"
my=(-h127.0.0.1 -P"$port" -u"$user")

mkdir -p database/dumps
backup="database/dumps/local-before-import-$(date +%Y%m%d-%H%M%S).sql"
echo "• Saving the current local database to $backup"
mysqldump "${my[@]}" --single-transaction --no-tablespaces "$db" > "$backup"

echo "• Emptying local database '$db'"
php artisan db:wipe --force >/dev/null

echo "• Importing $dump (this can take a minute)"
# A dump may carry CREATE DATABASE / USE lines for the live database's name — drop them so everything lands in '$db'.
if [[ "$dump" == *.gz ]]; then reader=(gunzip -c "$dump"); else reader=(cat "$dump"); fi
"${reader[@]}" | sed -E '/^(CREATE DATABASE|USE )/d' | mysql "${my[@]}" --default-character-set=utf8mb4 "$db"

echo "• Applying any newer local migrations, clearing live sessions/cache"
php artisan migrate --force >/dev/null
mysql "${my[@]}" "$db" -e "DELETE FROM sessions; DELETE FROM password_reset_tokens;" 2>/dev/null || true
php artisan optimize:clear >/dev/null || true

echo
php artisan tinker --execute='
foreach (["users","quizzes","quiz_attempts","feedback_forms","feedback_responses","conversations","messages"] as $t) {
    echo str_pad($t, 20), Illuminate\Support\Facades\DB::table($t)->count(), "\n";
}'
echo
echo "Done. Local database = copy of live (a snapshot; changes here never reach live)."
echo "Log in with a real account's own password (e.g. your admin login). MAIL_MAILER=log: nothing is e-mailed."
