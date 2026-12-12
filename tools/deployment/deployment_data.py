import base64
from hashlib import sha256
from ftplib import error_perm
import json
from pathlib import Path, PurePosixPath
from secrets import token_hex
import shlex
import os
import re
import subprocess
from time import time
from urllib.error import HTTPError, URLError
from urllib.parse import quote
from urllib.request import HTTPRedirectHandler, Request, build_opener
from uuid import uuid4


TOOLS = Path(__file__).resolve().parent
SYNC_MIGRATION = '2026_12_24_030200_create_deployment_data_links.php'
MAX_PAYLOAD = 24 * 1024 * 1024
OPERATIONAL = frozenset({
    'api_request_metrics', 'audit_logs', 'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs',
    'migrations', 'password_reset_tokens', 'personal_access_tokens', 'sessions', 'security_events',
    'deployment_data_links', 'translation_provider_credentials', 'idempotency_keys',
    'seo_audit_runs', 'recruitment_activities',
})
RELEASE_CATALOGS = {'icon_entries', 'avatar_assets', 'themes', 'theme_publications'}
EDITORIAL = {'platform_content', 'platform_content_revisions'}


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def load_registry():
    return json.loads((TOOLS / 'data-sync-tables.json').read_text(encoding='utf-8'))


def local_data_source(project):
    settings = {}
    for line in (project / '.env').read_text(encoding='utf-8').splitlines():
        if line.startswith(('DB_CONNECTION=', 'DB_DATABASE=', 'APP_URL=')):
            name, value = line.split('=', 1)
            values = shlex.split(value, comments=True)
            settings[name] = values[0] if values else ''
    if settings.get('DB_CONNECTION', 'sqlite') != 'sqlite':
        raise ValueError('Перенос поддерживает локальную SQLite.')
    path = (project / (settings.get('DB_DATABASE') or 'database/database.sqlite')).resolve()
    return path, (os.environ.get('APP_URL') or settings.get('APP_URL') or 'http://localhost').rstrip('/')


def linked_files(table, row):
    if table == 'media_assets':
        return [row['path']]
    if table == 'company_profiles':
        return [f"company-media/{row['company_id']}/{name}" for name in json.loads(row.get('media') or '{}')]
    if table == 'companies':
        logo = re.fullmatch(r'/api/v1/public/(company-media/[0-9]+/[0-9a-f-]+\.(?:jpg|png|webp))', row.get('logo') or '')
        return [logo.group(1)] if logo else []
    fields = {'applications': 'resume_path', 'resume_versions': 'path', 'message_attachments': 'storage_path'}
    if table in fields:
        return [row.get(fields[table])]
    if table == 'candidate_profiles':
        return [json.loads(row.get('data') or '{}').get('avatar_path')]
    return []


def adapt_demo_company_links(tables, origin, destination):
    if origin == destination:
        return
    owners = {user['id'] for user in tables.get('users', []) if user.get('is_demo') == 1 and user.get('role') == 'employer'}
    profiles = {profile['company_id']: profile for profile in tables.get('company_profiles', []) if profile.get('demo_profile_seeded_at')}
    for company in tables.get('companies', []):
        profile = profiles.get(company['id'])
        if profile is None or company.get('user_id') not in owners or not company.get('slug'):
            continue
        path = '/companies/' + quote(company['slug'], safe='')
        local, published = origin + path, destination + path
        if company.get('website') == local:
            company['website'] = published
        if profile.get('careers_url') == local + '?tab=jobs':
            profile['careers_url'] = published + '?tab=jobs'
        for key, prefix in [('linkedin_url', 'https://www.linkedin.com/sharing/share-offsite/?url='),
                            ('facebook_url', 'https://www.facebook.com/sharer/sharer.php?u=')]:
            if profile.get(key) == prefix + quote(local, safe=''):
                profile[key] = prefix + quote(published, safe='')


def collect_data(project, source, destination):
    db_path, origin = local_data_source(project)
    extracted = subprocess.run(
        [os.environ.get('PHP_BIN', 'php'), str(TOOLS / 'export-release-data.php'), str(db_path)],
        input=json.dumps(sorted(OPERATIONAL | RELEASE_CATALOGS | EDITORIAL)), text=True, capture_output=True, check=False,
    )
    if extracted.returncode:
        raise ValueError(extracted.stderr.strip() or 'Локальная SQLite недоступна для чтения.')
    database = json.loads(extracted.stdout)
    adapt_demo_company_links(database['tables'], origin, destination.rstrip('/'))
    excluded = database['excluded']
    payload = {'source': source, 'tables': database['tables'], 'files': {}, 'geography': database['geography'],
               'avatars': database['avatars']}
    size = 0
    missing_files = 0
    storage = (project / 'storage/app/private').resolve()
    for table, rows in payload['tables'].items():
        for row in rows:
            for path in filter(None, linked_files(table, row)):
                if path in payload['files']:
                    continue
                relative = PurePosixPath(path)
                if relative.is_absolute() or '..' in relative.parts or relative.as_posix() != path:
                    raise ValueError('Обнаружен неожиданный путь вложения.')
                file = storage / relative
                if not file.resolve().is_relative_to(storage) or not file.is_file():
                    missing_files += 1
                    continue
                size += file.stat().st_size
                if size * 4 // 3 > MAX_PAYLOAD:
                    raise ValueError('Вложения превышают размер одной безопасной передачи.')
                payload['files'][path] = base64.b64encode(file.read_bytes()).decode('ascii')
    count = sum(map(len, payload['tables'].values()))
    print(f'Из локальной SQLite подготовлено {count} записей и {len(payload["files"])} файлов.')
    if missing_files:
        print(f'Записей со ссылками на отсутствующие локальные вложения: {missing_files}.')
    if excluded:
        print('Таблицы без согласованного правила: ' + ', '.join(excluded))
    return payload, excluded


def render_release_handler(body, token, migrate_only=False, *, seed_system=False):
    if migrate_only and seed_system:
        raise ValueError('Миграции и системное заполнение выполняются отдельными операциями.')
    operation = 'seed-system' if seed_system else 'migrate' if migrate_only else 'merge'
    engine = '' if operation != 'merge' else (TOOLS / 'merge-release-data.php').read_text(encoding='utf-8').split('declare(strict_types=1);', 1)[1]
    handler = (TOOLS / 'run-release-data.php').read_text(encoding='utf-8')
    replacements = {
        '__KEY_HASH__': sha256(token.encode()).hexdigest(), '__BODY_HASH__': sha256(body).hexdigest(),
        '__EXPIRES_AT__': str(int(time()) + 600), '__PAYLOAD_LIMIT__': str(MAX_PAYLOAD),
        '__OPERATION__': operation,
        '__DATA_REGISTRY__': json.dumps(load_registry(), separators=(',', ':')) if operation == 'merge' else '{}',
        '/* __MERGE_ENGINE__ */': engine,
    }
    for marker, value in replacements.items():
        handler = handler.replace(marker, value, 1)

    return handler


def send_data(remote, url, body, *, migrate_only=False, seed_system=False):
    token = token_hex(32)
    name = f'jobboard-stage-{uuid4().hex}.php'
    handler = render_release_handler(body, token, migrate_only, seed_system=seed_system)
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


def release_migrations(release):
    names = sorted(path.stem for path in (release / 'jobboard/database/migrations').glob('*_*.php') if path.is_file())
    if not names:
        raise ValueError('В проверенном выпуске отсутствуют миграции.')
    return len(names), sha256('\n'.join(names).encode()).hexdigest()


def migrate_release(remote, url, inventory):
    count, digest = inventory
    body = json.dumps({'migration_digest': digest}).encode()
    result = send_data(remote, url, body, migrate_only=True)
    if not result.get('complete'):
        raise ValueError('Сервер остановил миграции. Этап {}, код {}.'.format(result.get('phase'), result.get('issue')))
    if result.get('migration_digest') != digest or result.get('applied_release_migrations') != count:
        raise ValueError('Журнал применённых миграций не соответствует выпуску.')
    print('Журнал применённых миграций сверен с выпуском.')


def seed_release(remote, url, inventory):
    count, digest = inventory
    body = json.dumps({'migration_digest': digest}).encode()
    result = send_data(remote, url, body, seed_system=True)
    if result.get('complete') is not True:
        raise ValueError('Сервер остановил системное заполнение. Этап {}, код {}.'.format(result.get('phase'), result.get('issue')))
    if result.get('migration_digest') != digest or result.get('applied_release_migrations') != count:
        raise ValueError('Журнал применённых миграций не соответствует выпуску.')
    if any(result.get(key) is not True for key in ('system_seeded', 'integrity_valid', 'foreign_keys_valid')):
        raise ValueError('Сервер не подтвердил системное заполнение и целостность SQLite.')
    counts = result.get('system_counts')
    labels = {'active_languages': 'активных языков', 'references': 'справочных записей',
              'professions': 'профессий', 'published_policies': 'опубликованных документов'}
    if not isinstance(counts, dict) or set(counts) != labels.keys() or any(type(value) is not int or value < 0 for value in counts.values()):
        raise ValueError('Сервер вернул неполные показатели системного заполнения.')
    print('Системное заполнение завершено. Целостность SQLite и внешние ключи проверены.')
    print('На сервере: ' + ', '.join(f'{label} — {counts[key]}' for key, label in labels.items()) + '.')
    return result


def prepare_data(project, source, url):
    payload, unsupported = collect_data(project, source, url)
    body = json.dumps(payload, ensure_ascii=False, separators=(',', ':'), allow_nan=False).encode()
    if len(body) > MAX_PAYLOAD:
        raise ValueError('Объём синхронизации превышает размер одной передачи.')
    return payload, unsupported, body


def sync_data(remote, project, url, data):
    payload, unsupported, body = data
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
    names = sorted(path.stem for path in (project / 'database/migrations').glob('*_*.php'))
    expected_migrations = sha256('\n'.join(names).encode()).hexdigest()
    if result.get('migration_digest') != expected_migrations or result.get('foreign_keys_valid') is not True:
        raise ValueError('Миграции рабочего сервера или внешние ключи не прошли сверку.')
    result['unsupported_tables'] = unsupported
    report = project / '.unlazy/deploy-data/last-result.json'
    report.parent.mkdir(parents=True, exist_ok=True)
    report.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print(f'Слияние завершено. Добавлено {result["inserted"]}, обновлено {result["updated"]}, '
          f'без изменений {result["unchanged"]}, конфликтов {result["conflicts"]}.')
    if result['conflicts'] or unsupported:
        print(f'Безопасные изменения применены. Разбор остальных записей в {report.relative_to(project)}.')
        raise ValueError('Перенос требует разбора конфликтов или таблиц без правила.')
    total = sum(len(rows) for rows in payload['tables'].values())
    if sum(result[key] for key in ('inserted', 'updated', 'unchanged')) != total:
        raise ValueError('Число обработанных записей на сервере отличается от переданного.')
    return result
