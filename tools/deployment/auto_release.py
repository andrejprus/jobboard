"""Local release hooks for the JobBoard publisher. No CI or external build service."""
from datetime import datetime
import fcntl
import hashlib
from html import unescape
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile
from urllib.request import urlopen
from zoneinfo import ZoneInfo

ROOT = Path(__file__).resolve().parents[2]
CONTENT = Path('resources/js/modules/public/content')
WEB = CONTENT / 'changelog.lt.json'
MOBILE = CONTENT / 'changelog.mobile.lt.json'
MANIFEST = Path('resources/android/release.json')
APK = MANIFEST.with_name('jobboard.apk')
SITE = 'https://jobboard.prus.dev'


def git(*args):
    return subprocess.check_output(['git', *args], text=True).strip()


def run(*args):
    subprocess.run(args, check=True)


def require(condition, message):
    if not condition:
        raise ValueError(message)


def release_environment():
    env = os.environ.copy()
    env.setdefault('ANDROID_HOME', str(Path.home() / 'Library/Android/sdk'))
    if not env.get('JAVA_HOME'):
        homes = sorted(Path.home().glob('.gradle/jdks/*17*/jdk-17*/Contents/Home'))
        if homes:
            env['JAVA_HOME'] = str(homes[-1])
    return env


def entries(days):
    for day in days:
        for changes in day['sections'].values():
            yield from changes


def add_note(days, section, date, entry):
    day = next((item for item in days if item['date'] == date), None)
    if day is None:
        day = {'date': date, 'sections': {}}
        days.insert(0, day)
    day['sections'].setdefault(section, []).insert(0, entry)


def update_notes(website, mobile, previous, code, date):
    version = f'{code // 10}.{code % 10}'
    if not any(item['id'] not in previous for item in entries(website)):
        add_note(website, 'maintenance', date, {
            'id': f'website-publication-{code}', 'icon': 'website',
            'text': f'{date} paskelbėme svetainės atnaujinimą (leidimas {code}). '
                    'Jei svetainę buvote atvėrę anksčiau, atnaujinkite puslapį.',
        })
    number = re.compile(r'(?<![\d.])' + re.escape(version) + r'(?!\d|\.\d)')
    if not any(item['id'] not in previous and number.search(item['text'])
               for item in entries(mobile)):
        add_note(mobile, 'mobile', date, {
            'id': f'android-release-{code}', 'icon': 'smartphone',
            'text': f'Parengėme „Android“ programėlės {version} versiją. Atsisiųskite ją iš programėlės puslapio '
                    'ir atnaujinkite jau įdiegtą programėlę.',
        })


def check_apk(info):
    require(APK.is_file() and not APK.is_symlink() and APK.stat().st_size == info['bytes']
            and hashlib.sha256(APK.read_bytes()).hexdigest() == info['sha256'],
            'Подписанный APK не соответствует манифесту.')
    require(info['version'] == f"{info['code'] // 10}.{info['code'] % 10}", 'Неверный номер версии.')


def prepare():
    staged = git('diff', '--cached', '--name-only', '-z').split('\0')
    require('README.md' in staged, 'Обновите README.md перед выпуском.')
    require(not git('diff', '--name-only') and not git('ls-files', '--others', '--exclude-standard'),
            'Перед выпуском завершите изменения и добавьте их в индекс Git.')
    old = json.loads(git('show', 'HEAD:' + str(MANIFEST)))
    current = json.loads(MANIFEST.read_text())
    code = old['code'] + 1
    require(current['certificate'] == old['certificate'] and current['code'] in (old['code'], code),
            'Проверьте последовательность версий и подпись издателя.')
    archives = {file: json.loads(file.read_text()) for file in (WEB, MOBILE)}
    tracked = git('ls-tree', '--name-only', 'HEAD', '--', WEB, MOBILE).splitlines()
    previous = {entry['id'] for file in tracked
                for entry in entries(json.loads(git('show', 'HEAD:' + file)))}
    today = datetime.now(ZoneInfo('Europe/Vilnius')).date().isoformat()
    update_notes(archives[WEB], archives[MOBILE], previous, code, today)
    subprocess.run(['sh', 'tools/deployment/build-android-release.sh', str(code)], env=release_environment(), check=True)
    info = json.loads(MANIFEST.read_text())
    check_apk(info)
    require(info['code'] == code and info['certificate'] == old['certificate'], 'Неверная сборка Android.')
    for file, days in archives.items():
        file.write_text(json.dumps(days, ensure_ascii=False, indent=4) + '\n')
    run('node', 'tools/changelog/check.mjs')
    run('git', 'add', '--', MANIFEST, WEB, MOBILE)


def verify_live(info, revision=None):
    with urlopen(SITE + '/mobile-app/download', timeout=60) as response:
        require(response.status == 200 and response.read(info['bytes'] + 1) == APK.read_bytes(),
                'Сервер отдал другой APK.')
    for query, file in (('', WEB), ('?tab=mobile', MOBILE)):
        archive = json.loads(git('show', revision + ':' + str(file)) if revision else file.read_text())
        with urlopen(SITE + '/changelog' + query, timeout=30) as response:
            html = unescape(response.read().decode())
            require(response.status == 200 and archive[0]['date'] in html
                    and all(item['text'] in html for item in entries(archive[:1]) if '{appName}' not in item['text']),
                    'На сервере не подтверждён актуальный журнал ' + file.name)


def clean_head(commit):
    require(commit == git('rev-parse', 'HEAD') and git('branch', '--show-current') == 'main'
            and not git('status', '--porcelain'), 'Для публикации нужен чистый рабочий каталог текущего коммита main.')


def publish():
    commit = git('rev-parse', 'HEAD')
    clean_head(commit)
    info = json.loads(MANIFEST.read_text())
    check_apk(info)
    run('node', 'tools/changelog/check.mjs')
    run('npm', 'run', 'check:types')
    run('npm', 'run', 'check:navigation-actions')
    with tempfile.TemporaryDirectory(prefix='jobboard-publish-') as folder:
        release = Path(folder) / 'release'
        run('sh', 'tools/deployment/build-shared-release.sh', release)
        for file in (WEB, MOBILE, APK, MANIFEST):
            require((release / 'jobboard' / file).read_bytes() == file.read_bytes(), 'Не совпадает файл выпуска ' + str(file))
        clean_head(commit)
        run('./deploy.command', '--apply', '--release-dir', release, '--migrate')
        verify_live(info)
        plan = subprocess.check_output(['./deploy.command', '--dry-run', '--release-dir', release, '--migrate'], text=True)
        require('К загрузке 0 файлов (0.0 МиБ). К удалению 0 файлов.' in plan, 'Повторная сверка обнаружила отличия.')
    print('Публикация подтверждена. Проверены оба журнала и APK ' + info['version'] + '.')


def publisher_correction(previous, *, staged):
    # A broken publisher can block its own fix. Only accept a direct main successor
    # with a tooling correction, its tests, operator notes and signed release metadata.
    if not previous or os.environ.get('JOBBOARD_REPAIR_PUBLISHER') != previous:
        return False
    if git('rev-parse', 'HEAD' if staged else 'HEAD^') != previous:
        return False
    diff = ('--cached', previous) if staged else (previous, 'HEAD')
    paths = set(git('diff', '--name-only', *diff).splitlines())
    permitted = {str(WEB), str(MOBILE), str(MANIFEST), 'README.md', 'GATES.md', 'tools/execution/tasks.json'}
    return any(name.startswith('tools/deployment/installation') for name in paths) and all(
        name in permitted or name.startswith(('tools/deployment/', 'tests/deployment/')) for name in paths)


def execute(command):
    require(command in ('prepare', 'publish'), 'Допустимы prepare и publish.')
    require(git('branch', '--show-current') == 'main', 'Выпуск разрешён только в main.')
    state = Path(git('rev-parse', '--git-path', 'jobboard-release'))
    pending = state.with_suffix('.pending')
    with state.with_suffix('.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if command == 'prepare':
            if pending.exists():
                require(publisher_correction(pending.read_text(), staged=True),
                        'Не подтверждён прошлый выпуск. Сначала выполните npm run release:publish.')
                info = json.loads(git('show', 'HEAD:' + str(MANIFEST)))
                check_apk(info)
                verify_live(info, pending.read_text())
            prepare()
            return

        commit = git('rev-parse', 'HEAD')
        require(not pending.exists() or pending.read_text() == commit
                or publisher_correction(pending.read_text(), staged=False), 'Ожидает публикации другой коммит.')
        pending.write_text(commit)
        publish()
        pending.unlink()


if __name__ == '__main__':
    os.chdir(ROOT)
    try:
        command, = sys.argv[1:]
        execute(command)
    except (ValueError, KeyError, OSError, subprocess.CalledProcessError) as error:
        sys.exit(f'Выпуск остановлен. {error}')
