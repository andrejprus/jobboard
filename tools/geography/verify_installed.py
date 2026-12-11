"""Check the installed SQLite geography release through a read-only connection."""

import argparse
import subprocess
from pathlib import Path


DATA = Path(__file__).resolve().parents[2] / "database" / "data" / "geography"
VERIFIER = Path(__file__).with_name("verify-installed-eloquent.php")


def verify(database, data=DATA):
    subprocess.run(["php", str(VERIFIER), str(database.resolve()), str(data.resolve())], check=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("database", type=Path)
    parser.add_argument("--data", type=Path, default=DATA)
    options = parser.parse_args()
    try:
        verify(options.database, options.data)
    except subprocess.CalledProcessError as failure:
        raise SystemExit(failure.returncode) from None
