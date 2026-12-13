#!/bin/sh
set -eu
cd "$(dirname "$0")/../.."
sign="$HOME/.android/jobboard-signing"
tools="${ANDROID_HOME:?}/build-tools/36.0.0"
test -r "$sign/release.p12" && test -r "$sign/password" || { echo 'Нет ключа подписи JobBoard' >&2; exit 1; }
build=android/app/build/outputs/apk/release
apk="$build/jobboard.apk"
trap 'rm -f "$apk" "$build/app-release-unsigned.apk"' EXIT
if [ "$#" -gt 0 ]; then
    case "$1" in ''|*[!0-9]*) exit 2 ;; esac
    set -- "-PjobboardReleaseCode=$1"
fi
android/gradlew -p android :app:verifyMobileVersion :app:assembleRelease "$@"
"$tools/apksigner" sign --ks "$sign/release.p12" --ks-key-alias jobboard --ks-pass "file:$sign/password" \
    --v4-signing-enabled false --out "$apk" "$build/app-release-unsigned.apk"
"$tools/zipalign" -c 4 "$apk"
python3 - "$tools" "$apk" <<'PY'
import hashlib, json, os, re, subprocess, sys
from pathlib import Path
sdk, apk = map(Path, sys.argv[1:])
cert = subprocess.check_output([sdk/'apksigner','verify','--verbose','--print-certs',apk],text=True)
info = subprocess.check_output([sdk/'aapt','dump','badging',apk],text=True)
package = re.match(r"package: name='dev\.prus\.jobboard' versionCode='(\d+)' versionName='([0-9.]+)'", info)
signers = re.findall(r'Signer #\d+ certificate SHA-256 digest: ([0-9a-f]{64})',cert)
if not package or 'application-debuggable' in info or 'Android Debug' in cert or len(signers)!=1 or "sdkVersion:'28'" not in info:
    raise SystemExit('Неверные параметры выпуска')
major, minor = divmod(int(package[1]), 10)
if major < 1 or package[2] != f'{major}.{minor}':
    raise SystemExit('Версия Android не соответствует коду выпуска')
folder = Path('resources/android')
folder.mkdir(exist_ok=True)
manifest = folder/'release.json'
if manifest.exists():
    previous = json.loads(manifest.read_text())
    if previous['certificate'] != signers[0] or int(package[1]) < previous['code']:
        raise SystemExit('Подпись изменилась или номер версии ниже опубликованного')
data = dict(version=package[2], code=int(package[1]), certificate=signers[0],
            bytes=apk.stat().st_size, sha256=hashlib.sha256(apk.read_bytes()).hexdigest())
os.replace(apk, folder/'jobboard.apk')
temporary = manifest.with_suffix('.tmp')
temporary.write_text(json.dumps(data, indent=2)+'\n')
temporary.replace(manifest)
# Only build products in the managed Android output directories belong to this publisher.
for root in (folder, Path('android/app/build/outputs/apk')):
    for old in root.rglob('*.apk'):
        if old != folder/'jobboard.apk' and old.is_file():
            old.unlink()
print('ANDROID RELEASE SIGNED', data['version'])
PY
