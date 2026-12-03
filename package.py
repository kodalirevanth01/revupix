"""Compatibility entry point for the allowlisted source release builder.
The former recursive scan could include installer credentials and project copies.
See build-release.py for build and verification options.
"""
from pathlib import Path
import runpy
runpy.run_path(str(Path(__file__).with_name('build-release.py')),run_name='__main__')
