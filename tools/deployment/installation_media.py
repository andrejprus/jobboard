"""Transfer JobBoard attachments in bounded requests, then reconcile them after the data switch."""
import base64
import hashlib
import os
import re
import stat
from dataclasses import dataclass, field
from pathlib import Path
from typing import Optional


_REQUEST_LIMIT = 5 * 1024 * 1024
_BLOCK = 3 * 1024 * 1024
_COMPONENT = re.compile(r'[A-Za-z0-9][A-Za-z0-9_-]*')
_MEDIA = re.compile(r'[A-Za-z0-9][A-Za-z0-9_-]*\.(?:jpg|jpeg|png|webp|pdf|doc|docx|xlsx|csv|txt)', re.ASCII | re.I)
_RESUME = re.compile(r'[A-Za-z0-9][A-Za-z0-9_-]*\.html', re.ASCII | re.I)
_RECRUITMENT_JSON = re.compile(
    r'private/recruitment-documents/[1-9][0-9]*/(?:job|application|interview|task|scorecard|offer|talent_entry|report)/'
    r'[1-9][0-9]*/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\.json'
)
_CLASSES = {
    'avatars', 'career-avatars', 'career-certificates', 'career-covers', 'career-portfolio',
    'chat-attachments', 'company-documents', 'company-media', 'company-verification',
    'library-images', 'recruitment-documents', 'resumes', 'studio-media',
}
_UNSAFE = 'Небезопасный путь или тип файла в хранилище вложений.'
_CHANGED = 'Состав или содержимое локальных вложений изменилось во время переноса.'


@dataclass
class MediaPlan:
    root: Path = field(repr=False)
    files: dict = field(repr=False)
    size: int
    sha256: str
    verified: Optional[dict] = field(default=None, repr=False)
    selected: Optional[frozenset] = field(default=None, repr=False)

    @property
    def count(self):
        return len(self.files)


def _validate(name):
    parts = name.split('/')
    if (len(name) > 360 or parts[0] not in ('private', 'public') or len(parts) < 2
            or (parts[0] == 'private' and (len(parts) < 3 or parts[1] not in _CLASSES))
            or not all(_COMPONENT.fullmatch(part) for part in parts[:-1])
            or not (_MEDIA.fullmatch(parts[-1])
                    or _RECRUITMENT_JSON.fullmatch(name)
                    or (name.startswith('private/resumes/') and _RESUME.fullmatch(parts[-1])))):
        raise ValueError(_UNSAFE)


def _names(root, directory):
    with os.scandir(directory) as entries:
        for entry in entries:
            if entry.is_dir(follow_symlinks=False):
                if not _COMPONENT.fullmatch(entry.name):
                    raise ValueError(_UNSAFE)
                yield from _names(root, Path(entry.path))
            elif not entry.is_file(follow_symlinks=False):
                raise ValueError(_UNSAFE)
            elif entry.name not in ('.gitignore', '.DS_Store'):
                yield Path(entry.path).relative_to(root).as_posix()


def _blocks(root, name):
    _validate(name)
    path = root / name
    try:
        if path.resolve(strict=True) != path:
            raise ValueError(_UNSAFE)
        with os.fdopen(os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK), 'rb') as stream:
            attrs = os.fstat(stream.fileno())
            if not stat.S_ISREG(attrs.st_mode) or attrs.st_nlink != 1:
                raise ValueError(_UNSAFE)
            while True:
                block = stream.read(_BLOCK)
                if not block:
                    break
                yield block
    except OSError:
        raise ValueError('Не удалось прочитать локальное вложение.') from None


def plan_media(root: Path, *, paths=None) -> MediaPlan:
    selected = None if paths is None else frozenset(paths)
    root = Path(root).absolute()
    files = {}
    manifest = hashlib.sha256()
    total = 0
    try:
        if root.parts[-2:] != ('storage', 'app') or root.resolve(strict=True) != root or not root.is_dir():
            raise ValueError(_UNSAFE)
        for folder in ('private', 'public'):
            directory = root / folder
            if directory.is_symlink() or (directory.exists() and not directory.is_dir()):
                raise ValueError(_UNSAFE)
            if not directory.exists():
                continue
            names = _names(root, directory) if selected is None else (n for n in selected if n.startswith(folder + '/'))
            for name in sorted(names):
                digest = hashlib.sha256()
                size = 0
                for block in _blocks(root, name):
                    size += len(block)
                    digest.update(block)
                files[name] = (size, digest.hexdigest())
                total += size
                manifest.update(f'{name}\0{size}\0{digest.hexdigest()}\n'.encode('ascii'))
    except OSError:
        raise ValueError('Не удалось проверить локальное хранилище вложений.') from None
    if sum(len(name) + 3 for name in files) + 1024 > _REQUEST_LIMIT:
        raise ValueError('Список вложений превышает размер проверочного запроса.')
    if selected is not None and selected != files.keys():
        raise ValueError(_UNSAFE)
    return MediaPlan(root, files, total, manifest.hexdigest(), selected=selected)


def _pending(plan, rpc, resume):
    if not resume:
        yield from plan.files
        return
    rows = []
    for name, (_, digest) in plan.files.items():
        rows.append([name, digest])
        if len(rows) == 4096:
            yield from _missing(rows, rpc)
            rows = []
    if rows:
        yield from _missing(rows, rpc)


def _missing(rows, rpc):
    matches = rpc({'op': 'media-probe', 'files': rows}).get('matches')
    if not isinstance(matches, str) or len(matches) != len(rows) or set(matches) - {'1', '0'}:
        raise ValueError('Сервер не подтвердил состояние вложений.')
    for (name, _), matched in zip(rows, matches):
        if matched == '0':
            yield name


def _chunks(plan, names):
    for name in names:
        size, expected = plan.files[name]
        digest = hashlib.sha256()
        offset = 0
        for block in _blocks(plan.root, name):
            if offset + len(block) > size:
                raise ValueError(_CHANGED)
            digest.update(block)
            yield [name, expected, size, offset, base64.b64encode(block).decode('ascii')], len(block)
            offset += len(block)
        if offset != size or digest.hexdigest() != expected:
            raise ValueError(_CHANGED)
        if not size:
            yield [name, expected, 0, 0, ''], 0


def _send(rows, size, rpc):
    if rpc({'op': 'media-write', 'files': rows}) != {'chunks': len(rows), 'size': size}:
        raise ValueError('Сервер не подтвердил запись порции вложений.')


def _check(plan, result):
    if (result.get('count') != plan.count or result.get('size') != plan.size
            or result.get('sha256') != plan.sha256):
        raise ValueError('Контрольные суммы вложений на сервере не совпадают с локальными.')


def upload_media(plan, rpc, *, resume=False):
    """Write all files by default. Keep remote extras until the caller has switched data."""
    plan.verified = None
    rows = []
    size = encoded = 0
    for row, length in _chunks(plan, _pending(plan, rpc, resume)):
        # ASCII paths <= 360 bytes. Reserve space for the SHA, offsets and JSON envelope.
        cost = len(row[-1]) + 512
        if rows and (len(rows) >= 500 or encoded + cost > _REQUEST_LIMIT - 1024):
            _send(rows, size, rpc)
            rows = []
            size = encoded = 0
        rows.append(row)
        size += length
        encoded += cost
    if rows:
        _send(rows, size, rpc)
    result = rpc({'op': 'media-verify', 'paths': list(plan.files)})
    _check(plan, result)
    if (not isinstance(result.get('extra'), int) or result['extra'] < 0
            or not re.fullmatch('[a-f0-9]{64}', result.get('stale', ''))):
        raise ValueError('Сервер не подтвердил состав устаревших вложений.')
    if plan_media(plan.root, paths=plan.selected).sha256 != plan.sha256:
        raise ValueError(_CHANGED)
    plan.verified = result.copy()
    return result


def finish_media(plan, rpc):
    """Call only after switching the database. Reject concurrent file changes on either side."""
    if plan.verified is None:
        raise ValueError('Для очистки нужна завершённая проверка вложений.')
    if plan_media(plan.root).sha256 != plan.sha256:
        raise ValueError(_CHANGED)
    result = rpc({'op': 'media-finish', 'paths': list(plan.files), 'verified': plan.verified})
    _check(plan, result)
    if result.get('extra') != 0 or result.get('removed') != plan.verified['extra']:
        raise ValueError('Остались устаревшие вложения на сервере.')
    plan.verified = None
    return result
