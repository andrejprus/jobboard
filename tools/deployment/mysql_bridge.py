"""Verify the MariaDB release or reconcile a local SQLite source into private review."""
import argparse
import ftplib
import hashlib
import json
import os
import re
import secrets
import ssl
import subprocess
import time
from contextlib import suppress
from pathlib import Path
from urllib.parse import urlsplit
from urllib.request import build_opener, Request

from deployment_data import NoRedirect
from ftp_release import Remote, connection_settings

TOOLS = Path(__file__).resolve().parent


def render(host, token, body):
    source = (TOOLS / 'mysql-request.php').read_text()
    shared = (TOOLS / 'merge-release-data.php').read_text()
    imports = r'''use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
'''
    code = imports + shared[shared.index('function deploymentDataQuery('):shared.index('function deploymentDataSelect(')]
    for name in ['mysql-schema.php', 'mysql-transfer.php', 'mysql-review.php']:
        code += '\n' + (TOOLS / name).read_text().split('declare(strict_types=1);', 1)[1]
    return (source.replace('__HOST__', host)
            .replace('__EXPIRES_AT__', str(int(time.time()) + 240))
            .replace('__KEY_HASH__', hashlib.sha256(token.encode()).hexdigest())
            .replace('__BODY_HASH__', hashlib.sha256(body).hexdigest())
            .replace('/* __OPERATIONS__ */', code)).encode()


def request(remote, origin, payload):
    host = urlsplit(origin).hostname
    if not host or not re.fullmatch('[a-z0-9.-]+', host) or origin != 'https://' + host:
        raise ValueError('Нужен основной адрес HTTPS.')
    token = secrets.token_hex(32)
    name = 'jobboard-stage-' + secrets.token_hex(16) + '.php'
    body = json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode()
    if len(body) > 6 * 1024 * 1024:
        raise ValueError('Превышен размер порции.')
    remote.put_bytes(name, render(host, token, body))
    try:
        action = Request(origin + '/' + name, method='POST', data=body, headers={
            'X-JobBoard-Release-Key': token, 'Content-Type': 'application/json',
        })
        with build_opener(NoRedirect()).open(action, timeout=220) as response:
            if response.geturl() != action.full_url or response.status != 200:
                raise ValueError('Неожиданный ответ моста.')
            result = json.load(response)
    finally:
        with suppress(ftplib.error_perm):
            remote.delete(name)
    if result.get('ok') is not True:
        raise ValueError('Операция остановлена: ' + str(result)[:320])
    return result['result']


def reconcile(remote, origin):
    env = {k: v for k, v in os.environ.items() if not k.startswith(('DEPLOY_FTP_', 'JOBBOARD_MYSQL_'))}
    source = os.environ['DEPLOY_FTP_DATA_SOURCE']
    with subprocess.Popen(['php', str(TOOLS / 'mysql-local.php')], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                          text=True, encoding='utf-8', env=env) as local:
        try:
            for number, line in enumerate(local.stdout, 1):
                group = json.loads(line)
                if group.get('complete') is True:
                    if local.wait(timeout=30) != 0:
                        break
                    resolved = request(remote, origin, {'action': 'resolve', 'source': source})
                    print(json.dumps(resolved))
                    print(json.dumps(group))
                    return
                result = request(remote, origin, {'action': 'review', 'source': source, 'groups': group['groups']})
                if number % 10 == 0:
                    print('Проверено порций:', number, flush=True)
                local.stdin.write(json.dumps(result) + '\n')
                local.stdin.flush()
        finally:
            if local.poll() is None:
                local.terminate()
    raise ValueError('Нет полного подтверждения локальной сверки.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('origin')
    parser.add_argument('operation', choices=['verify', 'reconcile', 'feeds-probe', 'refresh-config', 'uzt-probe', 'uzt-status', 'uzt-sync', 'demo-plan', 'demo-remove'])
    parser.add_argument('--confirmation')
    args = parser.parse_args()
    if args.operation == 'demo-remove' and not re.fullmatch('[a-f0-9]{64}', args.confirmation or ''):
        parser.error('Требуется подтверждённая сумма плана удаления.')
    host, user, mode, port, directory, password = connection_settings()
    if mode != 'ftps':
        raise ValueError('Требуется FTPS.')
    with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=240) as ftp:
        ftp.connect(host, port)
        ftp.login(user, password)
        ftp.prot_p()
        ftp.cwd(directory)
        remote = Remote(ftp, direct=True)
        with remote.lock():
            if args.operation == 'reconcile':
                return reconcile(remote, args.origin)
            result = request(remote, args.origin, {'action': args.operation, 'confirmation': args.confirmation})
            if result.get('complete') is not True:
                raise ValueError('Нет полного подтверждения проверки.')
            if args.operation == 'refresh-config':
                if args.origin != 'https://jobboard.prus.dev' or not re.fullmatch('[a-f0-9]{64}', result.get('token', '')):
                    raise ValueError('Не удалось получить ключ обновления.')
                target = Path.home() / '.config' / 'jobboard' / 'refresh.curl'
                target.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
                with target.with_suffix('.tmp').open('x') as out:
                    os.fchmod(out.fileno(), 0o600)
                    out.write('header = "Authorization: Bearer ' + result['token'] + '"\n')
                    out.write('header = "Accept: application/json"\nrequest = "POST"\n')
                    out.write('fail-with-body\nsilent\nshow-error\nmax-time = 900\n')
                target.with_suffix('.tmp').replace(target)
                print(target)
                return
            print(json.dumps(result, ensure_ascii=False))


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, ftplib.Error, KeyError) as error:
        raise SystemExit(str(error))
