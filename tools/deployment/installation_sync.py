"""Authenticated, single-use requests for an explicit full JobBoard installation transfer."""
from contextlib import suppress
from dataclasses import dataclass, field
import os
import subprocess
import zlib
from ftplib import error_perm
from hashlib import sha256
from pathlib import Path
from secrets import token_hex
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


def request_source(host, key, body, bulk=False):
    source = (TOOLS / 'installation-request.php').read_text(encoding='utf-8')
    declarations = []
    shared = (TOOLS / 'merge-release-data.php').read_text(encoding='utf-8')
    imports = set()
    for name in ['installation-records.php', 'installation-media.php', 'installation-apply.php', 'installation-workspace.php',
                 'installation-compare.php', 'installation-write.php', 'installation-publish.php']:
        path = TOOLS / name
        part = path.read_text(encoding='utf-8').split('declare(strict_types=1);', 1)[1]
        imports.update(re.findall(r'^use [^;]+;', part, re.M))
        declarations.append(re.sub(r'^use [^;]+;', '', part, flags=re.M))
    imports.update({r'use Illuminate\Database\Eloquent\Builder;', r'use Illuminate\Database\Eloquent\Model;'})
    declarations.insert(0, '\n'.join(sorted(imports)))
    declarations.append(shared[shared.index('function deploymentDataQuery('):shared.index('function deploymentDataSelect(')])
    declarations.append(shared[shared.index('function deploymentDataJson('):shared.index('function deploymentDataQuery(')])
    declarations.append(shared[shared.index('function deploymentAccountPreferences('):shared.index('function deploymentDataRow(')])
    return (source.replace('__HOST__', host)
            .replace('__BULK__', 'yes' if bulk else 'no')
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


def send_request(remote, origin, operation, body):
    host = urlsplit(origin).hostname
    if not host or not re.fullmatch('[a-z0-9.-]+', host) or origin != 'https://' + host:
        raise ValueError('Операция доступна только на основном HTTPS-адресе сайта.')
    key = token_hex(32)
    name = 'jobboard-stage-' + uuid4().hex + '.php'
    remote.put_bytes(name, request_source(host, key, body, operation == 'apply').encode())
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


@dataclass
class Source:
    origin: str
    environment: dict = field(repr=False)
    media: object = field(repr=False)
    manifest: dict = field(default_factory=dict, repr=False)
    geography: dict = field(default_factory=dict, repr=False)

    def read(self, op, **args):
        env = {k: v for k, v in os.environ.items() if not k.startswith('DEPLOY_FTP_')}
        env.update(self.environment)
        payload = encode(dict(op=op, destination=self.origin, **args))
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
        self.geography = self.read('geography')
        users = self.manifest['tables']['users']['count']
        if users == 0:
            raise ValueError('Неожиданный состав учётных записей.')
        print('Сайт.', 'Таблиц для замены', len(self.manifest['tables']),
              'вложений', self.media.count, 'байт', self.media.size)

    def transfer(self):
        details = {'geography': self.geography} if self.geography else {}
        return self.read('transfer', manifest=self.manifest, names=list(self.manifest['tables']), **details)


def prepare_installation(project, origin):
    if origin != 'https://jobboard.prus.dev' or project.resolve() != TOOLS.parents[1]:
        raise ValueError('Замена разрешена только из рабочей установки JobBoard на jobboard.prus.dev.')
    db, url = local_data_source(project)
    if not db.is_file() or url != 'https://jobboard.test':
        raise ValueError('Не найдено локальное приложение https://jobboard.test.')
    source = Source(origin, {'DB_CONNECTION': 'sqlite', 'DB_URL': '', 'DB_DATABASE': str(db),
                             'APP_URL': url, 'LOG_CHANNEL': 'null'}, plan_media(project / 'storage/app'))
    source.inspect()
    print('Проверен поток данных, байт', len(source.transfer()))
    return source


def publish_installation(remote, source, resume=False):
    def rpc(payload):
        return request_site(remote, source.origin, payload)

    print('Заменяю данные сайта.')
    if rpc({'op': 'schema'})['schema'] != source.manifest['schema']:
        raise ValueError('Структура источника и назначения различается.')
    if source.geography != rpc({'op': 'geography'}):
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
    # Refresh counters and edited content immediately before the single atomic replacement.
    source.manifest = source.read('inspect')
    body = source.transfer()
    print('Переношу записи в транзакции. Сжатый поток, байт', len(body))
    response = send_request(remote, source.origin, 'apply', body)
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


def publish_workspace(remote, project, origin):
    """Align the paired portals and verify fresh reads without replacing the server installation."""
    if origin != 'https://jobboard.prus.dev' or project.resolve() != TOOLS.parents[1]:
        raise ValueError('Перенос доступен только из рабочей установки JobBoard на связанный сайт.')
    db, url = local_data_source(project)
    if not db.is_file() or url != 'https://jobboard.test':
        raise ValueError('Не найдена локальная установка JobBoard.')

    def rpc(payload):
        return request_site(remote, origin, payload)

    info = rpc({'op': 'publication-info'})
    source = Source(origin, {'DB_CONNECTION': 'sqlite', 'DB_URL': '', 'DB_DATABASE': str(db),
                             'APP_URL': url, 'LOG_CHANNEL': 'null'}, None)
    if not info.get('foreign_keys_valid') or not info.get('secure') or len(info.get('paired', {})) != 3:
        raise ValueError('Не подтверждены защищённое соединение, связи базы или вход по ролям.')
    args = {k: info[k] for k in ('paired', 'profiles', 'catalog')}
    args['identities'] = info['identities']
    data = source.read('workspace', **args)
    if data['schema'] != info['schema']:
        raise ValueError('Структура локальных данных и базы на сервере различается.')
    plan = plan_media(project / 'storage/app', paths=data.pop('paths'))
    rows = sum(map(len, data['tables'].values()))
    print(f'Проверяю {rows} записей и {plan.count} связанных файлов.')
    if info['space_available'] < plan.size:
        raise ValueError('На сервере недостаточно места для проверки и публикации вложений.')
    verified = upload_media(plan, rpc, resume=True)
    print('Вложения проверены. Сверяю записи и связи.')
    result = rpc(dict(op='publication-write', **data))
    if result.get('verified') != rows or not result.get('integrity'):
        raise ValueError('Не подтверждена запись всех данных.')
    current = source.read('workspace', **args)
    if set(current.pop('paths')) != plan.files.keys() or current != data:
        raise ValueError('Локальные записи изменились во время публикации. Повторите запуск.')
    if (rpc({'op': 'media-verify', 'paths': list(plan.files)}) != verified
            or plan_media(plan.root, paths=plan.selected).sha256 != plan.sha256):
        raise ValueError('Состав вложений изменился во время публикации.')
    check = rpc(dict(op='publication-compare', **current))
    changes = check['changes'] or {}
    if check['rows'] != rows or any(diff['missing'] or diff['fields'] for diff in changes.values()):
        raise ValueError('Повторное чтение обнаружило отличия в опубликованных записях.')
    if check.get('overview') is not True:
        raise ValueError('Сводка администратора или фильтры на сервере отличаются от локальных.')
    print('Сводка и фильтры администратора совпали для общих записей.')
    if changes.get('users', {}).get('extra'):
        print('Сохранены дополнительные регистрации на сервере:', changes['users']['extra'])
    print('Проверено записей', rows, 'добавлено', result['inserted'], 'обновлено', result['updated'],
          'сохранено дополнительных серверных записей', result['extra'])
    return result
