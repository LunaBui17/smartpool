#!/usr/bin/env python3
"""Root-only broker enrollment agent. Never writes credential material to logs."""
import fcntl
import json
import os
from pathlib import Path
import re
import subprocess
import time

ROOT = Path(__file__).resolve().parent
COMPOSE = ['docker', 'compose', '--ansi', 'never', '-f', str(ROOT/'compose.yaml'),
           '-f', str(ROOT/'compose.cloudflare.yaml')]


def invoke(args, *, secret=None):
    return subprocess.run(args, input=secret, stdin=subprocess.DEVNULL if secret is None else None,
                          capture_output=True, text=True, check=True, timeout=120)


def main():
    if os.geteuid() != 0:
        raise RuntimeError('Run MQTT enrollment agent as root')
    with open('/run/smartpool-mqtt-enrollment.lock', 'w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        while True:
            try:
                result = invoke(COMPOSE + ['exec', '-T', 'api', 'php',
                                           '/opt/smartpool/mqtt_enrollment_job.php', '--next'])
                job = json.loads(result.stdout)['job']
                if job:
                    device = job['device_id']
                    enrollment = job['enrollment_id']
                    password = job['password']
                    if not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._-]{0,63}', device) or \
                            not re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}', enrollment) or \
                            not re.fullmatch(r'[a-f0-9]{64}', password):
                        raise ValueError('Invalid enrollment job')
                    invoke(['python3', str(ROOT/'mqtt-admin.py'), 'enroll-device', device],
                           secret=password + '\n')
                    invoke(COMPOSE + ['exec', '-T', 'api', 'php',
                                      '/opt/smartpool/mqtt_enrollment_job.php', '--ready', device, enrollment])
                    print('MQTT enrollment ready: ' + enrollment, flush=True)
            except (subprocess.SubprocessError, OSError, ValueError, KeyError, json.JSONDecodeError):
                print('MQTT enrollment retry pending; inspect service availability.', flush=True)
            time.sleep(10)


if __name__ == '__main__':
    main()
