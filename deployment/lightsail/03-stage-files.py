#!/usr/bin/env python3
"""Stage the verified Revupix release and private Hostinger state on Lightsail.

Run as root after 01-prepare-ubuntu.sh. The only installation target is
/srv/revupix. The source archive must be a gzip tar made from the application
root (tar -C "$APP_ROOT" -czf /private/source.tar.gz .), with the source stopped.
This script never opens a database, runs PHP, starts workers, or changes DNS.
Use --code-archive for the approved ZIP, or --code-directory for a Git checkout
whose pinned manifest and every declared release file pass verification. Extra
checkout files are ignored. --verify-code-directory is a read-only, non-root
check; it does not need the Hostinger archive or a prepared server.
"""
from __future__ import annotations

import argparse
import contextlib
from dataclasses import dataclass
import fcntl
import grp
import gzip
import hashlib
import json
import math
import os
from pathlib import Path, PurePosixPath
import pwd
import re
import shutil
import stat
import sys
import tarfile
import tempfile
from typing import BinaryIO
import zipfile


TARGET = Path('/srv/revupix')
PASSWORD_FILE = Path('/etc/revupix/db-password')
EXPECTED_RELEASE = '20261203.1'
EXPECTED_CODE_SHA256 = 'e1d8e67523ae9451f9cff0b552376c236ac25ec28df05815b04adb8682e0de9d'
EXPECTED_MANIFEST_SHA256 = '1c87c4fd399f693addaca69111f2c59abf2a2b3674a642da956a333b9ed6e058'
EXPECTED_RELEASE_FILES = 452
MAX_MANIFEST_BYTES = 2 * 1024 ** 2
MAX_CODE_FILE_BYTES = 32 * 1024 ** 2
MAX_CODE_TOTAL_BYTES = 128 * 1024 ** 2
# Four files in this exact release have mixed original line endings. These are
# 1-based newline ordinals for the minority ending, derived from the approved
# ZIP. The original per-file SHA-256 remains the final authority; the recipes
# never authorize content changes or apply to a different manifest/file hash.
PINNED_MIXED_NEWLINES = {
    'modules/brand/public/assets/style.css': (
        'f9e464a5338f440b4931410a7c070c266b6a379d1d1a916e0d6528af98be9eed', 7, 'lf', (1, 2)),
    'public/brand/assets/style.css': (
        'f9e464a5338f440b4931410a7c070c266b6a379d1d1a916e0d6528af98be9eed', 7, 'lf', (1, 2)),
    'public/assets/revupix-studio.css': (
        'e330135027ce90952b991162e491177790ccfb8e526c0ad78a619ef9c901b8ea', 249, 'lf',
        tuple(range(223, 240)) + tuple(range(241, 249))),
    'tests/brand-studio-entry.cjs': (
        'd8e3f2117833741dd5a49d400dbd79722e70c8005bf934a44b568e152c59016f', 24, 'crlf', (24,)),
}
RESERVE_BYTES = 2 * 1024 ** 3
CHUNK_BYTES = 1024 ** 2
MAX_MEMBERS = 1_000_000
MAX_SELECTED_MEMBERS = 200_000
MAX_PRIVATE_CONFIG_BYTES = 1024 ** 2
PREPARED_DIRS = {
    '', 'config', 'storage', 'modules', 'modules/brand',
    'modules/brand/config', 'modules/brand/storage',
}
RUNTIME_DIRS = {
    'config', 'storage', 'storage/uploads', 'storage/outputs', 'storage/thumbs',
    'storage/tmp', 'storage/logs', 'storage/previews', 'storage/backups',
    'storage/backups/import', 'storage/mail', 'storage/tracking',
    'storage/sessions', 'storage/privacy', 'modules/brand/config',
    'modules/brand/storage', 'modules/brand/storage/uploads',
    'modules/brand/storage/exports', 'modules/brand/storage/tmp',
    'modules/brand/storage/logs',
}
KEY_FILES = {'config/app.key', 'modules/brand/config/auth.key'}
SOURCE_PRIVATE = KEY_FILES | {'config/local.php', 'config/hosting-owner.php'}
STOP_FLAGS = {
    'storage/maintenance', 'storage/supervisor.stop',
    'storage/suite.stop', 'storage/worker.stop',
}
# These release-owned guard/placeholder files and migration controls replace
# their source versions. No media, partial upload, or privacy ledger is skipped.
SOURCE_REPLACED = STOP_FLAGS | {'storage/.htaccess', 'storage/.gitkeep'}
MODEL_ROOTS = {
    'modules/brand/tools/whisper-tiny', 'modules/brand/tools/whisper-small',
    'modules/brand/tools/whisper-medium', 'modules/brand/tools/models',
}
MODEL_EXCLUDED_PARTS = {'pythonlib', 'premiumlib', '__pycache__', '.git', '.cache'}
MODEL_PROGRAM_SUFFIXES = {
    '.exe', '.dll', '.pyd', '.dylib', '.py', '.pyc', '.pyo',
    '.sh', '.bash', '.cmd', '.bat', '.ps1', '.php',
}
REQUIRED_CODE = {
    'BUILD_MANIFEST.json', 'public/app.php', 'public/api.php',
    'app/bootstrap.php', 'app/media.php', 'app/upload-finalize.php',
    'modules/brand/config/example.php', 'worker/suite.php',
    'bin/diagnose-media.php', 'bin/check-saas.php',
}
STOP_CONTENT = (
    b'Lightsail migration staged. Keep paused until database, paths and access '
    b'checks are complete.\n'
)
CONFIG_WRAPPER = b'''<?php
declare(strict_types=1);
// Preserve the original private options; use only this host's DB and binaries.
$previous = require __DIR__.'/hostinger-original.php';
if (!is_array($previous)) {
    throw new RuntimeException('The preserved application configuration must return an array.');
}
$rawPassword = @file_get_contents('/etc/revupix/db-password');
if (!is_string($rawPassword) || ($password = rtrim($rawPassword, "\\r\\n")) === '') {
    throw new RuntimeException('The destination database password file is unavailable.');
}
return array_replace($previous, [
    'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=u328475485_watermark;charset=utf8mb4',
    'db_user' => 'revupix',
    'db_password' => $password,
    'php' => '/usr/bin/php8.3',
    'ffmpeg' => '/usr/bin/ffmpeg',
    'ffprobe' => '/usr/bin/ffprobe',
    'python' => '/opt/revupix-python/bin/python',
    'auto_start_worker' => false,
    'trusted_proxies' => [],
]);
'''


class StageError(RuntimeError):
    """An operator-readable failure which never contains private file content."""


@dataclass(frozen=True)
class Entry:
    source: str
    target: str
    size: int
    sha256: str
    mtime: float | None = None


@dataclass
class Plan:
    entries: dict[str, Entry]
    directories: set[str]
    archive_sha256: str


@dataclass
class VerifiedDirectory:
    """Canonical bytes checked against the fixed, unmodified release manifest."""
    payload: dict[str, bytes]
    normalized_paths: tuple[str, ...]
    directory: str

    def projected_plan(self) -> Plan:
        entries = {
            name: Entry(name, name, len(data), hashlib.sha256(data).hexdigest())
            for name, data in self.payload.items()
        }
        directories: set[str] = set()
        validate_tree(entries, directories)
        return Plan(entries, directories, '')


def relative_name(name: str, *, directory: bool = False) -> str:
    """Accept tar's leading ./ only; reject ambiguous or dangerous path names."""
    if not isinstance(name, str) or not name or len(name) > 4096:
        raise StageError('An archive member has an invalid name.')
    if '\\' in name or ':' in name or any(ord(c) < 32 or ord(c) == 127 for c in name):
        raise StageError('An archive member has an unsafe path name.')
    if any(0xD800 <= ord(c) <= 0xDFFF for c in name):
        raise StageError('An archive member name is not valid Unicode.')
    if name.startswith('/'):
        raise StageError('An archive contains an absolute path.')
    while name.startswith('./'):
        name = name[2:]
    if directory:
        name = name.rstrip('/')
        if name in {'', '.'}:
            return ''
    if not name or name.endswith('/'):
        raise StageError('An archive file has an invalid path.')
    parts = name.split('/')
    if any(part in {'', '.', '..'} for part in parts):
        raise StageError('An archive contains an ambiguous or parent path.')
    if any(len(part.encode('utf-8')) > 255 for part in parts):
        raise StageError('An archive path component is too long for the target filesystem.')
    return '/'.join(parts)


def within(name: str, root: str) -> bool:
    return name == root or name.startswith(root + '/')


def source_scope(name: str) -> bool:
    return name in SOURCE_PRIVATE or any(within(name, root) for root in (
        'storage', 'modules/brand/storage', *MODEL_ROOTS,
    ))


def source_destination(name: str) -> str | None:
    if not source_scope(name) or name in SOURCE_REPLACED:
        return None
    if name == 'config/local.php':
        return 'config/hostinger-original.php'
    if any(within(name, root) for root in MODEL_ROOTS):
        parts = PurePosixPath(name).parts
        if any(part in MODEL_EXCLUDED_PARTS for part in parts):
            return None
        if PurePosixPath(name).suffix.lower() in MODEL_PROGRAM_SUFFIXES:
            return None
        if re.search(r'\.so(?:\.|$)', PurePosixPath(name).name, re.I):
            return None
    return name


def add_parents(directories: set[str], name: str) -> None:
    parts = name.split('/')
    directories.update('/'.join(parts[:i]) for i in range(1, len(parts)))


def validate_tree(entries: dict[str, Entry], directories: set[str]) -> None:
    for path in entries:
        add_parents(directories, path)
    for path in tuple(directories):
        add_parents(directories, path)
    if entries.keys() & directories:
        raise StageError('An archive uses the same destination as a file and directory.')


def stream_digest(stream: BinaryIO, output: BinaryIO | None = None) -> tuple[str, int]:
    digest = hashlib.sha256()
    size = 0
    while block := stream.read(CHUNK_BYTES):
        size += len(block)
        digest.update(block)
        if output is not None:
            output.write(block)
    return digest.hexdigest(), size


@contextlib.contextmanager
def regular_input(path: Path):
    """Never follow an archive symlink or accept a device/FIFO as input."""
    descriptor = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
    try:
        if not stat.S_ISREG(os.fstat(descriptor).st_mode):
            raise StageError('An input archive is not a regular file.')
        with os.fdopen(descriptor, 'rb') as stream:
            descriptor = -1
            yield stream
    finally:
        if descriptor >= 0:
            os.close(descriptor)


def signature(stream: BinaryIO) -> tuple[int, int, int, int, int]:
    s = os.fstat(stream.fileno())
    return s.st_dev, s.st_ino, s.st_size, s.st_mtime_ns, s.st_ctime_ns


def archive_digest(stream: BinaryIO) -> str:
    stream.seek(0)
    digest, _ = stream_digest(stream)
    stream.seek(0)
    return digest


def unique_json(pairs):
    result = {}
    for name, value in pairs:
        if name in result:
            raise StageError('The code manifest contains a duplicate key.')
        result[name] = value
    return result


@contextlib.contextmanager
def directory_handle(directory: Path):
    """Open every directory component without following symlinks, including root."""
    if '..' in directory.parts:
        raise StageError('The code-directory path must not contain parent components.')
    absolute = Path(os.path.abspath(directory))
    flags = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC
    descriptor = os.open('/', flags)
    try:
        for part in absolute.parts[1:]:
            next_descriptor = os.open(part, flags, dir_fd=descriptor)
            os.close(descriptor)
            descriptor = next_descriptor
        yield descriptor, str(absolute)
    except OSError as error:
        raise StageError('The code directory or one of its parents is missing, linked, or inaccessible.') from error
    finally:
        os.close(descriptor)


def read_directory_file(root_descriptor: int, name: str, maximum: int) -> bytes:
    """Read only a declared regular file through no-follow directory handles."""
    name = relative_name(name)
    parts = PurePosixPath(name).parts
    parent = os.dup(root_descriptor)
    file_descriptor = -1
    try:
        for part in parts[:-1]:
            next_parent = os.open(part, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW | os.O_CLOEXEC,
                                  dir_fd=parent)
            os.close(parent)
            parent = next_parent
        file_descriptor = os.open(parts[-1], os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK | os.O_CLOEXEC,
                                  dir_fd=parent)
        metadata = os.fstat(file_descriptor)
        if not stat.S_ISREG(metadata.st_mode):
            raise StageError('A declared release path is not a regular file: ' + name)
        if not 0 <= metadata.st_size <= maximum:
            raise StageError('A declared release file exceeds its expected size: ' + name)
        with os.fdopen(file_descriptor, 'rb') as source:
            file_descriptor = -1
            before = signature(source)
            content = source.read(maximum + 1)
            if len(content) > maximum or signature(source) != before:
                raise StageError('A declared release file changed while being verified: ' + name)
        return content
    except OSError as error:
        raise StageError('A declared release path is missing, linked, or inaccessible: ' + name) from error
    finally:
        if file_descriptor >= 0:
            os.close(file_descriptor)
        os.close(parent)


def canonical_directory_bytes(name: str, content: bytes, expected_size: int,
                              expected_sha256: str) -> tuple[bytes, bool]:
    """Accept exact bytes, or recover CRLF only if the original hash is reproduced."""
    if len(content) == expected_size and hashlib.sha256(content).hexdigest() == expected_sha256:
        return content, False
    # Git on Linux may have converted an original CRLF file to LF. Never decode,
    # reformat, remove a BOM, repair content, or use a newly supplied file hash.
    # The fixed manifest is the sole authority for whether this recovery is valid.
    if b'\r' not in content:
        newlines = content.count(b'\n')
        recipe = PINNED_MIXED_NEWLINES.get(name)
        if recipe is not None and recipe[0] == expected_sha256 and recipe[1] == newlines:
            _, _, minority, positions = recipe
            special = set(positions)
            restore_crlf = special if minority == 'crlf' else set(range(1, newlines + 1)) - special
            if len(content) + len(restore_crlf) == expected_size:
                pieces = content.split(b'\n')
                restored = b''.join(piece + (b'\r\n' if index in restore_crlf else b'\n')
                                    for index, piece in enumerate(pieces[:-1], 1)) + pieces[-1]
                if hashlib.sha256(restored).hexdigest() == expected_sha256:
                    return restored, True
        elif len(content) + newlines == expected_size:
            restored = content.replace(b'\n', b'\r\n')
            if hashlib.sha256(restored).hexdigest() == expected_sha256:
                return restored, True
    raise StageError('The checkout has a modified release file beyond the permitted LF conversion: ' + name)


def verify_code_directory(directory: Path) -> VerifiedDirectory:
    """Read-only: fixed manifest hash first, then all 452 files; no Git/PHP execution."""
    payload: dict[str, bytes] = {}
    normalized = []
    with directory_handle(directory) as (root_descriptor, absolute):
        manifest_bytes = read_directory_file(root_descriptor, 'BUILD_MANIFEST.json', MAX_MANIFEST_BYTES)
        if hashlib.sha256(manifest_bytes).hexdigest() != EXPECTED_MANIFEST_SHA256:
            raise StageError('BUILD_MANIFEST.json is not the approved, unmodified 20261203.1 manifest.')
        manifest = json.loads(manifest_bytes, object_pairs_hook=unique_json)
        if not isinstance(manifest, dict) or manifest.get('release') != EXPECTED_RELEASE:
            raise StageError('The pinned directory manifest has the wrong release identifier.')
        inventory = manifest.get('files')
        if not isinstance(inventory, dict) or len(inventory) + 1 != EXPECTED_RELEASE_FILES:
            raise StageError('The pinned directory manifest has an unexpected file count.')
        if REQUIRED_CODE - (inventory.keys() | {'BUILD_MANIFEST.json'}):
            raise StageError('The pinned directory manifest lacks required release paths.')
        total = len(manifest_bytes)
        payload['BUILD_MANIFEST.json'] = manifest_bytes
        for name, item in inventory.items():
            if (not isinstance(name, str) or relative_name(name) != name
                    or name == 'BUILD_MANIFEST.json' or not isinstance(item, dict)
                    or type(item.get('bytes')) is not int
                    or not 0 <= item['bytes'] <= MAX_CODE_FILE_BYTES
                    or not isinstance(item.get('sha256'), str)
                    or not re.fullmatch(r'[a-f0-9]{64}', item['sha256'])):
                raise StageError('The pinned directory manifest contains an invalid file record.')
            if name in SOURCE_PRIVATE or name == 'config/hostinger-original.php':
                raise StageError('The release manifest must not contain private configuration.')
            if 'storage' in PurePosixPath(name).parts and name not in {'storage/.htaccess', 'storage/.gitkeep'}:
                raise StageError('The release manifest must not contain runtime state.')
            total += item['bytes']
            if total > MAX_CODE_TOTAL_BYTES:
                raise StageError('The directory release exceeds the memory-safe verification size limit.')
            raw = read_directory_file(root_descriptor, name, item['bytes'])
            canonical, recovered = canonical_directory_bytes(name, raw, item['bytes'], item['sha256'])
            payload[name] = canonical
            if recovered:
                normalized.append(name)
    verified = VerifiedDirectory(payload, tuple(normalized), absolute)
    verified.projected_plan()  # Also reject any file/directory conflict.
    return verified


def directory_report(verified: VerifiedDirectory) -> dict:
    return {
        'status': 'verified_code_directory', 'release': EXPECTED_RELEASE,
        'code_directory': verified.directory,
        'manifest_sha256': EXPECTED_MANIFEST_SHA256,
        'release_files_verified': len(verified.payload),
        'files_matching_exactly': len(verified.payload) - len(verified.normalized_paths),
        'files_recovered_from_lf_to_original_crlf': len(verified.normalized_paths),
        'canonical_release_bytes': sum(len(data) for data in verified.payload.values()),
        'extra_checkout_paths': 'Ignored; not read, enumerated, or installed.',
        'source_archive_opened': False, 'database_opened': False,
        'application_installed': False, 'workers_started': False,
    }


def directory_code_stream(verified: VerifiedDirectory, stream: BinaryIO) -> Plan:
    """Construct a private ZIP only from already pinned canonical bytes."""
    stream.seek(0)
    with zipfile.ZipFile(stream, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for name in sorted(verified.payload.keys() - {'BUILD_MANIFEST.json'}) + ['BUILD_MANIFEST.json']:
            info = zipfile.ZipInfo(name, (2026, 12, 3, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            archive.writestr(info, verified.payload[name])
    stream.flush()
    # This digest is computed internally after fixed-manifest/file verification.
    # No CLI argument can provide a replacement hash for an untrusted ZIP.
    return code_plan(stream, archive_digest(stream))


def code_plan(stream: BinaryIO, expected_digest: str = EXPECTED_CODE_SHA256) -> Plan:
    before = signature(stream)
    digest = archive_digest(stream)
    if digest != expected_digest:
        raise StageError('The code ZIP SHA-256 is not the approved 20261203.1 release.')
    entries: dict[str, Entry] = {}
    directories: set[str] = set()
    with zipfile.ZipFile(stream) as archive:
        members = archive.infolist()
        if len(members) > MAX_SELECTED_MEMBERS:
            raise StageError('The code ZIP contains too many members.')
        for info in members:
            name = relative_name(info.filename, directory=info.is_dir())
            mode = info.external_attr >> 16
            kind = stat.S_IFMT(mode)
            if info.is_dir() or kind not in {0, stat.S_IFREG} or info.flag_bits & 1:
                raise StageError('The code ZIP must contain only unencrypted regular files.')
            if name in entries:
                raise StageError('The code ZIP contains a duplicate destination.')
            if name in SOURCE_PRIVATE or name == 'config/hostinger-original.php':
                raise StageError('The code ZIP unexpectedly contains private configuration.')
            if ('storage' in PurePosixPath(name).parts
                    and name not in {'storage/.htaccess', 'storage/.gitkeep'}):
                raise StageError('The code ZIP unexpectedly contains runtime state.')
            with archive.open(info) as source:
                file_digest, size = stream_digest(source)
            if size != info.file_size:
                raise StageError('A code ZIP member has the wrong size.')
            entries[name] = Entry(info.filename, name, size, file_digest)
        if REQUIRED_CODE - entries.keys():
            raise StageError('The code ZIP lacks required release files.')
        if entries['BUILD_MANIFEST.json'].size > 2 * 1024 ** 2:
            raise StageError('The code manifest is unexpectedly large.')
        manifest = json.loads(archive.read('BUILD_MANIFEST.json'), object_pairs_hook=unique_json)
        if not isinstance(manifest, dict) or manifest.get('release') != EXPECTED_RELEASE:
            raise StageError('The code manifest has the wrong release identifier.')
        inventory = manifest.get('files')
        if not isinstance(inventory, dict) or set(inventory) != entries.keys() - {'BUILD_MANIFEST.json'}:
            raise StageError('The code ZIP file list differs from its manifest.')
        for name, item in inventory.items():
            if not isinstance(item, dict) or type(item.get('bytes')) is not int:
                raise StageError('The code manifest contains an invalid file record.')
            if item['bytes'] != entries[name].size or item.get('sha256') != entries[name].sha256:
                raise StageError('A code ZIP member differs from its manifest.')
    validate_tree(entries, directories)
    if signature(stream) != before:
        raise StageError('The code archive changed during validation.')
    stream.seek(0)
    return Plan(entries, directories, digest)


def tar_members(stream: BinaryIO):
    """Stream gzip/tar and validate gzip integrity without keeping all headers."""
    stream.seek(0)
    with gzip.GzipFile(fileobj=stream, mode='rb') as compressed:
        with tarfile.open(fileobj=compressed, mode='r|') as archive:
            count = 0
            while (member := archive.next()) is not None:
                count += 1
                if count > MAX_MEMBERS:
                    raise StageError('The source archive contains too many members.')
                yield archive, member
                # r| does not need a seek index; bound memory on a 1 GB host.
                archive.members.clear()
        while compressed.read(CHUNK_BYTES):
            pass


def source_plan(stream: BinaryIO) -> Plan:
    before = signature(stream)
    digest = archive_digest(stream)
    entries: dict[str, Entry] = {}
    directories: set[str] = set()
    seen: set[str] = set()
    required = set(SOURCE_PRIVATE - {'config/hosting-owner.php'})
    for archive, member in tar_members(stream):
        name = relative_name(member.name, directory=member.isdir())
        if not name or not source_scope(name):
            continue
        if name in seen:
            raise StageError('The source archive contains a duplicate selected path.')
        seen.add(name)
        if len(seen) > MAX_SELECTED_MEMBERS:
            raise StageError('The source archive contains too many selected members.')
        if (not (member.isdir() or member.isreg()) or member.issparse()
                or member.linkname):
            raise StageError('Selected source paths cannot be links, sparse or special files.')
        destination = source_destination(name)
        if destination is None:
            continue
        if member.isdir():
            if name in SOURCE_PRIVATE:
                raise StageError('A required private file is a directory.')
            directories.add(destination)
            continue
        if member.size < 0 or not math.isfinite(member.mtime) or not 0 <= member.mtime <= 4102444800:
            raise StageError('A selected source file has invalid size or timestamp metadata.')
        if name in SOURCE_PRIVATE and member.size > MAX_PRIVATE_CONFIG_BYTES:
            raise StageError('A private configuration file is unexpectedly large.')
        source = archive.extractfile(member)
        if source is None:
            raise StageError('A selected source file could not be read.')
        with source:
            if name in KEY_FILES:
                content = source.read(1025)
                if member.size > 1024 or not re.fullmatch(rb'[a-fA-F0-9]{64}', content.strip()):
                    raise StageError('An existing private encryption key is missing or invalid.')
                file_digest, size = hashlib.sha256(content).hexdigest(), len(content)
            elif name in {'config/local.php', 'config/hosting-owner.php'}:
                content = source.read(MAX_PRIVATE_CONFIG_BYTES + 1)
                if not content.lstrip().startswith(b'<?php'):
                    raise StageError('A preserved private PHP configuration is invalid.')
                file_digest, size = hashlib.sha256(content).hexdigest(), len(content)
            else:
                file_digest, size = stream_digest(source)
        if size != member.size:
            raise StageError('A selected source file was truncated.')
        if destination in entries:
            raise StageError('Two source files map to the same destination.')
        entries[destination] = Entry(name, destination, size, file_digest, member.mtime)
        required.discard(name)
    if required:
        raise StageError('The source archive lacks required private files: ' + ', '.join(sorted(required)))
    validate_tree(entries, directories)
    if signature(stream) != before:
        raise StageError('The source archive changed during validation.')
    stream.seek(0)
    return Plan(entries, directories, digest)


def combined_tree(code: Plan, source: Plan) -> tuple[dict[str, Entry], set[str]]:
    if code.entries.keys() & source.entries.keys():
        raise StageError('Source state would overwrite a verified release file.')
    entries = code.entries | source.entries
    for name, data in {'config/local.php': CONFIG_WRAPPER, **dict.fromkeys(STOP_FLAGS, STOP_CONTENT)}.items():
        if name in entries:
            raise StageError('Source state conflicts with migration configuration.')
        entries[name] = Entry('generated', name, len(data), hashlib.sha256(data).hexdigest())
    directories = code.directories | source.directories | RUNTIME_DIRS
    validate_tree(entries, directories)
    return entries, directories


def inspect_empty_target(target: Path) -> None:
    if target.is_symlink() or not target.is_dir():
        raise StageError('Run 01-prepare-ubuntu.sh first; the target must be a real empty directory.')
    for base, folders, files in os.walk(target, followlinks=False):
        relative = Path(base).relative_to(target).as_posix()
        relative = '' if relative == '.' else relative
        if relative not in PREPARED_DIRS or files:
            raise StageError('The target already contains files or unexpected directories; staging refuses to overwrite it.')
        for name in folders:
            child = Path(base) / name
            if child.is_symlink() or not stat.S_ISDIR(child.lstat().st_mode):
                raise StageError('The target contains a link or non-directory entry.')


def required_space(entries: dict[str, Entry], directories: set[str]) -> int:
    return sum(((e.size + 4095) // 4096) * 4096 for e in entries.values()) + (len(directories) + 8) * 4096 + RESERVE_BYTES


def ensure_capacity(parent: Path, entries: dict[str, Entry], directories: set[str]) -> None:
    needed = required_space(entries, directories)
    if shutil.disk_usage(parent).free < needed:
        raise StageError(f'Insufficient free disk: staging needs at least {needed} bytes, including a 2 GiB reserve.')


def destination_file(root: Path, name: str) -> Path:
    relative_name(name)
    current = root
    if root.is_symlink() or not root.is_dir():
        raise StageError('The staging root is unavailable or unsafe.')
    for part in PurePosixPath(name).parts[:-1]:
        current /= part
        if current.is_symlink() or not current.is_dir():
            raise StageError('A staging parent is missing or unsafe.')
    return root / name


def write_entry(root: Path, entry: Entry, source: BinaryIO) -> None:
    path = destination_file(root, entry.target)
    descriptor = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(descriptor, 'wb') as output:
        digest, size = stream_digest(source, output)
        if size != entry.size or digest != entry.sha256:
            raise StageError('An archive member changed after validation; nothing was installed.')
        output.flush()
        os.fsync(output.fileno())
    if entry.mtime is not None:
        os.utime(path, (entry.mtime, entry.mtime), follow_symlinks=False)


def extract_code(stream: BinaryIO, plan: Plan, root: Path) -> None:
    if archive_digest(stream) != plan.archive_sha256:
        raise StageError('The code archive changed after validation.')
    with zipfile.ZipFile(stream) as archive:
        for entry in plan.entries.values():
            with archive.open(entry.source) as source:
                write_entry(root, entry, source)


def extract_source(stream: BinaryIO, plan: Plan, root: Path) -> None:
    if archive_digest(stream) != plan.archive_sha256:
        raise StageError('The source archive changed after validation.')
    expected = {entry.source: entry for entry in plan.entries.values()}
    written = set()
    for archive, member in tar_members(stream):
        name = relative_name(member.name, directory=member.isdir())
        if name not in expected:
            continue
        if name in written or not member.isreg() or member.issparse() or member.linkname:
            raise StageError('A selected source member changed after validation.')
        entry = expected[name]
        if member.size != entry.size:
            raise StageError('A selected source file size changed after validation.')
        source = archive.extractfile(member)
        if source is None:
            raise StageError('A selected source file could not be extracted.')
        with source:
            write_entry(root, entry, source)
        written.add(name)
    if written != expected.keys():
        raise StageError('A selected source file disappeared after validation.')


def mutable_storage(name: str) -> bool:
    return any(within(name, root) for root in ('storage', 'modules/brand/storage'))


def apply_permissions(root: Path, entries: dict[str, Entry], directories: set[str], uid: int, gid: int) -> None:
    for name in sorted(directories, key=lambda p: p.count('/'), reverse=True):
        directory = root / name
        os.chown(directory, uid, gid, follow_symlinks=False)
        mode = 0o2770 if mutable_storage(name) or name in {'config', 'modules/brand/config'} else 0o2750
        os.chmod(directory, mode, follow_symlinks=False)
    for name in entries:
        path = root / name
        os.chown(path, uid, gid, follow_symlinks=False)
        os.chmod(path, 0o660 if mutable_storage(name) or name in KEY_FILES else 0o640, follow_symlinks=False)
    os.chown(root, uid, gid, follow_symlinks=False)
    os.chmod(root, 0o2750, follow_symlinks=False)


def stage_payload(code_stream: BinaryIO, source_stream: BinaryIO, code: Plan, source: Plan,
                  root: Path, uid: int, gid: int) -> tuple[dict[str, Entry], set[str]]:
    entries, directories = combined_tree(code, source)
    if root.is_symlink() or not root.is_dir() or any(root.iterdir()):
        raise StageError('Staging requires a new empty private directory.')
    for name in sorted(directories, key=lambda p: (p.count('/'), p)):
        (root / name).mkdir(mode=0o700, exist_ok=False)
    extract_code(code_stream, code, root)
    extract_source(source_stream, source, root)
    import io
    for name, data in {'config/local.php': CONFIG_WRAPPER, **dict.fromkeys(STOP_FLAGS, STOP_CONTENT)}.items():
        write_entry(root, entries[name], io.BytesIO(data))
    apply_permissions(root, entries, directories, uid, gid)
    return entries, directories


def commit_payload(payload: Path, target: Path, holding: Path) -> None:
    """Rename only after rechecking; never recursively delete an existing target."""
    inspect_empty_target(target)
    previous = holding / 'prepared-empty-directories'
    os.rename(target, previous)
    try:
        inspect_empty_target(previous)
        if target.exists() or target.is_symlink():
            raise StageError('The destination changed during commit.')
        os.rename(payload, target)
    except BaseException:
        if not target.exists() and not target.is_symlink():
            os.rename(previous, target)
        raise
    # Only rmdir empty prepared directories. Never remove unexpected new files.
    for base, _, _ in os.walk(previous, topdown=False):
        Path(base).rmdir()
    descriptor = os.open(target.parent, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(descriptor)
    finally:
        os.close(descriptor)


def environment_identity() -> tuple[int, int]:
    if sys.platform != 'linux' or os.geteuid() != 0:
        raise StageError('Run this staging script with sudo on the prepared Ubuntu instance.')
    parent = TARGET.parent
    parent_stat = parent.lstat()
    if not stat.S_ISDIR(parent_stat.st_mode) or parent_stat.st_uid != 0 or parent_stat.st_mode & 0o022:
        raise StageError('/srv must be a root-owned directory without group/world write access.')
    uid, gid = pwd.getpwnam('ubuntu').pw_uid, grp.getgrnam('www-data').gr_gid
    p = PASSWORD_FILE.lstat()
    if (not stat.S_ISREG(p.st_mode) or p.st_uid != 0 or p.st_gid != gid
            or p.st_mode & 0o027 or not p.st_mode & 0o040 or p.st_size < 1):
        raise StageError('Prepare /etc/revupix/db-password as root:www-data mode 0640 first.')
    inspect_empty_target(TARGET)
    return uid, gid


def run(source_path: Path, code_path: Path | None = None, *, code_directory: Path | None = None) -> dict:
    if (code_path is None) == (code_directory is None):
        raise StageError('Choose exactly one approved code archive or code directory.')
    uid, gid = environment_identity()
    directory_verification = None
    with contextlib.ExitStack() as resources:
        source_stream = resources.enter_context(regular_input(source_path))
        # Validation, required-key checks and disk capacity all precede writes.
        if code_directory is None:
            code_stream = resources.enter_context(regular_input(code_path))
            code = code_plan(code_stream)
        else:
            verified_directory = verify_code_directory(code_directory)
            code = verified_directory.projected_plan()
            directory_verification = directory_report(verified_directory)
        source = source_plan(source_stream)
        entries, directories = combined_tree(code, source)
        ensure_capacity(TARGET.parent, entries, directories)
        if code_directory is not None:
            # An unlinked, mode-0600 temporary file holds only verified code.
            # It is created after source-key and disk-space checks; checkout
            # files are never read again during installation.
            code_stream = resources.enter_context(tempfile.TemporaryFile(mode='w+b', dir=TARGET.parent,
                                                                         prefix='.revupix-code-'))
            code = directory_code_stream(verified_directory, code_stream)
        lock_path = TARGET.parent / '.revupix-migration.lock'
        lock_fd = os.open(lock_path, os.O_RDWR | os.O_CREAT | os.O_NOFOLLOW, 0o600)
        with os.fdopen(lock_fd, 'a+b') as lock:
            if not stat.S_ISREG(os.fstat(lock.fileno()).st_mode):
                raise StageError('The migration lock is not a regular file.')
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            inspect_empty_target(TARGET)
            ensure_capacity(TARGET.parent, entries, directories)
            holding = Path(tempfile.mkdtemp(prefix='.revupix-stage-', dir=TARGET.parent))
            payload = holding / 'payload'
            payload.mkdir(mode=0o700)
            committed = False
            try:
                stage_payload(code_stream, source_stream, code, source, payload, uid, gid)
                commit_payload(payload, TARGET, holding)
                committed = True
            finally:
                # Private, newly created staging is disposable; an unexpected
                # old target is retained for manual inspection, never rmtree'd.
                if (holding / 'prepared-empty-directories').exists():
                    raise StageError('Commit was interrupted. Preserved target directories remain in ' + str(holding))
                shutil.rmtree(holding)
            if not committed:
                raise StageError('No application was installed.')
    inventory = '\n'.join(f'{name}\0{entry.size}\0{entry.sha256}' for name, entry in sorted(entries.items()))
    return {
        'status': 'staged_in_maintenance', 'target': str(TARGET),
        'release': EXPECTED_RELEASE,
        'code_input': 'verified_directory' if directory_verification else 'approved_archive',
        'code_directory_verification': directory_verification,
        'code_archive_sha256': code.archive_sha256,
        'source_archive_sha256': source.archive_sha256,
        'installed_files': len(entries), 'installed_bytes': sum(e.size for e in entries.values()),
        'preserved_source_files': len(source.entries),
        'preserved_model_files': sum(any(within(n, r) for r in MODEL_ROOTS) for n in source.entries),
        'installed_inventory_sha256': hashlib.sha256(inventory.encode()).hexdigest(),
        'maintenance': True, 'worker_stop_flags': True,
        'database_opened': False, 'workers_started': False,
        'next': 'Import the fresh database, review saved runtime paths and URL, then run host checks before cutover.',
        'notes': [
            'Private source configuration and encryption keys were preserved; their contents and individual hashes are not printed.',
            'No native tools, pythonlib, premiumlib, cache, or executable model scripts were copied from the old host.',
            'A source local.php which requires extra private files needs those dependencies reviewed before PHP validation.',
            'Saved settings.runtime_binaries still overrides file paths until the database migration step updates it.',
        ],
    }


def parse_arguments(argv: list[str] | None = None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-archive', type=Path, help='Frozen Hostinger application-root .tar.gz; required for staging')
    code = parser.add_mutually_exclusive_group(required=True)
    code.add_argument('--code-archive', type=Path, help='Approved Revupix_Media_Fix_FULL_CODE_20261203_1.zip')
    code.add_argument('--code-directory', type=Path, help='Git checkout with the pinned manifest and all declared release files')
    code.add_argument('--verify-code-directory', type=Path, help='Read-only checkout verification; no sudo, source archive or database required')
    args = parser.parse_args(argv)
    if args.verify_code_directory is not None:
        if args.source_archive is not None:
            parser.error('--verify-code-directory does not accept --source-archive and never installs anything.')
    elif args.source_archive is None:
        parser.error('--source-archive is required when staging code.')
    return args


def main(argv: list[str] | None = None) -> int:
    args = parse_arguments(argv)
    try:
        if args.verify_code_directory is not None:
            result = directory_report(verify_code_directory(args.verify_code_directory))
        else:
            result = run(args.source_archive, args.code_archive, code_directory=args.code_directory)
    except (StageError, OSError, tarfile.TarError, zipfile.BadZipFile, EOFError,
            json.JSONDecodeError, KeyError, ValueError) as error:
        if isinstance(error, StageError):
            message = str(error)
        else:
            # Do not echo parser payloads, source file contents or private values.
            message = f'{type(error).__name__}: archive validation or local filesystem preparation failed.'
        print(json.dumps({'status': 'failed', 'error': message}), file=sys.stderr)
        return 1
    print(json.dumps(result, indent=2))
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
