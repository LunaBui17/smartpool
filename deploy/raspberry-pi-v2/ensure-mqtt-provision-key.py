#!/usr/bin/env python3
"""Add a stable encryption key to the private Compose env without printing it."""
import os
from pathlib import Path
import re
import secrets
import tempfile

path = Path(__file__).resolve().parent / '.env'
if os.geteuid() != 0 or path.is_symlink() or not path.is_file():
    raise SystemExit('Run as root with a regular existing .env file')
content = path.read_text()
matches = re.findall(r'^POOL_MQTT_PROVISION_KEY=(.*)$', content, re.M)
if matches:
    if len(matches) != 1 or not re.fullmatch(r'[a-f0-9]{64}', matches[0]):
        raise SystemExit('Invalid MQTT provision key in .env; inspect privately')
    raise SystemExit(0)
st = path.stat()
fd, name = tempfile.mkstemp(prefix='.env-mqtt-', dir=path.parent)
try:
    with os.fdopen(fd, 'w') as handle:
        handle.write(content.rstrip('\n') + '\nPOOL_MQTT_PROVISION_KEY=' + secrets.token_hex(32) + '\n')
        handle.flush()
        os.fsync(handle.fileno())
    os.chmod(name, 0o600)
    os.chown(name, st.st_uid, st.st_gid)
    os.replace(name, path)
finally:
    if os.path.exists(name):
        os.unlink(name)
print('MQTT enrollment encryption key ready; value not printed')
