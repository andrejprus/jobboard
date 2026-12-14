import argparse
from base64 import b64encode
from contextlib import contextmanager, suppress
from dataclasses import dataclass
from datetime import datetime, timezone
import ftplib
import hashlib
from io import BytesIO
import json
import os
from pathlib import Path, PurePosixPath
import re
from secrets import token_bytes, token_hex
import ssl
import subprocess
import sys
import tempfile
from time import monotonic, time
from urllib.error import HTTPError
from urllib.parse import urlsplit
from urllib.request import Request, urlopen
from uuid import uuid4
from zipfile import ZIP_DEFLATED, ZipFile

from deployment_data import SIGN_IN_SITE, migrate_release, prepare_data, release_migrations, seed_release, sync_data, sync_sign_in, verify_system_release


# The publisher's own code. When it builds a release this is an exported commit; local data stays in the project.
SOURCE = Path(__file__).resolve().parents[2]
PROJECT = Path(os.environ.get('JOBBOARD_PUBLISHER_PROJECT') or SOURCE)
PINNED_COMMIT = os.environ.get('JOBBOARD_PUBLISHER_COMMIT')
MANIFEST = 'jobboard/.deploy-manifest.json'
VITE_MANIFEST = 'public_html/build/manifest.json'
LOCK = 'jobboard/.jobboard-deploy.lock'
RECOVERY_LOCK = 'jobboard/.jobboard-deploy-recovery.lock'
STAGING_FILE = f'{LOCK}/payload'
MAX_MANIFEST = 8 * 1024 * 1024
ERRORS = ftplib.all_errors + (ValueError, subprocess.CalledProcessError)
IMAGE_DIRECT_RULES = br'''Options -Indexes -MultiViews
RewriteEngine On
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteCond %{HTTP:x-xsrf-token} .
RewriteRule .* - [E=HTTP_X_XSRF_TOKEN:%{HTTP:X-XSRF-Token}]
RewriteRule ^\.well-known/acme-challenge/[A-Za-z0-9_-]+$ - [END]
RewriteRule ^robots\.txt$ index.php [END]
RewriteRule ^(?:jobboard-(?:check|stage)-[0-9a-f]{32}\.php|index\.php|favicon\.png|pwa/(?:jobboard-share|icon-512)\.png|build/.*)$ - [END]
RewriteRule ^deploy\.command(?:/|$) - [F,END,NC]
RewriteRule ^(?:\.|(?:app|bootstrap|config|database|docs|jobboard|lang|public_html|resources|routes|storage|vendor)(?:/|$)|artisan$|composer\.) - [F,END,NC]
RewriteRule ^$ index.php [END]
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [F,END]
RewriteRule ^ index.php [END]
'''
PREVIOUS_DIRECT_RULES = IMAGE_DIRECT_RULES.replace(br'RewriteRule ^robots\.txt$ index.php [END]' + b'\n', b'').replace(
    br'|pwa/(?:jobboard-share|icon-512)\.png|', br'|robots\.txt|',
)
LEGACY_DIRECT_RULES = PREVIOUS_DIRECT_RULES.replace(br'RewriteRule ^deploy\.command(?:/|$) - [F,END,NC]' + b'\n', b'')
APP_ROOTS = (
    'app/', 'config/', 'lang/', 'resources/', 'routes/', 'vendor/',
    'database/data/', 'database/factories/', 'database/migrations/', 'database/seeders/',
)
APP_FILES = frozenset((
    'artisan', 'composer.json', 'composer.lock', 'bootstrap/app.php',
    'bootstrap/providers.php',
))
PREVIOUS_STATIC_FILES = frozenset((
    'pwa/icon-512.png', 'pwa/jobboard-share.png', 'pwa/medeo.css', 'pwa/fonts/OFL.txt', 'pwa/fonts/MedeoSans.woff2',
    'pwa/fonts/MedeoSans-Italic.woff2', 'pwa/fonts/MedeoMono.woff2',
    'maps/world.webp', 'maps/vilnius.webp', 'maps/kaunas.webp', 'maps/klaipeda.webp',
    'maps/siauliai.webp', 'maps/panevezys.webp',
))
OFFLINE_STATIC_FILES = PREVIOUS_STATIC_FILES | {
    'service-worker.js', 'pwa/icon-192.png', 'pwa/icon-maskable-512.png', 'pwa/apple-touch-icon.png',
    'pwa/offline.css', 'pwa/offline.js',
}
LEGACY_SITE_FILES = OFFLINE_STATIC_FILES | {'pwa/wayfinder.svg', 'pwa/region-map.svg'}
RETIRED_ASSETS = frozenset(('pwa/offline.css', 'pwa/offline.js'))
STATIC_FILES = (LEGACY_SITE_FILES - RETIRED_ASSETS) | {'pwa/recovery.css'}
WEB_FILES = STATIC_FILES | {'.htaccess', 'index.php', 'favicon.png', 'robots.txt'}
PREVIOUS_STATIC_RULES = IMAGE_DIRECT_RULES.replace(
    br'pwa/(?:jobboard-share|icon-512)\.png',
    '|'.join(re.escape(path) for path in sorted(PREVIOUS_STATIC_FILES)).encode(),
)

def direct_rules(public_files):
    return IMAGE_DIRECT_RULES.replace(
        br'pwa/(?:jobboard-share|icon-512)\.png',
        '|'.join(re.escape(path) for path in sorted(public_files)).encode(),
    ).replace(br'^robots\.txt$ index.php', br'^(?:robots\.txt|manifest\.webmanifest)$ index.php')


OFFLINE_DIRECT_RULES = direct_rules(OFFLINE_STATIC_FILES)
LEGACY_SITE_RULES = direct_rules(LEGACY_SITE_FILES)
DIRECT_RULES = direct_rules(STATIC_FILES) + br'''<IfModule mod_headers.c>
    <Files "service-worker.js">
        Header set Cache-Control "no-cache"
    </Files>
</IfModule>
'''
# Existing remote manifests may still own these retired files. Accept it only for cleanup.
RETIRED_FILES = frozenset({'jobboard/docs/api-contracts/openapi.json'} | {'public_html/' + name for name in RETIRED_ASSETS})
REQUIRED_FILES = frozenset((
    'jobboard/app/Providers/AppServiceProvider.php', 'jobboard/bootstrap/app.php',
    'jobboard/composer.lock', 'jobboard/config/app.php', 'jobboard/routes/web.php',
    'jobboard/vendor/autoload.php',
    'public_html/.htaccess', 'public_html/index.php', VITE_MANIFEST,
    'public_html/service-worker.js', 'public_html/pwa/recovery.css',
))
RUNTIME_DIRS = (
    'jobboard/bootstrap/cache', 'jobboard/database', 'jobboard/storage/app/private',
    'jobboard/storage/app/public', 'jobboard/storage/framework/cache/data',
    'jobboard/storage/framework/sessions', 'jobboard/storage/framework/views', 'jobboard/storage/logs',
)


def managed(path):
    if not isinstance(path, str) or not path or '\\' in path or not path.isprintable():
        return False
    parts = path.split('/')
    if any(part in ('', '.', '..') for part in parts):
        return False
    root, _, name = path.partition('/')
    if root == 'public_html':
        allowed = name in WEB_FILES or name.startswith('build/')
    elif root == 'jobboard':
        allowed = name in APP_FILES or name.startswith(APP_ROOTS)
    else:
        return False
    return allowed and not any(
        part.lower().startswith(('.env', '.jobboard-', '.git'))
        or re.search(r'\.(?:sqlite[0-9]*|db)(?:$|[-.])', part, re.IGNORECASE)
        or (path != 'public_html/.htaccess' and part.lower().startswith(('.htaccess', '.user.ini', 'php.ini', '.htpasswd')))
        or part in ('.DS_Store', 'auth.json')
        for part in parts
    )


def vite_assets(document):
    assets = set()
    if not isinstance(document, dict) or not document:
        raise ValueError('Манифест Vite пуст или имеет неверную структуру.')
    for entry in document.values():
        if not isinstance(entry, dict) or not isinstance(entry.get('file'), str):
            raise ValueError('Манифест Vite содержит некорректную запись.')
        paths = [entry['file']]
        for key in ('assets', 'css'):
            items = entry.get(key, [])
            if not isinstance(items, list):
                raise ValueError('Манифест Vite содержит некорректный список ассетов.')
            paths.extend(items)
        for name in paths:
            if not isinstance(name, str) or not managed(f'public_html/build/{name}'):
                raise ValueError('Манифест Vite содержит путь за пределами ассетов выпуска.')
            assets.add(f'public_html/build/{name}')
    return assets


@dataclass(frozen=True)
class File:
    source: Path
    size: int
    digest: str


def release_files(root):
    files = {}
    for source in sorted(root.rglob('*')):
        name = source.relative_to(root).as_posix()
        if source.is_symlink() and (managed(name) or managed(f'{name}/release-file')):
            raise ValueError(f'В выпуске найдена символическая ссылка {name}.')
        if not managed(name):
            continue
        if source.is_file():
            digest = hashlib.sha256()
            with source.open('rb') as stream:
                for block in iter(lambda: stream.read(1024 * 1024), b''):
                    digest.update(block)
                files[name] = File(source, stream.tell(), digest.hexdigest())
    android = 'jobboard/resources/android/'
    if any(path.lower().endswith('.apk') and path != android + 'jobboard.apk' for path in files):
        raise ValueError('В пакете найден дополнительный APK.')
    if android + 'release.json' in files or android + 'jobboard.apk' in files:
        apk = files.get(android + 'jobboard.apk')
        if not apk or android + 'release.json' not in files:
            raise ValueError('Неполный выпуск Android.')
        info = json.loads(files[android + 'release.json'].source.read_text())
        if apk.digest != info.get('sha256') or apk.size != info.get('bytes'):
            raise ValueError('APK не соответствует подписанному выпуску.')
    missing = REQUIRED_FILES - files.keys()
    if missing:
        raise ValueError(f'Выпуск неполный. Отсутствуют {", ".join(sorted(missing))}.')
    vite_files = vite_assets(json.loads(files[VITE_MANIFEST].source.read_text(encoding='utf-8')))
    if vite_files - files.keys():
        raise ValueError('В выпуске отсутствуют ассеты из манифеста Vite.')
    return files


class Remote:
    def __init__(self, ftp, direct=False):
        self.ftp = ftp
        self.direct = direct
        self.listings = {}

    def path(self, path):
        root, _, child = path.partition('/')
        if self.direct and root in ('jobboard', 'public_html'):
            return child or '.'
        return path

    def entries(self, directory):
        directory = self.path(directory)
        if directory not in self.listings:
            if directory == '.':
                entries = self.ftp.mlsd()
            else:
                found = self.stat(directory)
                if found is None:
                    return {}
                if found.get('type') != 'dir':
                    raise ValueError(f'На сервере {directory} не является обычным каталогом.')
                entries = self.ftp.mlsd(directory)
            self.listings[directory] = dict(entries)
        return self.listings[directory]

    def stat(self, path):
        name = PurePosixPath(self.path(path))
        if name == PurePosixPath('.'):
            return {'type': 'dir'}
        return self.entries(name.parent.as_posix()).get(name.name)

    def ensure_dir(self, path):
        path = self.path(path)
        if path == '.':
            return
        found = self.stat(path)
        if found is not None:
            if found.get('type') != 'dir':
                raise ValueError(f'На сервере {path} не является обычным каталогом.')
            return
        parent = PurePosixPath(path).parent.as_posix()
        self.ensure_dir(parent)
        self.ftp.mkd(path)
        self.listings.pop(parent, None)

    def file(self, path):
        found = self.stat(path)
        if found is not None and found.get('type') != 'file':
            raise ValueError(f'На сервере {path} не является обычным файлом.')
        return found

    def read_file(self, path, limit=MAX_MANIFEST):
        if self.file(path) is None:
            return None
        data = BytesIO()

        def read(block):
            if data.tell() + len(block) > limit:
                raise ValueError(f'Превышен допустимый размер файла {path}.')
            data.write(block)

        self.ftp.retrbinary(f'RETR {self.path(path)}', read)
        return data.getvalue()

    def read_json(self, path):
        data = self.read_file(path)
        if data is None:
            return None
        try:
            document = json.loads(data)
        except (ValueError, UnicodeError) as error:
            raise ValueError(f'Повреждён манифест {path}.') from error
        if document is None:
            raise ValueError(f'Повреждён манифест {path}.')
        return document

    def put(self, path, stream, size, callback=None):
        path = self.path(path)
        staging = self.path(STAGING_FILE)
        parent = PurePosixPath(path).parent.as_posix()
        try:
            self.ensure_dir(parent)
            self.ftp.storbinary(f'STOR {staging}', stream, blocksize=256 * 1024, callback=callback)
            if self.ftp.size(staging) != size:
                raise ValueError('Размер на сервере отличается от локального.')
            self.ftp.rename(staging, path)
        except ERRORS as error:
            raise ValueError(f'Не удалось загрузить {path}. {error}') from error
        self.listings.pop(parent, None)

    def put_bytes(self, path, data):
        self.put(path, BytesIO(data), len(data))

    def delete(self, path):
        self.ftp.delete(self.path(path))

    def write_state(self, files, pending):
        payload = json.dumps({'version': 1, 'files': files, 'pending': sorted(pending)}, ensure_ascii=False).encode()
        if len(payload) > MAX_MANIFEST:
            raise ValueError('Манифест выпуска превышает разрешённый размер.')
        self.put_bytes(MANIFEST, payload)

    def lock_notice(self):
        """Describe an existing publication lock without touching it."""
        found = self.stat(LOCK)
        if found is None:
            return None
        changed = re.fullmatch(r'(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})(?:\.\d+)?', found.get('modify', ''))
        when = '{}-{}-{} {}:{}:{} UTC'.format(*changed.groups()) if changed else 'неизвестно когда'
        hint = f" Для проверки пустой блокировки старше суток укажите --recover-empty-lock {found['modify']}." if changed else ''
        return f'На сервере есть блокировка {LOCK}, изменена {when}. Проверьте, завершился ли прошлый выпуск.' + hint

    def check_empty_lock(self, expected):
        self.listings.clear()
        before = self.stat(LOCK)
        if not before or before.get('type') != 'dir' or before.get('modify') != expected:
            raise ValueError('Блокировка отсутствует или изменилась. Повторите проверку выпуска.')
        try:
            modified = datetime.strptime(expected.split('.')[0], '%Y%m%d%H%M%S').replace(tzinfo=timezone.utc)
        except ValueError as error:
            raise ValueError('Не удалось проверить время изменения блокировки.') from error
        if time() - modified.timestamp() < 24 * 3600:
            raise ValueError('С момента изменения блокировки прошло меньше суток.')
        if any(facts.get('type') not in ('cdir', 'pdir') for facts in self.entries(LOCK).values()):
            raise ValueError('В каталоге блокировки есть файлы. Автоматическое восстановление остановлено.')
        self.listings.clear()
        if self.stat(LOCK) != before:
            raise ValueError('Блокировка изменилась во время проверки.')

    @contextmanager
    def lock(self, recover=None):
        self.ensure_dir('jobboard')
        if recover:
            # Serialize stale-lock checks. A second recovery must not remove a newly acquired lock.
            try:
                self.ftp.mkd(self.path(RECOVERY_LOCK))
            except ftplib.error_perm as error:
                raise ValueError(f'Восстановление уже выполняется или нет доступа к {RECOVERY_LOCK}.') from error
            try:
                self.check_empty_lock(recover)
                self.ftp.rmd(self.path(LOCK))
                self.listings.clear()
                print('Снята проверенная пустая блокировка предыдущего выпуска.')
            finally:
                self.ftp.rmd(self.path(RECOVERY_LOCK))

        try:
            self.ftp.mkd(self.path(LOCK))
        except ftplib.error_perm as error:
            self.listings.clear()
            raise ValueError(f'Не удалось открыть блокировку {LOCK}. Проверьте права и другие запуски. '
                             f'{self.lock_notice() or ""}'.rstrip()) from error
        self.listings.clear()
        try:
            yield
        finally:
            deploy_failed = sys.exc_info()[0] is not None
            try:
                with suppress(ftplib.error_perm):
                    self.delete(STAGING_FILE)
                self.ftp.rmd(self.path(LOCK))
            except ftplib.all_errors:
                print(f'Проверьте серверный каталог блокировки {LOCK} перед повтором.', file=sys.stderr)
                if not deploy_failed:
                    raise


def report_lock(remote):
    notice = remote.lock_notice()
    if notice:
        print(notice, flush=True)


def previous_state(remote):
    document = remote.read_json(MANIFEST)
    if document is None:
        vite = remote.read_json(VITE_MANIFEST)
        return {}, vite_assets(vite) if vite is not None else set()
    if not isinstance(document, dict) or document.get('version') != 1:
        raise ValueError('Манифест предыдущего выпуска имеет неподдерживаемый формат.')
    def previously_managed(path):
        return isinstance(path, str) and (path in RETIRED_FILES or managed(path))

    files, pending = document.get('files'), document.get('pending')
    if not isinstance(files, dict) or not isinstance(pending, list) or not all(
        previously_managed(path) and isinstance(digest, str) and re.fullmatch(r'[0-9a-f]{64}', digest)
        for path, digest in files.items()
    ) or not all(previously_managed(path) for path in pending):
        raise ValueError('Манифест предыдущего выпуска содержит недопустимые файлы.')
    return files, set(pending)


def upload_order(path):
    late = {
        'jobboard/vendor/autoload.php': 2,
        'public_html/.htaccess': 3,
        'public_html/index.php': 4,
        VITE_MANIFEST: 5,
    }
    return late.get(path, int(path.startswith('jobboard/vendor/composer/'))), path


def make_plan(remote, files, web_root=False, *, force_upload=False):
    public = remote.stat('public_html')
    if not web_root and (public is None or public.get('type') != 'dir'):
        raise ValueError('FTP-аккаунту нужен доступ к каталогу домена, где виден public_html и может быть создан соседний закрытый jobboard.')
    old, pending = previous_state(remote)
    uploads = []
    start = reported = monotonic()
    for number, path in enumerate(sorted(files, key=upload_order), 1):
        now = monotonic()
        if now - reported >= 5:
            print(f'Сверено {number - 1} из {len(files)} файлов. Прошло {round(now - start)} с.')
            reported = now
        details = remote.file(path)
        if force_upload or old.get(path) != files[path].digest or details is None or details.get('size') != str(files[path].size):
            uploads.append(path)
    candidates = (old.keys() | pending) - files.keys()
    # Older, versioned APKs can predate the deployment manifest. Only the dedicated
    # publisher directory is managed here, never public uploads or user storage.
    android = 'jobboard/resources/android'
    if android + '/jobboard.apk' in files:
        for name, info in remote.entries(android).items():
            if (info.get('type') == 'file' and name != 'jobboard.apk' and '/' not in name
                    and name.lower().endswith('.apk') and managed(android + '/' + name)):
                candidates.add(android + '/' + name)
    obsolete = sorted(path for path in candidates if remote.file(path) is not None)
    return old, pending, uploads, obsolete


def public_router_status(remote):
    content = remote.read_file('.htaccess', limit=64 * 1024)
    if content not in (None, DIRECT_RULES, LEGACY_SITE_RULES, OFFLINE_DIRECT_RULES, PREVIOUS_STATIC_RULES, IMAGE_DIRECT_RULES, PREVIOUS_DIRECT_RULES, LEGACY_DIRECT_RULES):
        raise ValueError('В веб-корне уже есть собственные правила Apache. Согласуйте их перед публикацией.')
    return content


def read_https(url):
    try:
        response = urlopen(url, timeout=15)
    except HTTPError as error:
        response = error
    with response:
        if response.geturl() != url:
            raise ValueError('Проверочный HTTPS-запрос перенаправлен на другой адрес.')
        return response.code, response.read(4096)


def verify_web_root(remote, url, active_rules):
    print('Проверяю поддомен, PHP и закрытый каталог через HTTPS.')
    token = uuid4().hex
    filename = f'jobboard-check-{token}.php'
    probe = (
        '<?php header("Content-Type: application/json"); header("Cache-Control: no-store"); '
        f'echo json_encode(["token"=>"{token}","php"=>PHP_VERSION,'
        '"compatible"=>PHP_VERSION_ID >= 80500 && PHP_VERSION_ID < 90000,'
        '"sqlite"=>extension_loaded("pdo_sqlite"),"zip"=>extension_loaded("zip")]);'
    ).encode()
    remote.put_bytes(filename, probe)
    try:
        status, content = read_https(f'{url}/{filename}')
    finally:
        remote.delete(filename)
    try:
        result = json.loads(content)
    except (ValueError, UnicodeError) as error:
        raise ValueError(f'PHP-проверка по адресу {url} вернула HTTP {status} вместо ожидаемых данных.') from error
    if status != 200 or not isinstance(result, dict) or result.get('token') != token:
        raise ValueError(f'Выбранный FTP-каталог не соответствует {url}.')
    if not result.get('compatible') or not result.get('sqlite') or not result.get('zip'):
        raise ValueError(f'Поддомен использует PHP {result.get("php")}. Для запуска нужны PHP 8.5 или новее в ветке 8.x, SQLite и ZIP.')
    print(f'Поддомен использует PHP {result["php"]}.')
    if active_rules != DIRECT_RULES:
        remote.put_bytes('.htaccess', DIRECT_RULES)
    private_probe = f'{LOCK}/probe-{token}.txt'
    try:
        remote.put_bytes(private_probe, token.encode())
        try:
            status, content = read_https(f'{url}/{remote.path(private_probe)}')
            if status != 403 or token.encode() in content:
                raise ValueError('Apache должен вернуть 403 для закрытых файлов приложения. Публикация остановлена.')
        finally:
            remote.delete(private_probe)
    except ERRORS:
        if active_rules is None:
            remote.delete('.htaccess')
        elif active_rules != DIRECT_RULES:
            remote.put_bytes('.htaccess', active_rules)
        raise


class Progress:
    def __init__(self, count):
        self.count = count
        self.completed = 0
        self.start = monotonic()
        self.last = self.start
        self.path = ''
        self.terminal = sys.stdout.isatty()

    def transfer(self, _block):
        self.show()

    def show(self, force=False):
        now = monotonic()
        if not force and now - self.last < (0.25 if self.terminal else 2):
            return
        self.last = now
        elapsed = now - self.start
        remaining = self.count - self.completed
        if not remaining:
            eta = '00:00'
        elif self.completed < 3:
            eta = 'измеряем скорость'
        else:
            seconds = round(elapsed * remaining / self.completed)
            hours, seconds = divmod(seconds, 3600)
            minutes, seconds = divmod(seconds, 60)
            eta = f'{hours:02d}:{minutes:02d}:{seconds:02d}' if hours else f'{minutes:02d}:{seconds:02d}'
        line = f'Осталось файлов {remaining}/{self.count} · До конца загрузки {eta} · {self.path}'
        if self.terminal:
            print(f'\r\x1b[2K{line}', end='\n' if not remaining else '', flush=True)
        else:
            print(line, flush=True)


def content_digest(files, uploads):
    digest = hashlib.sha256()
    for path in uploads:
        digest.update(f'{path}\0{files[path].digest}\n'.encode('utf-8'))
    return digest.hexdigest()


def publish_bundle(remote, files, uploads, url, *, clean=False):
    print('Собираю архив для передачи выпуска.')
    remote_archive = f'{LOCK}/release.zip'
    runner_name = f'jobboard-stage-{uuid4().hex}.php'
    key = token_hex(32)
    with tempfile.TemporaryFile() as archive:
        with ZipFile(archive, 'w', compression=ZIP_DEFLATED, compresslevel=3) as bundle:
            for path in uploads:
                bundle.write(files[path].source, arcname=path)
        size = archive.tell()
        archive.seek(0)
        digest = hashlib.sha256()
        for block in iter(lambda: archive.read(1024 * 1024), b''):
            digest.update(block)
        archive.seek(0)

        sent = 0
        start = last_report = monotonic()

        def report(block):
            nonlocal sent, last_report
            sent += len(block)
            now = monotonic()
            if now - last_report >= 3 or sent == size:
                eta = round((now - start) * (size - sent) / sent)
                print(f'Архив отправлен на {sent * 100 // size}% · До конца передачи около {eta} с')
                last_report = now

        try:
            print(f'Передаю архив ({size / 1024**2:.1f} МиБ, {len(uploads)} файлов).')
            remote.put(remote_archive, archive, size, report)
            runner = (SOURCE / 'tools/deployment/extract-staged-release.php').read_text(encoding='utf-8')
            runner = runner.replace('__KEY_HASH__', hashlib.sha256(key.encode()).hexdigest())
            runner = runner.replace('__ARCHIVE_HASH__', digest.hexdigest())
            runner = runner.replace('__EXPIRES_AT__', str(int(time()) + 600))
            if clean:
                cleanup = (SOURCE / 'tools/deployment/clean-code.php').read_text().split('declare(strict_types=1);', 1)[1]
                runner = runner.replace('/* __CLEAN_CODE__ */', cleanup).replace("'__CLEAN_DIGEST__'", repr(content_digest(files, uploads)))
            remote.put_bytes(runner_name, runner.encode())
            print('Размещаю файлы в закрытых каталогах.')
            request = Request(f'{url}/{runner_name}', method='POST', headers={'X-JobBoard-Release-Key': key})
            progress = Progress(len(uploads))
            progress.path = 'размещение на сервере'
            complete = False
            with urlopen(request, timeout=120) as response:
                if response.geturl() != request.full_url:
                    raise ValueError('Адрес размещения выпуска неожиданно перенаправлен.')
                for line in response:
                    result = json.loads(line)
                    if 'error' in result:
                        raise ValueError(result['error'])
                    progress.completed = result['count']
                    complete = result.get('complete') is True
                    progress.show(force=complete)
            if not complete or progress.completed != len(uploads):
                raise ValueError('Сервер не подтвердил размещение всех файлов выпуска.')
            if result.get('content_sha256') != content_digest(files, uploads):
                raise ValueError('Контрольная сумма записанных файлов не совпала с выпуском.')
            if clean:
                if not result.get('removed'):
                    raise ValueError('Не подтверждено удаление прежнего кода.')
                print('Удалено файлов прежнего выпуска:', result['removed'])
            print(f'Проверены SHA-256 записанных файлов: {progress.completed}.')
        finally:
            for path in (runner_name, remote_archive):
                with suppress(ftplib.error_perm):
                    remote.delete(path)


def publish(remote, files, plan, bundle_url=None, *, clean=False):
    old, pending, uploads, obsolete = plan
    for directory in RUNTIME_DIRS:
        remote.ensure_dir(directory)
    if uploads or obsolete:
        # Invalidate checksums for every file we may overwrite before the first transfer.
        retained = {path: digest for path, digest in old.items() if path not in uploads}
        remote.write_state(retained, pending | set(uploads))
    if uploads and bundle_url:
        publish_bundle(remote, files, uploads, bundle_url, clean=clean)
    elif uploads:
        progress = Progress(len(uploads))
        try:
            for index, path in enumerate(uploads):
                progress.path = path
                progress.show(force=index == 0)
                file = files[path]
                with file.source.open('rb') as stream:
                    remote.put(path, stream, file.size, progress.transfer)
                progress.completed += 1
            progress.show(force=True)
        except BaseException:
            if progress.terminal:
                print()
            raise
    for number, path in enumerate(obsolete, 1):
        print(f'Удаление {number}/{len(obsolete)} · {path}')
        try:
            remote.delete(path)
        except ftplib.all_errors as error:
            raise ValueError(f'Не удалось удалить {path}. {error}') from error


def initialize_site(remote, release, url):
    settings_path = 'jobboard/.env'
    database_path = 'jobboard/database/database.sqlite'
    if remote.file(settings_path) is not None:
        return
    if remote.file(database_path) is not None or remote.file('public_html/index.php') is not None:
        raise ValueError('На сервере уже есть приложение или SQLite. Сохраните действующие настройки установки.')

    print('Готовлю конфигурацию и чистую SQLite для первого запуска.')
    key = 'base64:' + b64encode(token_bytes(32)).decode()
    # Resolve the same Laravel configuration as the site without copying local settings.
    app_name = subprocess.run([
        'php', '-r', "require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; "
        "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo config('app.name');",
    ], cwd=PROJECT, check=True, stdout=subprocess.PIPE, text=True).stdout
    config = {
        'APP_NAME': app_name, 'APP_ENV': 'production', 'APP_KEY': key, 'APP_DEBUG': 'false',
        'APP_URL': url, 'FRONTEND_URL': url, 'APP_LOCALE': 'en', 'APP_FALLBACK_LOCALE': 'en',
        'DB_CONNECTION': 'sqlite', 'SESSION_DRIVER': 'database', 'SESSION_SECURE_COOKIE': 'true',
        'SESSION_ENCRYPT': 'true', 'SANCTUM_STATEFUL_DOMAINS': urlsplit(url).netloc,
        'CACHE_STORE': 'database', 'QUEUE_CONNECTION': 'sync', 'MAIL_MAILER': 'log', 'LOG_LEVEL': 'warning',
    }
    with tempfile.TemporaryDirectory(prefix='jobboard-new-db-') as name:
        data = Path(name)
        database = data / 'database.sqlite'
        database.touch()
        environment = {key: value for key, value in os.environ.items() if not key.startswith('DEPLOY_FTP_')}
        environment.update({**config, 'DB_DATABASE': str(database), 'DB_URL': '', 'APP_CONFIG_CACHE': str(data / 'config.php')})
        for command in (('migrate', '--force'), ('db:seed', '--class=SystemSeeder', '--force')):
            subprocess.run(['php', 'artisan', *command], cwd=release / 'jobboard', env=environment, check=True)
        config['APP_NAME'] = json.dumps(app_name, ensure_ascii=False).replace('$', r'\$')
        encoded = ''.join(f'{name}={value}\n' for name, value in config.items()).encode()
        remote.put_bytes(settings_path, encoded)
        try:
            with database.open('rb') as stream:
                remote.put(database_path, stream, database.stat().st_size)
        except ERRORS:
            remote.delete(settings_path)
            raise


def setting(key, default=None):
    name = f'DEPLOY_FTP_{key}'
    value = os.getenv(name) or default
    if not value or not value.isprintable():
        raise ValueError(f'Задайте корректное значение {name}.')
    return value


def connection_settings():
    host = setting('HOST')
    user = setting('USER')
    mode = os.getenv('DEPLOY_FTP_MODE', 'ftps')
    port = int(setting('PORT', '21'))
    directory = setting('DIRECTORY')
    if mode not in ('ftps', 'ftp') or not 1 <= port <= 65535 or any(symbol in host for symbol in '/ @'):
        raise ValueError('Укажите имя FTP-сервера, порт от 1 до 65535 и режим ftps или ftp.')
    password = setting('PASSWORD')
    return host, user, mode, port, directory, password


def paired_workspace(args):
    return (args.web_root == SIGN_IN_SITE and args.migrate
            and not any(vars(args).get(flag) for flag in (
                'initialize', 'force_upload', 'clean_code', 'merge_data', 'data_only', 'replace_site', 'revision',
            )))


def require_workspace_main():
    def git(*args):
        return subprocess.check_output(['git', '-C', str(PROJECT), *args], text=True).strip()

    if git('branch', '--show-current') != 'main' or git('status', '--porcelain'):
        raise ValueError('Для сборки и публикации требуется чистый рабочий каталог main.')
    return git('rev-parse', 'HEAD')


def run(ftp, directory, release, args):
    recover = vars(args).get('recover_empty_lock')
    force_upload = vars(args).get('force_upload', False)
    if args.data_only:
        ftp.cwd(directory)
        remote = Remote(ftp, direct=True)
        active_rules = public_router_status(remote)
        report_lock(remote)
        if recover:
            remote.check_empty_lock(recover)
        application = release / 'jobboard' if release else PROJECT
        data = prepare_data(PROJECT, args.data_source, args.web_root, application)
        if args.dry_run:
            print('Предварительная проверка завершена. На сервере изменений нет.')
            return
        with remote.lock(recover):
            verify_web_root(remote, args.web_root, active_rules)
            sync_data(remote, PROJECT, args.web_root, data, application)
        return

    print('Проверяю состав выпуска и вычисляю контрольные суммы.')
    files = release_files(release)
    inventory = release_migrations(release) if args.migrate else None
    if inventory:
        print(f'Для сверки и применения подготовлены миграции выпуска: {inventory[0]}.')
    if args.seed_system:
        verify_system_release(release / 'jobboard')
        print('После сверки миграций будет выполнено системное заполнение базы на сервере.')
    ftp.cwd(directory)
    print(f'Проверяю файлы в каталоге сервера {ftp.pwd()}.')
    remote = Remote(ftp, direct=bool(args.web_root))
    active_rules = public_router_status(remote) if args.web_root else None
    if args.web_root:
        del files['public_html/.htaccess']
    report_lock(remote)
    if recover:
        remote.check_empty_lock(recover)
    if force_upload:
        print('Полная перезапись файлов выпуска, включая совпадающие с предыдущим манифестом.')
    clean = vars(args).get('clean_code', False)

    def plan_release():
        if not clean:
            return make_plan(remote, files, args.web_root, force_upload=force_upload)
        if not active_rules or remote.file('jobboard/.env') is None or 'jobboard/resources/android/jobboard.apk' not in files:
            raise ValueError('Для переустановки требуется настроенный сайт и полный выпуск с APK.')
        old, pending = previous_state(remote)
        # All code trees are scanned and replaced in the authenticated server handler.
        stale = sorted(path for path in (old.keys() | pending) - files.keys()
                       if not path.startswith(('public_html/build/', *('jobboard/' + tree for tree in APP_ROOTS)))
                       and path != 'public_html/.htaccess' and remote.file(path) is not None)
        print('Полная очистка каталогов кода перед установкой. Настройки и данные сохраняются.')
        return old, pending, sorted(files, key=upload_order), stale

    plan = plan_release()
    _, pending, uploads, obsolete = plan
    mib = sum(files[path].size for path in uploads) / (1024 * 1024)
    print(f'К загрузке {len(uploads)} файлов ({mib:.1f} МиБ). К удалению {len(obsolete)} файлов.')
    for path in obsolete:
        print(f'  удалить {path}')
    # Local data is read and size-checked before the first server write. The merge also applies the migrations,
    # so a failure here after the upload would leave the new code on the old schema.
    data = prepare_data(PROJECT, args.data_source, args.web_root, release / 'jobboard') if args.merge_data else None
    if args.dry_run:
        print('Предварительная проверка завершена. На сервере изменений нет.')
        return
    with remote.lock(recover):
        if plan_release() != plan:
            raise ValueError('Сервер изменился после проверки. Запустите публикацию заново.')
        bundle_url = None
        if args.web_root:
            if public_router_status(remote) != active_rules:
                raise ValueError('Правила Apache изменились после проверки. Запустите публикацию заново.')
            verify_web_root(remote, args.web_root, active_rules)
            if force_upload or len(uploads) >= 100:
                bundle_url = args.web_root
        if args.initialize:
            initialize_site(remote, release, args.web_root)
        publish(remote, files, plan, bundle_url, clean=clean)
        if args.migrate:
            migrate_release(remote, args.web_root, inventory)
        if args.seed_system:
            seed_release(remote, args.web_root, inventory, release / 'jobboard/database/data')
        if uploads or obsolete or pending:
            remote.write_state({path: file.digest for path, file in files.items()}, set())
        if args.merge_data:
            sync_data(remote, PROJECT, args.web_root, data, release / 'jobboard')
        if vars(args).get('replace_site'):
            from installation_sync import publish_installation
            publish_installation(remote, args.installation, resume=args.resume_site)
        if args.web_root:
            paired = sync_sign_in(remote, PROJECT, args.web_root)
            if paired:
                print('Доступ ко всем трём кабинетам из сети публикации подтверждён.')
            if paired_workspace(args):
                if not paired:
                    raise ValueError('Не подтверждена связь установок JobBoard.')
                from installation_sync import publish_workspace
                publish_workspace(remote, PROJECT, args.web_root)
    print(f'Публикация завершена. Загружено {len(uploads)} файлов, удалено {len(obsolete)}.')
    print('Проверьте сайт по HTTPS и выполните необходимые команды обслуживания через панель хостинга.')


def export_revision(revision, target, project=PROJECT):
    """Put a committed revision into an empty folder, so that unfinished local files are never published."""
    resolved = subprocess.run(['git', '-C', str(project), 'rev-parse', '--verify', '--quiet', '--end-of-options',
                               f'{revision}^{{commit}}'], capture_output=True, text=True, check=False)
    if resolved.returncode:
        raise ValueError('Указанная ревизия Git не найдена.')
    commit = resolved.stdout.strip()
    archive = subprocess.run(['git', '-C', str(project), 'archive', '--format=tar', commit], capture_output=True, check=True)
    target.mkdir()
    subprocess.run(['tar', '-x', '-f', '-', '-C', str(target)], input=archive.stdout, check=True)
    if (project / 'vendor').is_dir():
        (target / 'vendor').symlink_to(project / 'vendor', target_is_directory=True)
    return commit


def run_pinned(revision, arguments):
    """Run the whole publisher from the commit, so that edits made meanwhile cannot reach the server."""
    with tempfile.TemporaryDirectory(prefix='jobboard-revision-') as folder:
        source = Path(folder) / 'source'
        commit = export_revision(revision, source, PROJECT)
        print(f'Устанавливаю npm-зависимости ревизии {commit[:12]}.', flush=True)
        build_environment = {key: value for key, value in os.environ.items() if not key.startswith('DEPLOY_FTP_')}
        install = subprocess.run(['npm', 'ci', '--include=dev', '--no-audit', '--no-fund'],
                                 cwd=source, env=build_environment, check=False)
        if install.returncode:
            raise ValueError(f'Установка npm-зависимостей ревизии {commit[:12]} завершилась с кодом {install.returncode}.')
        environment = dict(os.environ, JOBBOARD_PUBLISHER_PROJECT=str(PROJECT), JOBBOARD_PUBLISHER_COMMIT=commit,
                           PYTHONDONTWRITEBYTECODE='1')
        return subprocess.run([sys.executable, str(source / 'tools/deployment/ftp_release.py'), *arguments],
                              env=environment, check=False).returncode


def main():
    parser = argparse.ArgumentParser(prog='deploy.command', description='Сборка и публикация JobBoard через FTP/FTPS.')
    options = parser.add_mutually_exclusive_group()
    options.add_argument('--dry-run', action='store_true', help='показать план без изменений на сервере')
    options.add_argument('--apply', action='store_true', help='публиковать, этот режим применяется по умолчанию')
    parser.add_argument('--release-dir', type=Path, help='использовать готовый каталог выпуска')
    parser.add_argument('--clean-code', action='store_true', help='переустановить каталоги приложения и сборку без удаления данных')
    parser.add_argument('--force-upload', action='store_true', help='передать все файлы выпуска поверх серверных без переноса локальной базы')
    parser.add_argument('--replace-site', action='store_true', help='заменить прикладные данные и вложения сайта локальными')

    parser.add_argument('--resume-site', action='store_true', help='продолжить --replace-site с проверкой переданных вложений')
    parser.add_argument('--recover-empty-lock', metavar='UTC', help='сверить время пустой блокировки старше суток, снять только с --apply')
    parser.add_argument('--revision', help='ревизия Git для сборки выпуска, по умолчанию HEAD')
    parser.add_argument('--web-root', metavar='HTTPS_URL', help='публиковать через FTP-аккаунт с корнем в веб-каталоге Apache')
    parser.add_argument('--initialize', action='store_true', help='создать настройки и новую SQLite для первого запуска')
    parser.add_argument('--migrate', action='store_true', help='применить миграции выпуска в существующей базе сервера')
    parser.add_argument('--seed-system', action='store_true', help='запустить системные сидеры после применения миграций на сервере')
    parser.add_argument('--merge-data', action='store_true', help='объединить локальные записи с данными сервера после загрузки кода')
    parser.add_argument('--data-only', action='store_true', help='объединить данные без публикации кода')
    args = parser.parse_args()
    password = None
    try:
        if args.clean_code and (not args.web_root or not args.force_upload or not args.migrate or args.replace_site
                                or args.initialize or args.merge_data or args.data_only or args.seed_system):
            raise ValueError('Для --clean-code укажите --force-upload --migrate и --apply или --dry-run без замены данных или посева.')
        if args.replace_site:
            if (not (args.apply or args.dry_run) or not args.migrate or args.seed_system or not args.release_dir
                    or args.force_upload == args.resume_site
                    or args.merge_data or args.data_only or args.initialize or args.revision):
                raise ValueError('Для --replace-site нужны --dry-run или --apply, --release-dir, '
                                 '--migrate и один из режимов --force-upload или --resume-site без посева и слияния.')
        elif args.resume_site:
            raise ValueError('Для --resume-site нужен явный --replace-site.')
        if args.force_upload and (not (args.apply or args.dry_run) or args.data_only or args.initialize or args.merge_data):
            raise ValueError('Для --force-upload укажите --dry-run или --apply без переноса данных. На сайте используйте --migrate.')
        if args.recover_empty_lock is not None and (not (args.apply or args.dry_run)
                or not re.fullmatch(r'\d{14}(?:\.\d+)?', args.recover_empty_lock)):
            raise ValueError('Для восстановления укажите отметку UTC из проверки и явный --dry-run или --apply.')
        if args.revision and args.release_dir:
            raise ValueError('--revision собирает новый выпуск: не указывайте --release-dir.')
        if args.seed_system and not args.migrate:
            raise ValueError('Для --seed-system укажите --migrate и --web-root.')
        if args.migrate and (not args.web_root or args.initialize or args.merge_data or args.data_only):
            raise ValueError('Для --migrate нужен --web-root без --initialize, --merge-data и --data-only.')
        if args.initialize and not args.web_root:
            raise ValueError('Для --initialize укажите также --web-root.')
        if (args.merge_data or args.data_only) and not args.web_root:
            raise ValueError('Для объединения данных укажите --web-root.')
        args.data_source = os.getenv('DEPLOY_FTP_DATA_SOURCE', 'jobboard-local')
        if args.web_root:
            args.web_root = args.web_root.rstrip('/')
            url = urlsplit(args.web_root)
            if url.scheme != 'https' or not url.hostname or url.username or url.password or url.path or url.query or url.fragment:
                raise ValueError('Для --web-root укажите HTTPS-адрес поддомена без вложенного пути.')
        # A release built here always comes from a commit: the working tree may hold unfinished work.
        main_commit = None
        if args.release_dir is None and not PINNED_COMMIT:
            if not paired_workspace(args):
                return run_pinned(args.revision or 'HEAD', sys.argv[1:])
            main_commit = require_workspace_main()
        host, user, mode, port, directory, password = connection_settings()
        if args.web_root and mode != 'ftps':
            raise ValueError('Публикация в веб-каталог Apache требует FTPS.')
        if args.replace_site:
            from installation_sync import prepare_installation
            args.installation = prepare_installation(PROJECT, args.web_root)
        tls = ssl.create_default_context() if mode == 'ftps' else None
        client = ftplib.FTP_TLS(context=tls, timeout=30) if tls else ftplib.FTP(timeout=30)
        with tempfile.TemporaryDirectory(prefix='jobboard-deploy-') as scratch:
            release = args.release_dir
            if release is None:
                print('Собираю production-выпуск JobBoard.')
                release = Path(scratch) / 'release'
                if PINNED_COMMIT:
                    print(f'Выпуск из ревизии {PINNED_COMMIT[:12]}. Незафиксированные файлы рабочего дерева не публикуются.')
                environment = {key: value for key, value in os.environ.items() if not key.startswith('DEPLOY_FTP_')}
                with tempfile.TemporaryFile() as log:
                    result = subprocess.run(
                        ['sh', str(SOURCE / 'tools/deployment/build-shared-release.sh'), str(release)],
                        cwd=SOURCE, env=environment, stdout=log, stderr=subprocess.STDOUT,
                    )
                    if result.returncode:
                        log.seek(max(0, log.tell() - 12_000))
                        print(log.read().decode(errors='replace'), file=sys.stderr)
                        raise ValueError(f'Сборка выпуска завершилась с кодом {result.returncode}.')
            if main_commit and require_workspace_main() != main_commit:
                raise ValueError('Во время сборки изменилась ревизия main.')
            print(f'Подключаюсь к {host}:{port} по {mode.upper()}.')
            with client as ftp:
                ftp.connect(host, port)
                ftp.login(user, password)
                if tls:
                    ftp.prot_p()
                ftp.set_pasv(True)
                run(ftp, directory, release, args)
    except (KeyboardInterrupt, EOFError):
        print('\nПубликация остановлена.', file=sys.stderr)
        return 130
    except ERRORS as error:
        message = str(error)
        if password:
            message = message.replace(password, '[пароль скрыт]')
        print(f'Ошибка публикации. {message}', file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
