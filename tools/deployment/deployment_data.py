import base64
from hashlib import sha256
from ftplib import error_perm
from http.client import HTTPException
from http.cookiejar import CookieJar
import json
from pathlib import Path, PurePosixPath
from secrets import token_bytes, token_hex
import shlex
import os
import re
import subprocess
import tempfile
from time import monotonic, time
from urllib.error import HTTPError, URLError
from urllib.parse import quote
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, ProxyHandler, Request, build_opener
from uuid import uuid4


TOOLS = Path(__file__).resolve().parent
SYNC_MIGRATION = '2026_12_24_030200_create_deployment_data_links.php'
# Hard limit of one request: the server reads and decodes the whole body in memory.
MAX_PAYLOAD = 24 * 1024 * 1024
# A transfer is split well below that limit, so that one request also stays far from the server's 150 seconds.
CHUNK_BYTES = 5 * 1024 * 1024
CHUNK_ROWS = 800
CARRIED_IDS_RESERVE = 4 * 1024 * 1024
OPERATIONAL = frozenset({
    'api_request_metrics', 'audit_logs', 'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs',
    'migrations', 'password_reset_tokens', 'personal_access_tokens', 'sessions', 'security_events',
    'deployment_data_links', 'translation_provider_credentials', 'idempotency_keys',
    'seo_audit_runs', 'recruitment_activities',
})
# Tables that intentionally stay in their installation. Each one states why.
EXCLUDED_TABLES = {
    'saved_search_deliveries': 'курсор рассылки и согласие получателя на отправку принадлежат конкретной установке',
    'occupation_merges': 'объединения и перенаправления обрабатываются в редакторе справочника каждой установки',
    'recruitment_documents': 'закрытые документы найма остаются в исходной установке и требуют отдельного доступа',
    'cabinet_notifications': 'уведомления каждая установка создаёт из своих событий, а их ссылка на предмет зависит от категории',
    'platform_settings': 'настройки принадлежат установке и меняются в её панели администратора, значения по умолчанию ставит посев',
}
RELEASE_CATALOGS = {'icon_entries', 'avatar_assets', 'themes', 'theme_publications', 'occupation_branches', 'occupation_terms', 'candidate_occupation_references', 'job_additional_categories',
                    'job_certifications', 'occupation_imports', 'occupation_synonyms'}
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
    fields = {'applications': 'resume_path', 'resume_versions': 'path', 'message_attachments': 'storage_path',
              'company_documents': 'path', 'company_verification_documents': 'path'}
    if table in fields:
        return [row.get(fields[table])]
    if table == 'candidate_profiles':
        data = json.loads(row.get('data') or '{}')
        return [path for path in (data.get('avatar_path'), (data.get('cover_file') or {}).get('path')) if path]
    return []


def adapt_company_links(tables, origin, destination):
    if not origin or not destination or origin == destination:
        return
    profiles = {profile['company_id']: profile for profile in tables.get('company_profiles', [])}
    for company in tables.get('companies', []):
        if not company.get('slug'):
            continue
        path = '/companies/' + quote(company['slug'], safe='')
        local, published = origin + path, destination + path
        if company.get('website') == local:
            company['website'] = published
        profile = profiles.get(company['id'])
        if profile is None:
            continue
        if profile.get('careers_url') == local + '?tab=jobs':
            profile['careers_url'] = published + '?tab=jobs'
        for key, prefix in [('linkedin_url', 'https://www.linkedin.com/sharing/share-offsite/?url='),
                            ('facebook_url', 'https://www.facebook.com/sharer/sharer.php?u=')]:
            if profile.get(key) == prefix + quote(local, safe=''):
                profile[key] = prefix + quote(published, safe='')


def encode(value):
    return json.dumps(value, ensure_ascii=False, separators=(',', ':'), allow_nan=False).encode()


def seed_baseline(application, folder):
    """Install this release's catalogs into an empty database, the same way the server installed them."""
    database = folder / 'baseline.sqlite'
    database.touch()
    storage = folder / 'storage'
    for name in ('app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'):
        (storage / name).mkdir(parents=True)
    environment = {key: value for key, value in os.environ.items() if not key.startswith('DEPLOY_FTP_')}
    environment.update({
        'APP_ENV': 'production', 'APP_DEBUG': 'false', 'APP_KEY': 'base64:' + base64.b64encode(token_bytes(32)).decode(),
        'DB_CONNECTION': 'sqlite', 'DB_DATABASE': str(database), 'DB_URL': '', 'LARAVEL_STORAGE_PATH': str(storage),
        'CACHE_STORE': 'array', 'QUEUE_CONNECTION': 'sync', 'SESSION_DRIVER': 'array', 'LOG_CHANNEL': 'null',
        # Compiled caches go to the temporary folder, so the checked release files stay untouched.
        **{f'APP_{name}_CACHE': str(folder / f'{name.lower()}.php') for name in ('CONFIG', 'SERVICES', 'PACKAGES', 'ROUTES', 'EVENTS')},
    })
    for command in (('migrate', '--force'), ('db:seed', '--class=DatabaseSeeder', '--force')):
        completed = subprocess.run([os.environ.get('PHP_BIN', 'php'), 'artisan', *command], cwd=application,
                                   env=environment, capture_output=True, check=False)
        if completed.returncode:
            detail = (completed.stderr or completed.stdout).decode(errors='replace').strip()[-600:]
            raise ValueError(f'Не удалось подготовить эталонные справочники выпуска ({command[0]}): {detail}')
    return database


def export_data(db_path, application):
    with tempfile.TemporaryDirectory(prefix='jobboard-baseline-') as folder:
        arguments = [str(db_path)]
        if application is not None:
            print('Сверяю локальные справочники с чистой установкой выпуска.')
            arguments.append(str(seed_baseline(application, Path(folder))))
        return subprocess.run(
            [os.environ.get('PHP_BIN', 'php'), '-d', 'memory_limit=1G', str(TOOLS / 'export-release-data.php'), *arguments],
            input=json.dumps(sorted(OPERATIONAL | RELEASE_CATALOGS | EDITORIAL | EXCLUDED_TABLES.keys())),
            text=True, capture_output=True, check=False,
        )


def collect_data(project, source, destination, application=None):
    db_path, origin = local_data_source(project)
    extracted = export_data(db_path, application)
    if extracted.returncode:
        raise ValueError(extracted.stderr.strip() or 'Локальная SQLite недоступна для чтения.')
    database = json.loads(extracted.stdout)
    if application is not None:
        # A different schema would make every catalog row look edited and stop the transfer midway, after the upload.
        released = {path.stem for path in (application / 'database/migrations').glob('*_*.php')}
        if set(database['migrations']) != released:
            missing = sorted(released - set(database['migrations']))
            extra = sorted(set(database['migrations']) - released)
            raise ValueError('Миграции локальной SQLite и выпуска различаются. Не применены локально: '
                             f'{", ".join(missing) or "нет"}. Нет в выпуске: {", ".join(extra) or "нет"}.')
    adapt_company_links(database['tables'], origin, destination.rstrip('/'))
    excluded = database['excluded']
    payload = {'source': source, 'tables': database['tables'], 'files': {}, 'geography': database['geography'],
               'avatars': database['avatars'], 'lookups': database['lookups'], 'catalog': database['catalog']}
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
                if file.stat().st_size * 4 // 3 > MAX_PAYLOAD - CARRIED_IDS_RESERVE:
                    raise ValueError('Одно из вложений превышает размер одной передачи.')
                payload['files'][path] = base64.b64encode(file.read_bytes()).decode('ascii')
    count = sum(map(len, payload['tables'].values()))
    print(f'Из локальной SQLite подготовлено {count} записей и {len(payload["files"])} файлов.')
    for table, totals in (payload['catalog'] or {}).items():
        print(f'Справочник {table}: отличаются от установки выпуска {totals.get("sent", 0)} из {totals["total"]}.')
    for table, reason in sorted(EXCLUDED_TABLES.items()):
        print(f'Не переносится {table}: {reason}.')
    if missing_files:
        print(f'Записей со ссылками на отсутствующие локальные вложения: {missing_files}.')
    if excluded:
        print('Таблицы без согласованного правила: ' + ', '.join(excluded))
    return payload, excluded


def render_release_handler(body, token, migrate_only=False, *, seed_system=False, sign_in=False):
    if sum((migrate_only, seed_system, sign_in)) > 1:
        raise ValueError('Миграции и системное заполнение выполняются отдельными операциями.')
    operation = 'seed-system' if seed_system else 'migrate' if migrate_only else 'merge'
    if sign_in:
        operation = 'sign-in'
    template = 'sign-in-publication.php' if sign_in else 'merge-release-data.php'
    engine = (TOOLS / template).read_text(encoding='utf-8').split('declare(strict_types=1);', 1)[1]
    if operation in ('migrate', 'seed-system'):
        # Migration and seeding can inspect relationships but must not import user records.
        engine = (r"""use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
""" + engine[engine.index('function deploymentDataQuery('):engine.index('function deploymentDataSelect(')])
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
    handler = render_release_handler(body, token, migrate_only, seed_system=seed_system)
    return send_release_request(remote, url, body, token, handler)


def send_release_request(remote, url, body, token, handler, *, direct=False):
    name = f'jobboard-stage-{uuid4().hex}.php'
    remote.put_bytes(name, handler.encode())
    try:
        request = Request(f'{url}/{name}', method='POST', data=body,
                          headers={'X-JobBoard-Release-Key': token, 'Content-Type': 'application/json'})
        opener = build_opener(NoRedirect(), ProxyHandler({})) if direct else build_opener(NoRedirect())
        with opener.open(request, timeout=180) as response:
            if response.status != 200 or response.geturl() != request.full_url:
                raise ValueError('Некорректный адрес или статус ответа PHP.')
            result = json.load(response)
    finally:
        try:
            remote.delete(name)
        except error_perm as error:
            if not str(error).startswith('550'):
                raise
    return result


SIGN_IN_SITE = 'https://jobboard.prus.dev'


def sign_in_proof(project, token):
    # The publisher has its own encryption key. Only the single-use proof leaves the local kernel.
    program = r"""
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (!$app->isLocal() || rtrim(config('app.url'), '/') !== 'https://jobboard.test') exit(1);
        require $argv[1];
        echo publicationProof(stream_get_contents(STDIN), '127.0.0.1');
    """
    result = subprocess.run(['php', '-r', program, str(TOOLS / 'sign-in-publication.php')], cwd=project,
                            env={k: v for k, v in os.environ.items() if not k.startswith('DEPLOY_FTP_')},
                            input=token, text=True, capture_output=True, timeout=30)
    if result.returncode or not re.fullmatch('[a-f0-9]{64}', result.stdout):
        raise ValueError('\u041d\u0435 \u043f\u043e\u0434\u0442\u0432\u0435\u0440\u0436\u0434\u0435\u043d\u044b \u043b\u043e\u043a\u0430\u043b\u044c\u043d\u044b\u0435 \u043a\u0430\u0440\u0442\u043e\u0447\u043a\u0438 \u0432\u0445\u043e\u0434\u0430 \u0437\u0430\u043a\u0440\u044b\u0442\u043e\u0439 \u0443\u0441\u0442\u0430\u043d\u043e\u0432\u043a\u0438.')
    return result.stdout


def sync_sign_in(remote, project, url, *, apply=True):
    if url != SIGN_IN_SITE:
        return
    token = token_hex(32)
    body = encode({'proof': sign_in_proof(project, token), 'apply': apply})
    handler = render_release_handler(body, token, sign_in=True)
    receipt = send_release_request(remote, url, body, token, handler, direct=True)
    if receipt.get('complete') is not True or not isinstance(receipt.get('network_matches'), bool):
        raise ValueError('\u041d\u0435 \u0443\u0434\u0430\u043b\u043e\u0441\u044c \u0441\u0432\u0435\u0440\u0438\u0442\u044c \u0437\u0430\u043a\u0440\u044b\u0442\u044b\u0439 \u0432\u0445\u043e\u0434. \u042d\u0442\u0430\u043f {}, \u043a\u043e\u0434 {}.'.format(receipt.get('phase'), receipt.get('issue')))
    if apply and not receipt['network_matches']:
        raise ValueError('\u041d\u0435 \u043f\u043e\u0434\u0442\u0432\u0435\u0440\u0436\u0434\u0451\u043d \u0434\u043e\u0441\u0442\u0443\u043f \u043a \u043a\u0430\u0440\u0442\u043e\u0447\u043a\u0430\u043c \u0438\u0437 \u0441\u0435\u0442\u0438 \u043f\u0443\u0431\u043b\u0438\u043a\u0430\u0446\u0438\u0438.')
    if apply:
        verify_sign_in_page(url)
    return receipt['network_matches']


def verify_sign_in_page(url):
    browser = build_opener(NoRedirect(), ProxyHandler({}), HTTPCookieProcessor(CookieJar()))
    with browser.open(url + '/login', timeout=30) as page:
        html = page.read()
    request = Request(url + '/api/v1/auth/sign-in-options', headers={
        'Accept': 'application/json', 'Origin': url, 'Referer': url + '/login', 'Sec-Fetch-Site': 'same-origin',
    })
    with browser.open(request, timeout=30) as response:
        if 'no-store' not in response.headers.get('Cache-Control', '').lower():
            raise ValueError('Ответ с карточками входа не защищён от кеширования.')
        cards = json.load(response).get('data')
    if not isinstance(cards, list) or [item.get('cabinet') for item in cards] != ['admin', 'candidate', 'employer']:
        raise ValueError('Страница входа не получила все три карточки.')
    for card in cards:
        password = card.get('password')
        if not card.get('email') or not isinstance(password, str) or not password or password.encode() in html:
            raise ValueError('Не пройдена проверка формы входа закрытого сайта.')


def release_migrations(release):
    names = sorted(path.stem for path in (release / 'jobboard/database/migrations').glob('*_*.php') if path.is_file())
    if not names:
        raise ValueError('В проверенном выпуске отсутствуют миграции.')
    return len(names), sha256('\n'.join(names).encode()).hexdigest()


def release_driver(receipt):
    drivers = {'mysql': 'MySQL', 'mariadb': 'MariaDB', 'sqlite': 'SQLite'}
    driver = receipt.get('driver')
    if not isinstance(driver, str) or driver not in drivers:
        raise ValueError('Сервер не подтвердил поддерживаемый драйвер базы данных.')
    return drivers[driver]


def verify_integrity(receipt):
    driver = release_driver(receipt)
    if receipt.get('foreign_keys_valid') is not True or receipt.get('integrity_valid') is not True:
        raise ValueError(f'Сервер не подтвердил целостность {driver} и внешние ключи.')
    if driver != 'SQLite':
        checked = receipt.get('checked')
        if not isinstance(checked, dict) or any(type(checked.get(key)) is not int or checked[key] <= 0
                                               for key in ('tables', 'foreign_keys')):
            raise ValueError('Сервер не подтвердил проверку таблиц и внешних ключей.')
        print(f"Проверено таблиц {checked['tables']}, внешних ключей {checked['foreign_keys']}.")
    return driver


def migrate_release(remote, url, inventory):
    count, digest = inventory
    body = json.dumps({'migration_digest': digest}).encode()
    result = send_data(remote, url, body, migrate_only=True)
    if result.get('complete') is not True:
        raise ValueError('Сервер остановил миграции. Этап {}, код {}.'.format(result.get('phase'), result.get('issue')))
    if result.get('migration_digest') != digest or result.get('applied_release_migrations') != count:
        raise ValueError('Журнал применённых миграций не соответствует выпуску.')
    driver = release_driver(result)
    if driver != 'SQLite':
        verify_integrity(result)
    print(f'Журнал применённых миграций сверен с выпуском ({driver}).')


def verify_system_release(application):
    if not (application / 'database/data/occupations/lpk/catalog.json').is_file():
        raise ValueError('В выпуске отсутствует каталог LPK.')
    print('Проверяю локальные источники профессий, переводы, значки и изображения в составе выпуска.')
    with tempfile.TemporaryDirectory(prefix='jobboard-preflight-') as name:
        environment = {key: value for key, value in os.environ.items() if not key.startswith('DEPLOY_FTP_')}
        folder = Path(name)
        environment.update({
            'APP_ENV': 'production', 'APP_DEBUG': 'false', 'APP_KEY': 'base64:' + base64.b64encode(token_bytes(32)).decode(),
            'DB_CONNECTION': 'sqlite', 'DB_DATABASE': ':memory:', 'DB_URL': '', 'LARAVEL_STORAGE_PATH': name,
            'CACHE_STORE': 'array', 'QUEUE_CONNECTION': 'sync', 'SESSION_DRIVER': 'array', 'LOG_CHANNEL': 'null',
            **{f'APP_{key}_CACHE': str(folder / f'{key.lower()}.php') for key in ('CONFIG', 'SERVICES', 'PACKAGES', 'ROUTES', 'EVENTS')},
        })
        result = subprocess.run([os.environ.get('PHP_BIN', 'php'), str(TOOLS / 'verify-system-release.php')],
                                cwd=application, env=environment, capture_output=True, check=False)
        if result.returncode:
            detail = (result.stderr or result.stdout).decode(errors='replace').strip()[:450]
            raise ValueError(f'Выпуск не прошёл предварительную проверку справочников: {detail}')
        report = json.loads(result.stdout)
        if not all(report.get(key, 0) > 0 for key in ('languages', 'occupations', 'avatars', 'scenes')):
            raise ValueError('В выпуске отсутствуют обязательные справочники.')
        print('Языков {languages}, профессий ESCO {occupations}, аватаров {avatars}, изображений {scenes}.'.format(**report))


def verify_occupations(receipt, directory):
    catalog = (directory / 'occupations/lpk/catalog.json').read_bytes()
    source = json.loads(catalog)
    expected = {'categories': len(source['categories']), 'subcategories': len(source['subcategories']),
                'professions': len(source['occupations'])}
    locales = json.loads((directory / 'system/locales.json').read_text(encoding='utf-8'))['locales']
    if not isinstance(receipt, dict) or receipt.get('sha256') != sha256(catalog).hexdigest():
        raise ValueError('Сервер не подтвердил версию каталога профессий выпуска.')
    coverage = receipt.get('coverage')
    if not isinstance(coverage, dict) or set(locales) - coverage.keys() or not all(row == expected for row in coverage.values()):
        raise ValueError('Сервер не подтвердил полноту переводов каталога профессий.')
    print('Проверен LPK. Категорий {categories}, подкатегорий {subcategories}, профессий {professions}, '
          'языков {languages}, названий {total}.'.format(**expected, languages=len(coverage), total=len(coverage) * sum(expected.values())))


def seed_release(remote, url, inventory, data_directory=None):
    count, digest = inventory
    body = json.dumps({'migration_digest': digest}).encode()
    result = send_data(remote, url, body, seed_system=True)
    if result.get('complete') is not True:
        raise ValueError('Сервер остановил системное заполнение. Этап {}, код {}.'.format(result.get('phase'), result.get('issue')))
    if result.get('migration_digest') != digest or result.get('applied_release_migrations') != count:
        raise ValueError('Журнал применённых миграций не соответствует выпуску.')
    if result.get('system_seeded') is not True:
        raise ValueError('Сервер не подтвердил системное заполнение.')
    driver = verify_integrity(result)
    counts = result.get('system_counts')
    labels = {'active_languages': 'активных языков', 'references': 'справочных записей',
              'professions': 'профессий', 'published_policies': 'опубликованных документов'}
    if not isinstance(counts, dict) or set(counts) != labels.keys() or any(type(value) is not int or value < 0 for value in counts.values()):
        raise ValueError('Сервер вернул неполные показатели системного заполнения.')
    verify_occupations(result.get('lpk'), data_directory or TOOLS.parents[1] / 'database/data')
    print(f'Системное заполнение завершено. Целостность {driver} и внешние ключи проверены.')
    print('На сервере: ' + ', '.join(f'{label} — {counts[key]}' for key, label in labels.items()) + '.')
    return result


def record_groups(tables):
    """Keep a job, its taxonomy and skill priorities in one transaction on the receiver."""
    details = {}
    for table, field in (('job_form_details', 'job_id'), ('job_skill', 'job_listing_id')):
        for row in tables.get(table) or []:
            details.setdefault(row[field], []).append((table, row))
    for table in load_registry():
        if table in ('job_form_details', 'job_skill'):
            continue
        for row in tables.get(table) or []:
            children = details.pop(row['id'], []) if table == 'job_listings' else []
            yield [(table, row), *children]
    if details:
        raise ValueError('В передаче найдены данные профессии или навыки без вакансии.')


def plan_chunks(payload):
    """Split the transfer in dependency order. A record always travels with its own files."""
    overhead = len(encode({key: payload.get(key) for key in ('source', 'geography', 'avatars', 'lookups')}))
    chunks, tables, files, size, count = [], {}, {}, overhead, 0
    for group in record_groups(payload['tables']):
        paths = {path for table, row in group for path in linked_files(table, row) if path in payload['files']}
        row_size = sum(len(encode(row)) for _, row in group)

        def cost(present):
            return row_size + sum(len(path.encode()) + len(payload['files'][path]) + 8
                                  for path in paths if path not in present)

        if count and (size + cost(files) > CHUNK_BYTES or count + len(group) > CHUNK_ROWS):
            chunks.append({'tables': tables, 'files': files})
            tables, files, size, count = {}, {}, overhead, 0
        if overhead + cost({}) > MAX_PAYLOAD - CARRIED_IDS_RESERVE:
            raise ValueError(f'Запись таблицы {group[0][0]} с вложениями не помещается в одну передачу.')
        size += cost(files)
        count += len(group)
        for table, row in group:
            tables.setdefault(table, []).append(row)
        files.update({path: payload['files'][path] for path in sorted(paths)})
    if count:
        chunks.append({'tables': tables, 'files': files})
    return chunks


def prepare_data(project, source, url, application=None):
    payload, unsupported = collect_data(project, source, url, application)
    chunks = plan_chunks(payload)
    size = sum(len(encode(chunk)) for chunk in chunks) / (1024 * 1024)
    print(f'Передача разделена на запросы: {len(chunks)}, всего {size:.1f} МиБ.')
    return payload, unsupported, chunks


def send_stage(remote, url, body):
    """Send one request. Every stage is safe to repeat."""
    try:
        result = send_data(remote, url, body)
    except (TimeoutError, ConnectionError, HTTPException, URLError) as error:
        if isinstance(error, HTTPError) and error.code not in (408, 429, 502, 503, 504):
            raise
        print('Сервер не подтвердил передачу. Безопасно повторяю запрос.')
        result = send_data(remote, url, body)
    if result.get('issue') == 'sqlite-busy':
        print('SQLite занята другой операцией. Повторяю запрос.')
        result = send_data(remote, url, body)
    if not result.get('complete'):
        phase = result.get('phase', 'unknown')
        issue = result.get('issue', 'unknown')
        raise ValueError(f'Сервер остановил синхронизацию. Этап {phase}, код {issue}.')
    return result


def sync_data(remote, project, url, data, code=None):
    """`code` is the application that was published; the report stays in the project."""
    payload, unsupported, chunks = data
    code = code or project
    if remote.file(f'jobboard/database/migrations/{SYNC_MIGRATION}') is None:
        migration = code / 'database/migrations' / SYNC_MIGRATION
        remote.put_bytes(f'jobboard/database/migrations/{SYNC_MIGRATION}', migration.read_bytes())
    names = sorted(path.stem for path in (code / 'database/migrations').glob('*_*.php'))
    expected_migrations = sha256('\n'.join(names).encode()).hexdigest()
    total = sum(map(len, payload['tables'].values()))
    report = project / '.unlazy/deploy-data/last-result.json'
    report.parent.mkdir(parents=True, exist_ok=True)
    summary = {'complete': False, 'inserted': 0, 'updated': 0, 'unchanged': 0, 'conflicts': 0, 'details': [],
               'records_sent': total, 'requests': [], 'unsupported_tables': unsupported,
               'excluded_tables': EXCLUDED_TABLES, 'catalog': payload.get('catalog') or {}}

    def save():
        report.write_text(json.dumps(summary, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')

    def timed(body):
        started = monotonic()
        result = send_stage(remote, url, body)
        summary['requests'].append({'bytes': len(body), 'seconds': round(monotonic() - started, 1),
                                    'server_ms': result.get('elapsed_ms'), 'peak_memory': result.get('peak_memory')})
        return result

    try:
        print('Применяю миграции и установочные каталоги на сервере.')
        prepared = timed(encode({'stage': 'prepare'}))
        if prepared.get('migration_digest') != expected_migrations:
            raise ValueError('Миграции рабочего сервера не прошли сверку.')
        summary['applied_release_migrations'] = prepared.get('applied_release_migrations')
        shared = {key: payload.get(key) for key in ('source', 'geography', 'avatars', 'lookups')}
        carried = {}
        for number, chunk in enumerate(chunks, 1):
            body = encode({'stage': 'rows', **shared, 'ids': carried, **chunk})
            if len(body) > MAX_PAYLOAD:
                raise ValueError('Объём запроса превышает размер одной передачи.')
            result = timed(body)
            for key in ('inserted', 'updated', 'unchanged', 'conflicts'):
                summary[key] += result[key]
            summary['details'] += result.get('details') or []
            for table, mapping in (result.get('ids') or {}).items():
                carried.setdefault(table, {}).update(mapping)
            rows = sum(map(len, chunk['tables'].values()))
            print(f'  запрос {number}/{len(chunks)}: записей {rows}, файлов {len(chunk["files"])}, '
                  f'добавлено {result["inserted"]}, обновлено {result["updated"]}, без изменений {result["unchanged"]}, '
                  f'конфликтов {result["conflicts"]}, {summary["requests"][-1]["seconds"]} с.', flush=True)
            save()
        finished = timed(encode({'stage': 'finish', 'source': payload['source'],
                                 'tables': [table for table, rows in payload['tables'].items() if rows]}))
        verify_integrity(finished)
        summary.update({key: finished.get(key) for key in ('driver', 'checked', 'foreign_keys_valid', 'integrity_valid', 'available_roles',
                                                           'theme_published', 'linked_records')})
        summary['complete'] = True
    finally:
        save()
    print(f'Слияние завершено. Добавлено {summary["inserted"]}, обновлено {summary["updated"]}, '
          f'без изменений {summary["unchanged"]}, конфликтов {summary["conflicts"]}.')
    if summary['conflicts'] or unsupported:
        print(f'Безопасные изменения применены. Разбор остальных записей в {report.relative_to(project)}.')
        raise ValueError('Перенос требует разбора конфликтов или таблиц без правила.')
    if sum(summary[key] for key in ('inserted', 'updated', 'unchanged')) != total:
        raise ValueError('Число обработанных записей на сервере отличается от переданного.')
    linked = summary.get('linked_records') or {}
    short = [table for table, rows in payload['tables'].items() if rows and linked.get(table, 0) < len(rows)]
    if short:
        raise ValueError('На сервере не все записи получили связь с источником: ' + ', '.join(short) + '.')
    return summary
