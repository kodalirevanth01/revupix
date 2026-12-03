"""Local-only tests: never call the production CLI or touch /srv or /etc."""
from __future__ import annotations

import hashlib
import contextlib
import importlib.util
import io
import json
import os
from pathlib import Path
import stat
import sys
import tarfile
import tempfile
import unittest
from unittest import mock
import zipfile


MODULE_PATH = Path(__file__).with_name('03-stage-files.py')
spec = importlib.util.spec_from_file_location('revupix_stage_files', MODULE_PATH)
stage = importlib.util.module_from_spec(spec)
sys.modules[spec.name] = stage
spec.loader.exec_module(stage)


class StageFilesTests(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='revupix-stage-test-')
        self.root = Path(self.temporary.name)

    def tearDown(self):
        self.temporary.cleanup()

    def source_archive(self, extra=(), omit=(), name='source.tar.gz'):
        values = {
            'config/local.php': b'<?php\nreturn ["max_batch_files" => 50];\n',
            'config/app.key': b'a' * 64 + b'\n',
            'modules/brand/config/auth.key': b'b' * 64 + b'\n',
        }
        for missing in omit:
            values.pop(missing)
        path = self.root / name
        with tarfile.open(path, 'w:gz') as archive:
            directory = tarfile.TarInfo('./')
            directory.type = tarfile.DIRTYPE
            archive.addfile(directory)
            for member_name, content in list(values.items()) + list(extra):
                if isinstance(content, tarfile.TarInfo):
                    content.name = member_name
                    archive.addfile(content)
                else:
                    info = tarfile.TarInfo(member_name)
                    info.size = len(content)
                    info.mtime = 1700000000
                    archive.addfile(info, io.BytesIO(content))
        return path

    def code_archive(self, *, bad_manifest=False, extra=(), name='code.zip'):
        files = {name: b'fixture\n' for name in stage.REQUIRED_CODE - {'BUILD_MANIFEST.json'}}
        files['storage/.htaccess'] = b'Require all denied\n'
        manifest = {'release': stage.EXPECTED_RELEASE, 'files': {
            key: {'bytes': len(value), 'sha256': hashlib.sha256(value).hexdigest()}
            for key, value in files.items()
        }}
        if bad_manifest:
            manifest['files']['public/app.php']['sha256'] = '0' * 64
        files['BUILD_MANIFEST.json'] = json.dumps(manifest).encode()
        path = self.root / name
        with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as archive:
            for key, value in list(files.items()) + list(extra):
                info = zipfile.ZipInfo(key)
                info.external_attr = 0o100644 << 16
                archive.writestr(info, value)
        return path

    def plan_source(self, path):
        with stage.regular_input(path) as stream:
            return stage.source_plan(stream)

    def plan_code(self, path):
        with stage.regular_input(path) as stream:
            return stage.code_plan(stream, hashlib.sha256(path.read_bytes()).hexdigest())

    def test_relative_paths_accept_tar_root_and_spaces(self):
        self.assertEqual(stage.relative_name('./', directory=True), '')
        self.assertEqual(stage.relative_name('./storage/my file.txt'), 'storage/my file.txt')
        self.assertEqual(stage.relative_name('modules/brand/storage/', directory=True), 'modules/brand/storage')

    def test_bad_paths_rejected(self):
        for name in ('/etc/passwd', '../escape', 'storage/../escape', 'storage//a',
                     'storage/./a', 'storage\\a', 'C:/x', 'storage/a\nfile',
                     'storage/a\x00file', '', 'storage/' + 'x' * 256):
            with self.subTest(name=repr(name)), self.assertRaises(stage.StageError):
                stage.relative_name(name)

    def test_archive_traversal_rejected_even_outside_selected_state(self):
        path = self.source_archive([('../ignored-bad.php', b'x')])
        with self.assertRaises(stage.StageError):
            self.plan_source(path)
        self.assertEqual(set(self.root.iterdir()), {path})

    def test_missing_each_private_file_rejected(self):
        for name in ('config/local.php', 'config/app.key', 'modules/brand/config/auth.key'):
            with self.subTest(name=name), self.assertRaises(stage.StageError):
                self.plan_source(self.source_archive(omit=[name]))

    def test_bad_key_rejected_without_value_in_error(self):
        secret = b'not-a-key-do-not-print'
        path = self.source_archive([('config/app.key', secret)], omit=['config/app.key'])
        with self.assertRaises(stage.StageError) as error:
            self.plan_source(path)
        self.assertNotIn(secret.decode(), str(error.exception))

    def test_source_symlink_hardlink_fifo_and_sparse_rejected(self):
        for member_type in (tarfile.SYMTYPE, tarfile.LNKTYPE, tarfile.FIFOTYPE, tarfile.CHRTYPE, tarfile.GNUTYPE_SPARSE):
            member = tarfile.TarInfo('unused')
            member.type = member_type
            if member_type in (tarfile.SYMTYPE, tarfile.LNKTYPE):
                member.linkname = '/etc/passwd'
            with self.subTest(member_type=member_type), self.assertRaises(stage.StageError):
                self.plan_source(self.source_archive([('storage/uploads/unsafe', member)]))

    def test_duplicate_selected_path_rejected(self):
        path = self.source_archive([('./storage/uploads/a.part', b'a'), ('storage/uploads/a.part', b'a')])
        with self.assertRaises(stage.StageError):
            self.plan_source(path)

    def test_file_directory_collision_rejected(self):
        path = self.source_archive([('storage/uploads', b'x'), ('storage/uploads/a.part', b'a')])
        with self.assertRaises(stage.StageError):
            self.plan_source(path)

    def test_source_selection_preserves_state_and_only_model_data(self):
        path = self.source_archive([
            ('storage/uploads/a.part', b'partial'),
            ('storage/privacy/a.erased', b''),
            ('modules/brand/storage/tmp/upload-a.part', b'brand partial'),
            ('modules/brand/tools/whisper-tiny/model.bin', b'model'),
            ('modules/brand/tools/models/custom.onnx', b'onnx'),
            ('modules/brand/tools/pythonlib/native.so', b'ignore'),
            ('modules/brand/tools/premiumlib/old.py', b'ignore'),
            ('modules/brand/tools/ffmpeg/bin/ffmpeg.exe', b'ignore'),
            ('modules/brand/tools/whisper-tiny/.cache/token', b'ignore'),
            ('modules/brand/tools/models/run.py', b'ignore'),
            ('modules/brand/tools/models/native.so.1', b'ignore'),
            ('app/bootstrap.php', b'old application'),
            ('bin/storage/secret', b'accidental copy'),
        ])
        plan = self.plan_source(path)
        self.assertEqual(set(plan.entries), {
            'config/hostinger-original.php', 'config/app.key', 'modules/brand/config/auth.key',
            'storage/uploads/a.part', 'storage/privacy/a.erased',
            'modules/brand/storage/tmp/upload-a.part',
            'modules/brand/tools/whisper-tiny/model.bin', 'modules/brand/tools/models/custom.onnx',
        })

    def test_code_hash_pin_rejects_unapproved_zip(self):
        with stage.regular_input(self.code_archive()) as stream, self.assertRaises(stage.StageError):
            stage.code_plan(stream)

    def test_code_manifest_checks_every_file(self):
        with self.assertRaises(stage.StageError):
            self.plan_code(self.code_archive(bad_manifest=True))

    def test_code_traversal_rejected(self):
        with self.assertRaises(stage.StageError):
            self.plan_code(self.code_archive(extra=[('../outside', b'x')]))

    def test_code_duplicate_and_private_files_rejected(self):
        for name in ('public/app.php', 'config/app.key', 'storage/uploads/private.media'):
            with self.subTest(name=name), self.assertRaises(stage.StageError):
                self.plan_code(self.code_archive(extra=[(name, b'no')]))

    def test_code_symlink_rejected(self):
        path = self.code_archive()
        with zipfile.ZipFile(path, 'a') as archive:
            info = zipfile.ZipInfo('link')
            info.external_attr = 0o120777 << 16
            archive.writestr(info, '/etc/passwd')
        with self.assertRaises(stage.StageError):
            self.plan_code(path)

    def test_gzip_integrity_checked(self):
        path = self.source_archive([('storage/uploads/a.part', b'partial')])
        path.write_bytes(path.read_bytes()[:-6])
        with self.assertRaises((stage.StageError, EOFError, OSError, tarfile.TarError)):
            self.plan_source(path)

    def test_target_accepts_exact_prepare_directories(self):
        target = self.root / 'target'
        target.mkdir()
        for relative in sorted(stage.PREPARED_DIRS - {''}):
            (target / relative).mkdir(parents=True, exist_ok=True)
        stage.inspect_empty_target(target)

    def test_target_refuses_any_existing_file_or_foreign_directory(self):
        target = self.root / 'target'
        target.mkdir()
        for name in ('BUILD_MANIFEST.json', 'anything.txt'):
            file = target / name
            file.write_text('existing')
            with self.subTest(name=name), self.assertRaises(stage.StageError):
                stage.inspect_empty_target(target)
            self.assertEqual(file.read_text(), 'existing')
            file.unlink()
        (target / 'foreign').mkdir()
        with self.assertRaises(stage.StageError):
            stage.inspect_empty_target(target)

    def test_target_and_staging_symlinks_refused(self):
        outside = self.root / 'outside'
        outside.mkdir()
        target = self.root / 'target'
        target.symlink_to(outside, target_is_directory=True)
        with self.assertRaises(stage.StageError):
            stage.inspect_empty_target(target)
        target.unlink()
        target.mkdir()
        (target / 'config').symlink_to(outside, target_is_directory=True)
        with self.assertRaises(stage.StageError):
            stage.inspect_empty_target(target)
        with self.assertRaises(stage.StageError):
            stage.destination_file(target, 'config/local.php')

    def test_capacity_includes_reserve(self):
        entries = {'a': stage.Entry('a', 'a', 4097, '0' * 64)}
        needed = stage.required_space(entries, {'storage'})
        self.assertGreaterEqual(needed, 4097 + 2 * 1024 ** 3)
        with mock.patch.object(stage.shutil, 'disk_usage', return_value=mock.Mock(free=needed - 1)):
            with self.assertRaises(stage.StageError):
                stage.ensure_capacity(self.root, entries, {'storage'})

    def test_approved_plan_stages_bytes_flags_paths_and_permissions(self):
        source_path = self.source_archive([
            ('storage/uploads/a.part', b'original partial'),
            ('storage/tmp/previous.mp4', b'previous export'),
            ('storage/privacy/a.erased', b''),
            ('modules/brand/storage/tmp/upload-a.part', b'brand partial'),
            ('config/hosting-owner.php', b'<?php return [];'),
            ('storage/maintenance', b'old marker'),
            ('storage/.htaccess', b'old guard'),
        ])
        code_path = self.code_archive()
        source_plan, code_plan = self.plan_source(source_path), self.plan_code(code_path)
        payload = self.root / 'payload'
        payload.mkdir()
        with stage.regular_input(code_path) as code_stream, stage.regular_input(source_path) as source_stream:
            entries, directories = stage.stage_payload(code_stream, source_stream, code_plan, source_plan,
                                                        payload, os.getuid(), os.getgid())
        self.assertEqual((payload / 'storage/uploads/a.part').read_bytes(), b'original partial')
        self.assertEqual((payload / 'config/app.key').read_bytes(), b'a' * 64 + b'\n')
        self.assertTrue((payload / 'storage/privacy/a.erased').is_file())
        self.assertEqual(int((payload / 'storage/uploads/a.part').stat().st_mtime), 1700000000)
        self.assertEqual((payload / 'storage/.htaccess').read_bytes(), b'Require all denied\n')
        self.assertEqual((payload / 'config/local.php').read_bytes(), stage.CONFIG_WRAPPER)
        self.assertNotIn(b'original partial', stage.CONFIG_WRAPPER)
        self.assertIn(b'/etc/revupix/db-password', stage.CONFIG_WRAPPER)
        self.assertIn(b"'auto_start_worker' => false", stage.CONFIG_WRAPPER)
        for flag in stage.STOP_FLAGS:
            self.assertEqual((payload / flag).read_bytes(), stage.STOP_CONTENT)
        for name, mode in {'public/app.php': 0o640, 'config/local.php': 0o640,
                           'config/hostinger-original.php': 0o640, 'config/app.key': 0o660,
                           'modules/brand/config/auth.key': 0o660,
                           'storage/uploads/a.part': 0o660,
                           'storage/uploads': 0o2770, 'config': 0o2770,
                           'modules/brand/config': 0o2770, 'public': 0o2750}.items():
            with self.subTest(name=name):
                self.assertEqual(stat.S_IMODE((payload / name).stat().st_mode), mode)
                self.assertEqual((payload / name).stat().st_uid, os.getuid())
                self.assertEqual((payload / name).stat().st_gid, os.getgid())
        self.assertEqual(len(list(p for p in payload.rglob('*') if p.is_file())), len(entries))
        self.assertTrue(set(directories) >= stage.RUNTIME_DIRS)

    def test_changed_archive_after_plan_refused_before_extract(self):
        path = self.source_archive()
        plan = self.plan_source(path)
        with path.open('ab') as stream:
            stream.write(b'changed')
        output = self.root / 'output'
        output.mkdir()
        with stage.regular_input(path) as stream, self.assertRaises(stage.StageError):
            stage.extract_source(stream, plan, output)
        self.assertFalse(any(output.iterdir()))

    def test_commit_replaces_only_empty_prepared_target(self):
        target = self.root / 'target'
        target.mkdir()
        (target / 'config').mkdir()
        holding = self.root / 'holding'
        holding.mkdir()
        payload = holding / 'payload'
        payload.mkdir()
        (payload / 'new.txt').write_text('staged')
        stage.commit_payload(payload, target, holding)
        self.assertEqual((target / 'new.txt').read_text(), 'staged')
        self.assertFalse(any(holding.iterdir()))

    def test_failed_commit_restores_empty_target(self):
        target = self.root / 'target'
        target.mkdir()
        (target / 'config').mkdir()
        holding = self.root / 'holding'
        holding.mkdir()
        payload = holding / 'payload'
        payload.mkdir()
        (payload / 'new.txt').write_text('staged')
        real_rename = os.rename
        def fail_payload(source, destination):
            if source == payload:
                raise OSError('simulated rename failure')
            return real_rename(source, destination)
        with mock.patch.object(stage.os, 'rename', side_effect=fail_payload), self.assertRaises(OSError):
            stage.commit_payload(payload, target, holding)
        self.assertTrue((target / 'config').is_dir())
        self.assertFalse((target / 'new.txt').exists())
        self.assertEqual((payload / 'new.txt').read_text(), 'staged')
        self.assertFalse((holding / 'prepared-empty-directories').exists())

    def test_commit_refuses_new_file_without_deleting_it(self):
        target = self.root / 'target'
        target.mkdir()
        (target / 'existing.txt').write_text('keep')
        holding = self.root / 'holding'
        holding.mkdir()
        payload = holding / 'payload'
        payload.mkdir()
        with self.assertRaises(stage.StageError):
            stage.commit_payload(payload, target, holding)
        self.assertEqual((target / 'existing.txt').read_text(), 'keep')

    def test_input_symlink_and_fifo_refused(self):
        original = self.source_archive()
        link = self.root / 'source-link.tar.gz'
        link.symlink_to(original)
        with self.assertRaises(OSError), stage.regular_input(link):
            pass
        fifo = self.root / 'fifo'
        os.mkfifo(fifo)
        with self.assertRaises(stage.StageError), stage.regular_input(fifo):
            pass


class DirectoryCodeTests(unittest.TestCase):
    """Known synthetic manifests are pinned in-process only for these fixtures."""
    source_archive = StageFilesTests.source_archive

    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='revupix-directory-test-')
        self.root = Path(self.temporary.name)
        self.checkout = self.root / 'checkout'
        self.checkout.mkdir()
        self.original = {name: b'fixture\n' for name in stage.REQUIRED_CODE - {'BUILD_MANIFEST.json'}}
        self.original.update({
            'config/example.php': b'<?php\nreturn [];\n',
            'public/windows.php': b'<?php\r\nreturn "approved";\r\n',
            'public/binary.dat': b'\x00\xff\x01original\rdata\n',
            'storage/.htaccess': b'Require all denied\n',
        })
        manifest = {'release': stage.EXPECTED_RELEASE, 'files': {
            name: {'bytes': len(data), 'sha256': hashlib.sha256(data).hexdigest()}
            for name, data in self.original.items()
        }}
        self.original['BUILD_MANIFEST.json'] = (json.dumps(manifest, indent=2) + '\n').encode()
        for name, data in self.original.items():
            path = self.checkout / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
        self.trusted_hash = hashlib.sha256(self.original['BUILD_MANIFEST.json']).hexdigest()
        for attribute, value in (
            ('EXPECTED_MANIFEST_SHA256', self.trusted_hash),
            ('EXPECTED_RELEASE_FILES', len(self.original)),
        ):
            patcher = mock.patch.object(stage, attribute, value)
            patcher.start()
            self.addCleanup(patcher.stop)

    def tearDown(self):
        self.temporary.cleanup()

    def test_exact_directory_uses_only_declared_paths(self):
        extras = {
            '.git/config': b'not release data',
            'config/hosting-owner.php': b'<?php return ["extra" => "never copied"];',
            'storage/uploads/private.media': b'not release data',
            'legacy/public/app.php': b'old code',
        }
        for name, data in extras.items():
            path = self.checkout / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
        with mock.patch.object(stage, 'read_directory_file', wraps=stage.read_directory_file) as reader:
            verified = stage.verify_code_directory(self.checkout)
        self.assertEqual(verified.payload, self.original)
        self.assertFalse(verified.normalized_paths)
        accessed = {call.args[1] for call in reader.call_args_list}
        self.assertEqual(accessed, set(self.original))
        self.assertFalse(accessed & extras.keys())
        report = stage.directory_report(verified)
        self.assertEqual(report['release_files_verified'], len(self.original))
        self.assertEqual(report['files_matching_exactly'], len(self.original))

    def test_lf_checkout_recovers_exact_original_crlf_bytes(self):
        name = 'public/windows.php'
        (self.checkout / name).write_bytes(self.original[name].replace(b'\r\n', b'\n'))
        verified = stage.verify_code_directory(self.checkout)
        self.assertEqual(verified.payload, self.original)
        self.assertEqual(verified.normalized_paths, (name,))
        self.assertEqual(stage.directory_report(verified)['files_recovered_from_lf_to_original_crlf'], 1)
        # Verification itself must not rewrite the user's checkout.
        self.assertNotIn(b'\r', (self.checkout / name).read_bytes())

    def test_mixed_line_endings_require_the_pinned_position_recipe_and_hash(self):
        name = 'public/mixed.css'
        for original, minority in ((b'A\r\nB\nC\r\n', 'lf'), (b'A\nB\r\nC\n', 'crlf')):
            checksum = hashlib.sha256(original).hexdigest()
            checkout = original.replace(b'\r\n', b'\n')
            with self.subTest(minority=minority):
                with self.assertRaises(stage.StageError):
                    stage.canonical_directory_bytes(name, checkout, len(original), checksum)
                with mock.patch.dict(stage.PINNED_MIXED_NEWLINES,
                                     {name: (checksum, 3, minority, (2,))}):
                    self.assertEqual(stage.canonical_directory_bytes(name, checkout, len(original), checksum),
                                     (original, True))
                    with self.assertRaises(stage.StageError):
                        stage.canonical_directory_bytes(name, checkout.replace(b'B', b'X'), len(original), checksum)
                    with self.assertRaises(stage.StageError):
                        stage.canonical_directory_bytes(name, checkout, len(original), '0' * 64)

    def test_manifest_tampering_rejected_before_any_release_file_read(self):
        path = self.checkout / 'BUILD_MANIFEST.json'
        manifest = json.loads(path.read_bytes())
        manifest['files']['public/app.php']['sha256'] = '0' * 64
        path.write_text(json.dumps(manifest))
        with mock.patch.object(stage, 'read_directory_file', wraps=stage.read_directory_file) as reader:
            with self.assertRaises(stage.StageError):
                stage.verify_code_directory(self.checkout)
        self.assertEqual([call.args[1] for call in reader.call_args_list], ['BUILD_MANIFEST.json'])

    def test_substantive_change_cannot_pass_as_line_ending_recovery(self):
        name = 'public/windows.php'
        altered = self.original[name].replace(b'approved', b'modified').replace(b'\r\n', b'\n')
        (self.checkout / name).write_bytes(altered)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_binary_change_is_not_repaired(self):
        name = 'public/binary.dat'
        altered = self.original[name].replace(b'original', b'modified')
        (self.checkout / name).write_bytes(altered)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_missing_declared_file_rejected(self):
        (self.checkout / 'public/app.php').unlink()
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_oversized_declared_file_rejected(self):
        (self.checkout / 'public/app.php').write_bytes(b'x' * 1000)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_required_file_symlink_rejected_even_with_correct_bytes(self):
        name = 'public/app.php'
        outside = self.root / 'outside.php'
        outside.write_bytes(self.original[name])
        (self.checkout / name).unlink()
        (self.checkout / name).symlink_to(outside)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_required_parent_directory_symlink_rejected(self):
        actual = self.root / 'public-elsewhere'
        (self.checkout / 'public').rename(actual)
        (self.checkout / 'public').symlink_to(actual, target_is_directory=True)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_checkout_root_and_parent_symlinks_rejected(self):
        link = self.root / 'checkout-link'
        link.symlink_to(self.checkout, target_is_directory=True)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(link)
        parent_link = self.root / 'parent-link'
        parent_link.symlink_to(self.root, target_is_directory=True)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(parent_link / 'checkout')

    def test_required_fifo_rejected_without_waiting(self):
        path = self.checkout / 'public/app.php'
        path.unlink()
        os.mkfifo(path)
        with self.assertRaises(stage.StageError):
            stage.verify_code_directory(self.checkout)

    def test_unselected_extra_symlink_is_never_followed(self):
        (self.checkout / 'extra-private-link').symlink_to('/does/not/exist')
        verified = stage.verify_code_directory(self.checkout)
        self.assertEqual(verified.payload, self.original)

    def test_read_only_cli_does_not_prepare_server_or_create_temp_archive(self):
        output = io.StringIO()
        with mock.patch.object(stage, 'environment_identity', side_effect=AssertionError('server preflight called')), \
                mock.patch.object(stage, 'regular_input', side_effect=AssertionError('source archive opened')), \
                mock.patch.object(stage.tempfile, 'TemporaryFile', side_effect=AssertionError('temporary archive written')), \
                contextlib.redirect_stdout(output):
            result = stage.main(['--verify-code-directory', str(self.checkout)])
        self.assertEqual(result, 0)
        report = json.loads(output.getvalue())
        self.assertEqual(report['status'], 'verified_code_directory')
        self.assertFalse(report['application_installed'])
        self.assertFalse(report['source_archive_opened'])
        self.assertFalse(report['database_opened'])

    def test_cli_modes_are_exclusive_and_staging_requires_source(self):
        invalid = [
            ['--code-archive', 'a.zip', '--code-directory', 'checkout', '--source-archive', 'source.tar.gz'],
            ['--verify-code-directory', 'checkout', '--source-archive', 'source.tar.gz'],
            ['--code-directory', 'checkout'],
            ['--code-archive', 'a.zip'],
            ['--verify-code-directory', 'checkout', '--code-archive', 'a.zip'],
        ]
        for args in invalid:
            with self.subTest(args=args), contextlib.redirect_stderr(io.StringIO()), self.assertRaises(SystemExit):
                stage.parse_arguments(args)
        valid = stage.parse_arguments(['--code-directory', 'checkout', '--source-archive', 'source.tar.gz'])
        self.assertEqual(valid.code_directory, Path('checkout'))
        self.assertEqual(valid.source_archive, Path('source.tar.gz'))

    def test_directory_staging_installs_only_canonical_release_and_hostinger_private_state(self):
        (self.checkout / 'public/windows.php').write_bytes(self.original['public/windows.php'].replace(b'\r\n', b'\n'))
        (self.checkout / 'config/hosting-owner.php').write_bytes(b'<?php return ["wrong" => true];')
        (self.checkout / '.git').mkdir()
        (self.checkout / '.git/config').write_bytes(b'never install this')
        verified = stage.verify_code_directory(self.checkout)
        source_path = self.source_archive([
            ('config/hosting-owner.php', b'<?php return ["source" => true];'),
            ('storage/uploads/a.part', b'original partial upload'),
        ])
        output = self.root / 'payload'
        output.mkdir()
        with tempfile.TemporaryFile(mode='w+b') as code_stream, stage.regular_input(source_path) as source_stream:
            code_plan = stage.directory_code_stream(verified, code_stream)
            source_plan = stage.source_plan(source_stream)
            entries, _ = stage.stage_payload(code_stream, source_stream, code_plan, source_plan,
                                              output, os.getuid(), os.getgid())
        self.assertFalse((output / '.git').exists())
        self.assertEqual((output / 'config/hosting-owner.php').read_bytes(), b'<?php return ["source" => true];')
        self.assertEqual((output / 'public/windows.php').read_bytes(), self.original['public/windows.php'])
        self.assertEqual((output / 'storage/uploads/a.part').read_bytes(), b'original partial upload')
        for name, entry in entries.items():
            self.assertEqual(hashlib.sha256((output / name).read_bytes()).hexdigest(), entry.sha256)
        self.assertTrue(all((output / name).is_file() for name in stage.STOP_FLAGS))


if __name__ == '__main__':
    unittest.main(verbosity=2)
