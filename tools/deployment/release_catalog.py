"""Include published editorial datasets only. Keep working files in the original tree."""
import hashlib
import json
from pathlib import Path
import shutil
import sys


def publish_data(source: Path, destination: Path) -> None:
    base = source / 'occupations/translations'
    published = {}

    def read(path):
        return json.loads(path.read_text(encoding='utf-8'))

    def include(path, meta):
        if not path.resolve().is_relative_to(base.resolve()) or path.is_symlink():
            raise ValueError(f'Некорректный путь перевода: {path.name}')
        published[path.relative_to(source)] = meta['sha256']

    for folder in (base, base / 'branches', base / 'notes'):
        manifest = folder / 'manifest.json'
        if folder.name == 'notes' and not manifest.is_file():
            continue
        for key, meta in read(manifest)['files'].items():
            include(folder / (key + '.txt' if folder.name == 'branches' else key), meta)
    for meta in read(source / 'company-management/nace-translations.json')['metadata'].values():
        if meta.get('file'):
            include(source / meta['file'], meta)

    def ignored(directory, names):
        current = Path(directory)
        return [name for name in names if name == '.DS_Store' or (
            current.is_relative_to(base) and name.endswith(('.tsv', '.txt'))
            and (current / name).relative_to(source) not in published)]

    shutil.copytree(source, destination, ignore=ignored)
    for path, digest in published.items():
        file = destination / path
        if not file.is_file() or hashlib.sha256(file.read_bytes()).hexdigest() != digest:
            raise ValueError(f'Перевод не совпадает с опубликованным манифестом: {path}')


if __name__ == '__main__':
    publish_data(Path(__file__).resolve().parents[2] / 'database/data', Path(sys.argv[1]))
