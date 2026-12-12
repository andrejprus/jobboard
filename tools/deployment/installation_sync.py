"""Authenticated, single-use requests for an explicit full JobBoard installation transfer."""
from base64 import b64encode
from contextlib import suppress
from dataclasses import dataclass, field
import os
import subprocess
import tempfile
import zlib
from ftplib import error_perm
from hashlib import sha256
from pathlib import Path
from secrets import token_bytes, token_hex
from time import time
from urllib.parse import urlsplit
from urllib.request import build_opener, Request
from uuid import uuid4
import gzip
import json
import re

from deployment_data import NoRedirect, encode, local_data_source
from installation_media import plan_media, upload_media, finish_media

TOOLS = Path(__file__).resolve().parent


def request_source(host, key, body, bulk=False, preview=False):
    source = (TOOLS / 'installation-request.php').read_text(encoding='utf-8')
    declarations = []
    shared = (TOOLS / 'merge-release-data.php').read_text(encoding='utf-8')
    imports = set()
    for name in ['installation-records.php', 'installation-media.php', 'installation-apply.php']:
        path = TOOLS / name
        part = path.read_text(encoding='utf-8').split('declare(strict_types=1);', 1)[1]
        imports.update(re.findall(r'^use [^;]+;', part, re.M))
        declarations.append(re.sub(r'^use [^;]+;', '', part, flags=re.M))
    declarations.insert(0, '\n'.join(sorted(imports)))
    declarations.append('use Illuminate\\Database\\Eloquent\\Builder;\nuse Illuminate\\Database\\Eloquent\\Model;\n')
    declarations.append(shared[shared.index('function deploymentDataQuery('):shared.index('function deploymentDataSelect(')])
    return (source.replace('__HOST__', host)
            .replace('__BULK__', 'yes' if bulk else 'no')
            .replace('__PREVIEW__', 'yes' if preview else 'no')
            .replace('__EXPIRES_AT__', str(int(time()) + 240))
            .replace('__KEY_HASH__', sha256(key.encode()).hexdigest())
            .replace('__BODY_HASH__', sha256(body).hexdigest())
            .replace('/* __INSTALLATION__ */', '\n'.join(declarations)))


def request_site(remote, origin, payload):
    raw = encode(payload)
    if len(raw) >= 24 * 1024 * 1024:
        raise ValueError('Превышен размер порции данных.')
    body = gzip.compress(raw, compresslevel=2, mtime=0)
    if len(body) >= 10 * 1024 * 1024:
        raise ValueError('Превышен размер сжатой порции данных.')
    return send_request(remote, origin, payload['op'], body)


def send_request(remote, origin, operation, body, *, preview=False):
    host = urlsplit(origin).hostname
    if not host or not re.fullmatch('[a-z0-9.-]+', host) or origin != 'https://' + host:
        raise ValueError('Операция доступна только на основном HTTPS-адресе сайта.')
    key = token_hex(32)
    name = 'jobboard-stage-' + uuid4().hex + '.php'
    remote.put_bytes(name, request_source(host, key, body, operation == 'apply', preview).encode())
    try:
        request = Request(origin + '/' + name, method='POST', data=body, headers={
            'X-JobBoard-Release-Key': key, 'Content-Type': 'application/octet-stream',
        })
        with build_opener(NoRedirect()).open(request, timeout=300) as response:
            if response.geturl() != request.full_url or response.status != 200:
                raise ValueError('Неверный адрес ответа при переносе данных.')
            result = json.load(response)
    finally:
        with suppress(error_perm):
            remote.delete(name)
    if result.get('ok') is not True:
        raise ValueError('Сервер отклонил операцию ' + operation + ' ' + str(result)[:280])
    return result['result']


def preview_environment(folder, origin):
    root = Path(folder).absolute()
    marker = root / '.jobboard-preview-source'
    if (root.parent != Path(tempfile.gettempdir()).resolve() or root.resolve() != root
            or not re.fullmatch(r'jobboard-e2e-[\w-]+', root.name)
            or (root / '.jobboard-test-fixture').read_text() != 'browser\n'
            or any((root / p).is_symlink() for p in ('.jobboard-test-fixture', 'database.sqlite', 'storage', marker.name))
            or not marker.is_file() or marker.stat().st_mode & 0o077):
        raise ValueError('Ожидалась новая изолированная демонстрационная установка.')
    env = {
        'APP_ENV': 'testing', 'APP_DEBUG': 'false', 'APP_KEY': 'base64:' + b64encode(token_bytes(32)).decode(),
        'APP_URL': origin, 'DB_CONNECTION': 'sqlite', 'DB_URL': '', 'DB_DATABASE': str(root / 'database.sqlite'),
        'LARAVEL_STORAGE_PATH': str(root / 'storage'), 'SESSION_DRIVER': 'array', 'CACHE_STORE': 'array',
        'MAIL_MAILER': 'array', 'QUEUE_CONNECTION': 'sync', 'LOG_CHANNEL': 'null',
    }
    for key, name in [('CONFIG', 'config-cache'), ('ROUTES', 'route-cache'), ('EVENTS', 'events'),
                      ('PACKAGES', 'packages'), ('SERVICES', 'services')]:
        env['APP_' + key + '_CACHE'] = str(root / (name + '.php'))
    return env


@dataclass
class Source:
    root: Path
    origin: str
    preview: bool
    environment: dict = field(repr=False)
    media: object = field(repr=False)
    manifest: dict = field(default_factory=dict, repr=False)
    geography: dict = field(default_factory=dict, repr=False)

    def read(self, op, **args):
        env = {k: v for k, v in os.environ.items() if not k.startswith('DEPLOY_FTP_')}
        env.update(self.environment)
        payload = encode(dict(op=op, destination=self.origin, preview=self.preview, **args))
        # Never write an exported row or a database file to a staging directory.
        with subprocess.Popen(['php', str(TOOLS / 'installation-source.php')], env=env, cwd=TOOLS.parents[1],
                              stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE) as proc:
            proc.stdin.write(payload)
            proc.stdin.close()
            if op == 'transfer':
                compressor = zlib.compressobj(5, zlib.DEFLATED, 31)
                data = bytearray()
                for block in iter(lambda: proc.stdout.read(256 * 1024), b''):
                    data.extend(compressor.compress(block))
                data.extend(compressor.flush())
            else:
                data = proc.stdout.read()
            reason = proc.stderr.read().decode(errors='replace').strip()
            if proc.wait() or reason:
                if not re.fullmatch('[a-zA-Z0-9._ ]{1,130}', reason):
                    reason = 'Проверьте доступность локальной базы и состояние миграций.'
                raise ValueError('Проверка источника прервана. ' + reason)
        if op != 'transfer':
            return json.loads(data)
        if len(data) >= 63 * 1024 * 1024:
            raise ValueError('Размер сжатого потока превышает предел одного запроса установки.')
        return bytes(data)

    def inspect(self):
        self.manifest = self.read('inspect')
        if not self.preview:
            self.geography = self.read('geography')
        users = self.manifest['tables']['users']['count']
        if users == 0 or (self.preview and users != 3):
            raise ValueError('Неожиданный состав учётных записей.')
        print('Демонстрация.' if self.preview else 'Сайт.', 'Таблиц для замены', len(self.manifest['tables']),
              'вложений', self.media.count, 'байт', self.media.size)

    def transfer(self):
        details = {'geography': self.geography} if self.geography else {}
        return self.read('transfer', manifest=self.manifest, names=list(self.manifest['tables']), **details)


def prepare_installation(project, origin, fixture):
    if origin != 'https://jobboard.prus.dev' or project.resolve() != TOOLS.parents[1]:
        raise ValueError('Замена разрешена только из рабочей установки JobBoard на jobboard.prus.dev.')
    db, url = local_data_source(project)
    if not db.is_file() or url != 'https://jobboard.test':
        raise ValueError('Не найдено локальное приложение https://jobboard.test.')
    sources = [
        Source(fixture, origin, True, preview_environment(fixture, origin), plan_media(fixture / 'storage/app')),
        Source(project, origin, False, {'DB_CONNECTION': 'sqlite', 'DB_URL': '', 'DB_DATABASE': str(db),
                                       'APP_URL': url, 'LOG_CHANNEL': 'null'}, plan_media(project / 'storage/app')),
    ]
    for source in sources:
        source.inspect()
        print('Проверен поток данных, байт', len(source.transfer()))
    return sources


def publish_installation(remote, sources, resume=False):
    for source in sources:
        def rpc(payload):
            return request_site(remote, source.origin, dict(payload, preview=source.preview))

        print('Переношу демонстрацию.' if source.preview else 'Заменяю данные сайта.')
        if source.preview and not rpc({'op': 'preview-create'}).get('created'):
            raise ValueError('Не удалось подготовить отдельную демонстрацию.')
        if rpc({'op': 'schema'})['schema'] != source.manifest['schema']:
            raise ValueError('Структура источника и назначения различается.')
        if not source.preview and source.geography != rpc({'op': 'geography'}):
            source.geography = {}
            print('Обновляю весь справочник городов.')
            source.transfer()
        sent = 0

        def media_rpc(payload):
            nonlocal sent
            result = rpc(payload)
            if payload['op'] == 'media-write':
                previous = sent
                sent += result['size']
                if sent // 25000000 > previous // 25000000:
                    print('Передано вложений, байт', sent, 'из', source.media.size)
            return result

        receipt = upload_media(source.media, media_rpc, resume=resume)
        print('Все вложения сверены.', receipt['count'], 'устаревших', receipt['extra'])
        if not source.preview:
            # Refresh counters and edited content immediately before the single atomic replacement.
            source.manifest = source.read('inspect')
        body = source.transfer()
        print('Переношу записи в транзакции. Сжатый поток, байт', len(body))
        response = send_request(remote, source.origin, 'apply', body, preview=source.preview)
        del body
        if not response['verified'] or response['tables'] != len(source.manifest['tables']):
            raise ValueError('Сервер не подтвердил замену данных.')
        print('Записи сверены до фиксации.', response)
        if not rpc({'op': 'integrity'})['valid']:
            raise ValueError('Целостность записей не подтверждена.')
        actual = rpc({'op': 'manifest'})
        changed = [key for key, value in source.manifest['tables'].items() if actual['tables'].get(key) != value]
        if changed or actual['schema'] != source.manifest['schema']:
            raise ValueError('После записи изменились таблицы ' + ', '.join(changed))
        verified = finish_media(source.media, rpc)
        print('Записи и вложения проверены повторно. Удалено устаревших файлов', verified['removed'])
        if source.preview:
            settings = json.loads((source.root / '.jobboard-preview-source').read_text())
            if not rpc({'op': 'enable-preview', 'settings': settings}).get('ready'):
                raise ValueError('Демонстрация не активирована.')
            print('Изолированная демонстрация включена.')
