import base64
from contextlib import closing
from hashlib import sha256
from ftplib import error_perm
import json
from pathlib import Path, PurePosixPath
from secrets import token_hex
import shlex
import sqlite3
from time import time
from urllib.error import HTTPError, URLError
from urllib.request import HTTPRedirectHandler, Request, build_opener
from uuid import uuid4


TOOLS = Path(__file__).resolve().parent
SYNC_MIGRATION = '2026_12_24_030200_create_deployment_data_links.php'
MAX_PAYLOAD = 24 * 1024 * 1024
OPERATIONAL = frozenset({
    'api_request_metrics', 'audit_logs', 'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs',
    'migrations', 'password_reset_tokens', 'personal_access_tokens', 'sessions', 'security_events',
    'deployment_data_links', 'translation_provider_credentials', 'idempotency_keys',
})
GEOGRAPHY = {'country_id': 'countries', 'region_id': 'regions', 'city_id': 'cities'}
USER_SECRETS = frozenset({
    'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    'two_factor_last_step', 'two_factor_confirmed_at', 'two_factor_version',
})


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def load_registry():
    return json.loads((TOOLS / 'data-sync-tables.json').read_text(encoding='utf-8'))


def database_path(project):
    settings = {}
    for line in (project / '.env').read_text(encoding='utf-8').splitlines():
        if line.startswith(('DB_CONNECTION=', 'DB_DATABASE=')):
            name, value = line.split('=', 1)
            values = shlex.split(value, comments=True)
            settings[name] = values[0] if values else ''
    if settings.get('DB_CONNECTION', 'sqlite') != 'sqlite':
        raise ValueError('Перенос поддерживает локальную SQLite.')
    return (project / (settings.get('DB_DATABASE') or 'database/database.sqlite')).resolve()


def linked_files(table, row):
    fields = {'applications': 'resume_path', 'resume_versions': 'path', 'message_attachments': 'storage_path'}
    if table in fields:
        return [row.get(fields[table])]
    if table == 'candidate_profiles':
        return [json.loads(row.get('data') or '{}').get('avatar_path')]
    return []


def geography_ids(obj, ids):
    if isinstance(obj, dict):
        for field, value in obj.items():
            if field in GEOGRAPHY and isinstance(value, (int, str)) and str(value).isdigit() and int(value) > 0:
                ids[GEOGRAPHY[field]].add(int(value))
            elif isinstance(value, (dict, list)):
                geography_ids(value, ids)
            elif isinstance(value, str) and value.startswith(('{', '[')):
                try:
                    decoded = json.loads(value)
                except ValueError:
                    continue
                geography_ids(decoded, ids)
    elif isinstance(obj, list):
        for value in obj:
            geography_ids(value, ids)


def collect_data(project, source):
    db_path = database_path(project)
    registry = load_registry()
    payload = {'source': source, 'tables': {}, 'files': {}, 'geography': {}}
    ids = {table: set() for table in GEOGRAPHY.values()}
    size = 0
    missing_files = 0
    excluded = []
    with closing(sqlite3.connect(db_path.as_uri() + '?mode=ro', uri=True)) as db:
        db.row_factory = sqlite3.Row
        db.execute('PRAGMA query_only=ON')
        db.execute('BEGIN')
        tables = {row[0]: row[1] for row in db.execute("SELECT name, sql FROM sqlite_master WHERE type='table'")}
        for table in (name for name in registry if name in tables):
            rows = payload['tables'][table] = []
            primary = sorted((column for column in db.execute(f'PRAGMA table_info("{table}")') if column['pk']), key=lambda column: column['pk'])
            ordering = ', '.join('"' + column['name'].replace('"', '""') + '"' for column in primary) or 'rowid'
            for record in db.execute(f'SELECT * FROM "{table}" ORDER BY {ordering}'):
                row = dict(record)
                if table == 'users':
                    row = {name: value for name, value in row.items() if name not in USER_SECRETS}
                rows.append(row)
                geography_ids(row, ids)
                for path in filter(None, linked_files(table, row)):
                    if path in payload['files']:
                        continue
                    relative = PurePosixPath(path)
                    if relative.is_absolute() or '..' in relative.parts or relative.as_posix() != path:
                        raise ValueError('Обнаружен неожиданный путь вложения.')
                    storage = (project / 'storage/app/private').resolve()
                    file = storage / relative
                    if not file.resolve().is_relative_to(storage) or not file.is_file():
                        missing_files += 1
                        continue
                    size += file.stat().st_size
                    if size * 4 // 3 > MAX_PAYLOAD:
                        raise ValueError('Вложения превышают размер одной безопасной передачи.')
                    payload['files'][path] = base64.b64encode(file.read_bytes()).decode('ascii')
        for table, keys in ids.items():
            columns = ('id', 'iso2') if table == 'countries' else ('id', 'source', 'external_id')
            statements = ', '.join(columns)
            for key in sorted(keys):
                record = db.execute(f'SELECT {statements} FROM "{table}" WHERE id=?', (key,)).fetchone()
                if record is None:
                    raise ValueError(f'Локальная географическая ссылка {table}/{key} отсутствует.')
                payload['geography'].setdefault(table, []).append(dict(record))
        for name, statement in sorted(tables.items()):
            if name in OPERATIONAL or name in registry or name in ids or name.startswith(('sqlite_', 'geography_city_search', 'job_listing_search')):
                continue
            if not name.replace('_', '').isalnum() or statement is None or 'VIRTUAL TABLE' in statement.upper():
                continue
            if db.execute(f'SELECT 1 FROM "{name}" LIMIT 1').fetchone():
                excluded.append(name)
    count = sum(map(len, payload['tables'].values()))
    print(f'Из локальной SQLite подготовлено {count} записей и {len(payload["files"])} файлов.')
    if missing_files:
        print(f'Записей со ссылками на отсутствующие локальные вложения: {missing_files}.')
    if excluded:
        print('Таблицы без согласованного правила: ' + ', '.join(excluded))
    return payload, excluded


def send_data(remote, url, body):
    token = token_hex(32)
    name = f'jobboard-stage-{uuid4().hex}.php'
    engine = (TOOLS / 'merge-release-data.php').read_text(encoding='utf-8').split('declare(strict_types=1);', 1)[1]
    handler = (TOOLS / 'run-release-data.php').read_text(encoding='utf-8')
    replacements = {
        '__KEY_HASH__': sha256(token.encode()).hexdigest(), '__BODY_HASH__': sha256(body).hexdigest(),
        '__EXPIRES_AT__': str(int(time()) + 600), '__PAYLOAD_LIMIT__': str(MAX_PAYLOAD),
        '__DATA_REGISTRY__': json.dumps(load_registry(), separators=(',', ':')), '/* __MERGE_ENGINE__ */': engine,
    }
    for marker, value in replacements.items():
        handler = handler.replace(marker, value, 1)
    remote.put_bytes(name, handler.encode())
    try:
        request = Request(f'{url}/{name}', method='POST', data=body,
                          headers={'X-JobBoard-Release-Key': token, 'Content-Type': 'application/json'})
        with build_opener(NoRedirect()).open(request, timeout=180) as response:
            result = json.load(response)
    finally:
        try:
            remote.delete(name)
        except error_perm as error:
            if not str(error).startswith('550'):
                raise
    return result


def sync_data(remote, project, url, source):
    payload, unsupported = collect_data(project, source)
    body = json.dumps(payload, ensure_ascii=False, separators=(',', ':'), allow_nan=False).encode()
    if len(body) > MAX_PAYLOAD:
        raise ValueError('Объём синхронизации превышает размер одной передачи.')
    if remote.file(f'jobboard/database/migrations/{SYNC_MIGRATION}') is None:
        migration = project / 'database/migrations' / SYNC_MIGRATION
        remote.put_bytes(f'jobboard/database/migrations/{SYNC_MIGRATION}', migration.read_bytes())
    print('Применяю миграции и объединяю данные на сервере.')
    try:
        result = send_data(remote, url, body)
    except (TimeoutError, URLError) as error:
        if isinstance(error, HTTPError) and error.code not in (408, 429, 502, 503, 504):
            raise
        print('Сервер не подтвердил передачу. Безопасно повторяю объединение.')
        result = send_data(remote, url, body)
    if result.get('issue') == 'sqlite-busy':
        print('SQLite занята другой операцией. Повторяю объединение.')
        result = send_data(remote, url, body)
    if not result.get('complete'):
        phase = result.get('phase', 'unknown')
        issue = result.get('issue', 'unknown')
        raise ValueError(f'Сервер остановил синхронизацию. Этап {phase}, код {issue}.')
    result['unsupported_tables'] = unsupported
    report = project / '.unlazy/deploy-data/last-result.json'
    report.parent.mkdir(parents=True, exist_ok=True)
    report.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print(f'Слияние завершено. Добавлено {result["inserted"]}, обновлено {result["updated"]}, '
          f'без изменений {result["unchanged"]}, конфликтов {result["conflicts"]}.')
    if result['conflicts'] or unsupported:
        print(f'Безопасные изменения применены. Разбор остальных записей в {report.relative_to(project)}.')
    return result
