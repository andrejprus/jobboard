#!/bin/sh
set -eu
umask 077

tools=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd -P)
site=$1
shift
if ! command -v python3 >/dev/null 2>&1 || ! python3 -c 'import sys; sys.exit(sys.version_info < (3, 9))'; then
    printf '%s\n' 'Для запуска deploy.command требуется Python 3.9 или новее.' >&2
    exit 1
fi

if [ "${1:-}" = "--mysql-bridge" ]; then
    shift
    exec python3 -Bu "$tools/mysql_bridge.py" "$site" "$@"
fi

migrate=false
system=false
data=false
for argument in "$@"; do
    case "$argument" in
        --migrate) migrate=true ;;
        --seed-system) system=true ;;
        --data-only|--merge-data|--initialize) data=true ;;
    esac
done

# A routine release must not export local profiles, documents or notification settings.
if [ "$system" = true ] && [ "$migrate" = false ]; then
    set -- --migrate "$@"
elif [ "$migrate" = false ] && [ "$data" = false ]; then
    set -- --migrate --seed-system "$@"
fi
export PYTHONDONTWRITEBYTECODE=1
exec python3 -u "$tools/ftp_release.py" --web-root "$site" "$@"
