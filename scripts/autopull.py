#!/usr/bin/env python3
"""
Daemon autopull ringan untuk PBDRC di Termux Android.
Hanya menggunakan Python 3 standard library (tanpa dependensi pip).

Cara kerja:
- Memeriksa `git ls-remote origin main` secara berkala (default 60 detik).
- Bila SHA remote berbeda dari HEAD lokal:
  - Cek working tree bersih (`git status --porcelain`), lewati bila ada perubahan lokal.
  - Jalankan `git fetch origin main` + `git merge --ff-only origin/main` (tanpa reset paksa).
  - Catat SHA lama -> SHA baru dan daftar file berubah ke logs/autopull.log.
  - Bila ada perubahan di deploy/ atau scripts/, beri peringatan RESTART DIPERLUKAN
    tanpa me-restart nginx/PHP-FPM otomatis (agar koneksi SSE pemain tidak terputus).
"""

import argparse
import base64
import logging
import os
import re
import signal
import subprocess
import sys
import time
from pathlib import Path
from typing import Dict, List, Optional, Tuple
from urllib.parse import urlparse

DEFAULT_INTERVAL_SEC = 60
DEFAULT_BRANCH = "main"
DEFAULT_EXPECTED_REPO = "megalodon-source/pbdrc"
DEFAULT_ENV_FILE = "~/.config/pbdrc/.env"
RESTART_REQUIRED_PREFIXES = ("deploy/", "scripts/")
APP_CODE_PREFIXES = ("public/", "api/", "sql/")
IGNORED_UNTRACKED_PATHS = {
    "runtime/autopull.pid",
    "runtime/",
    "logs/autopull.log",
    "logs/",
}

_STOP_REQUESTED = False


def _handle_signal(signum: int, _frame: object) -> None:
    global _STOP_REQUESTED
    _STOP_REQUESTED = True


def setup_logger(log_file: Path) -> logging.Logger:
    log_file.parent.mkdir(parents=True, exist_ok=True)
    logger = logging.getLogger("pbdrc.autopull")
    logger.setLevel(logging.INFO)
    logger.handlers.clear()
    logger.propagate = False

    formatter = logging.Formatter(
        fmt="%(asctime)s [%(levelname)s] %(message)s",
        datefmt="%Y-%m-%d %H:%M:%S",
    )

    file_handler = logging.FileHandler(log_file, encoding="utf-8")
    file_handler.setFormatter(formatter)
    logger.addHandler(file_handler)

    stream_handler = logging.StreamHandler(sys.stdout)
    stream_handler.setFormatter(formatter)
    logger.addHandler(stream_handler)

    return logger


def parse_env_file(path: Path) -> Dict[str, str]:
    values: Dict[str, str] = {}
    if not path.is_file():
        return values
    try:
        with path.open("r", encoding="utf-8") as fh:
            for raw_line in fh:
                line = raw_line.strip()
                if not line or line.startswith("#"):
                    continue
                if line.startswith("export "):
                    line = line[len("export "):].strip()
                if "=" not in line:
                    continue
                key, val = line.split("=", 1)
                key = key.strip()
                val = val.strip()
                if len(val) >= 2 and val[0] == val[-1] and val[0] in ("'", '"'):
                    val = val[1:-1]
                if key:
                    values[key] = val
    except OSError:
        return values
    return values


def resolve_git_token(repo_dir: Path, env_file_override: Optional[str] = None) -> Optional[str]:
    direct = os.environ.get("GIT_TOKEN", "").strip()
    if direct:
        return direct

    candidates: List[Path] = []
    if env_file_override:
        candidates.append(Path(env_file_override).expanduser())
    elif os.environ.get("AUTOPULL_ENV_FILE", "").strip():
        candidates.append(Path(os.environ["AUTOPULL_ENV_FILE"].strip()).expanduser())
    else:
        candidates.append(Path(DEFAULT_ENV_FILE).expanduser())
    candidates.append(repo_dir / ".env")

    for candidate in candidates:
        parsed = parse_env_file(candidate)
        tok = parsed.get("GIT_TOKEN", "").strip()
        if tok:
            return tok

    return None


def redact_secrets(text: str, token: Optional[str]) -> str:
    if not text:
        return text
    sanitized = text
    if token:
        sanitized = sanitized.replace(token, "[REDACTED]")
        b64 = base64.b64encode(f"x-access-token:{token}".encode("utf-8")).decode("ascii")
        sanitized = sanitized.replace(b64, "[REDACTED]")
    # Bersihkan pola kredensial URL atau token GitHub umum bila muncul di output git
    sanitized = re.sub(r"(https?://)([^/\s@]+)@", r"\1[REDACTED]@", sanitized)
    sanitized = re.sub(r"\b(github_pat_[A-Za-z0-9_]+|ghp_[A-Za-z0-9]+|gho_[A-Za-z0-9]+)\b", "[REDACTED]", sanitized)
    return sanitized


def build_git_env(remote_url: str, token: Optional[str]) -> Dict[str, str]:
    env = os.environ.copy()
    env["GIT_TERMINAL_PROMPT"] = "0"
    env["GCM_INTERACTIVE"] = "never"

    if token and remote_url.lower().startswith(("http://", "https://")):
        parsed = urlparse(remote_url)
        host_prefix = f"{parsed.scheme}://{parsed.netloc}/"
        b64 = base64.b64encode(f"x-access-token:{token}".encode("utf-8")).decode("ascii")
        env["GIT_CONFIG_COUNT"] = "1"
        env["GIT_CONFIG_KEY_0"] = f"http.{host_prefix}.extraHeader"
        env["GIT_CONFIG_VALUE_0"] = f"AUTHORIZATION: basic {b64}"

    return env


def run_git(
    repo_dir: Path,
    args: List[str],
    remote_url: str = "",
    token: Optional[str] = None,
    timeout: int = 30,
) -> Tuple[int, str, str]:
    env = build_git_env(remote_url, token)
    try:
        proc = subprocess.run(
            ["git"] + args,
            cwd=str(repo_dir),
            env=env,
            capture_output=True,
            text=True,
            timeout=timeout,
            check=False,
        )
        return (
            proc.returncode,
            redact_secrets(proc.stdout.rstrip("\r\n"), token),
            redact_secrets(proc.stderr.rstrip("\r\n"), token),
        )
    except subprocess.TimeoutExpired:
        return (124, "", f"Perintah git timeout setelah {timeout} detik.")
    except OSError as exc:
        return (127, "", redact_secrets(f"Gagal menjalankan git: {exc}", token))


def is_local_file_remote(remote_url: str) -> bool:
    lower = remote_url.lower()
    return lower.startswith("file://") or os.path.isdir(remote_url)


def validate_repo_and_remote(
    repo_dir: Path,
    expected_repo: str,
    logger: logging.Logger,
) -> Optional[str]:
    if not repo_dir.is_dir():
        logger.error("Direktori repo tidak ditemukan: %s", repo_dir)
        return None

    rc, out, err = run_git(repo_dir, ["rev-parse", "--is-inside-work-tree"])
    if rc != 0 or out.lower() != "true":
        logger.error("Direktori bukan repository git yang valid: %s (%s)", repo_dir, err or "bukan git repo")
        return None

    rc, remote_url, err = run_git(repo_dir, ["remote", "get-url", "origin"])
    if rc != 0 or not remote_url:
        logger.error("Remote 'origin' tidak ditemukan pada repo ini (%s).", err or "origin kosong")
        return None

    expected_slug = expected_repo.strip().strip("/").lower()
    if expected_slug.endswith(".git"):
        expected_slug = expected_slug[:-4]
    expected_name = expected_slug.split("/")[-1]

    # Izinkan remote GitHub (HTTPS/SSH) yang mengarah persis ke expected_slug (default: megalodon-source/pbdrc)
    normalized = remote_url.strip().rstrip("/")
    matched = False

    https_match = re.match(r"^https?://(?:[^/@]+@)?github\.com/([^/]+/[^/]+?)(?:\.git)?$", normalized, re.IGNORECASE)
    ssh_match = re.match(r"^(?:ssh://)?git@github\.com[:/]([^/]+/[^/]+?)(?:\.git)?$", normalized, re.IGNORECASE)
    if https_match and https_match.group(1).lower() == expected_slug:
        matched = True
    elif ssh_match and ssh_match.group(1).lower() == expected_slug:
        matched = True
    elif is_local_file_remote(normalized):
        # Untuk pengujian lokal dengan bare repo file:// — pastikan nama repo cocok (mis. .../pbdrc.git)
        parsed_path = urlparse(normalized).path if normalized.lower().startswith("file://") else normalized
        base = os.path.basename(parsed_path.rstrip("/\\")).lower()
        if base.endswith(".git"):
            base = base[:-4]
        if base == expected_name:
            matched = True

    if not matched:
        logger.error(
            "Remote 'origin' tidak mengarah ke repo PBDRC yang diharapkan (%s). URL saat ini: %s",
            expected_slug,
            redact_secrets(remote_url, None),
        )
        return None

    return remote_url


def is_auth_error(stderr_text: str) -> bool:
    lower = stderr_text.lower()
    markers = (
        "authentication failed",
        "could not read username",
        "could not read password",
        "invalid username or password",
        "access denied",
        "repository not found",
        "returned error: 401",
        "returned error: 403",
        "terminal prompts disabled",
    )
    return any(m in lower for m in markers)


def get_dirty_paths(repo_dir: Path) -> Tuple[bool, List[str], str]:
    rc, out, err = run_git(repo_dir, ["status", "--porcelain", "-uall"])
    if rc != 0:
        return (False, [], err or "git status gagal")
    dirty: List[str] = []
    for raw_line in out.splitlines():
        if not raw_line.strip():
            continue
        status_code = raw_line[:2]
        path_part = raw_line[3:].strip()
        if status_code == "??" and path_part in IGNORED_UNTRACKED_PATHS:
            continue
        dirty.append(raw_line)
    return (True, dirty, "")


def run_one_cycle(
    repo_dir: Path,
    remote_url: str,
    branch: str,
    dry_run: bool,
    env_file: Optional[str],
    logger: logging.Logger,
) -> bool:
    token: Optional[str] = None
    if remote_url.lower().startswith(("http://", "https://")):
        token = resolve_git_token(repo_dir, env_file)
        if not token:
            logger.error(
                "Token tidak ditemukan / autentikasi gagal: set env GIT_TOKEN atau siapkan %s.",
                env_file or DEFAULT_ENV_FILE,
            )
            return False

    # 1. Ambil SHA remote terbaru
    rc, out, err = run_git(
        repo_dir,
        ["ls-remote", "origin", f"refs/heads/{branch}"],
        remote_url=remote_url,
        token=token,
        timeout=30,
    )
    if rc != 0:
        if is_auth_error(err):
            logger.error("Token tidak ditemukan / autentikasi gagal saat memeriksa remote origin/%s.", branch)
        else:
            logger.error("Gagal menghubungi remote origin/%s (offline/jaringan): %s", branch, err or f"exit {rc}")
        return False

    remote_sha = ""
    for line in out.splitlines():
        parts = line.split()
        if len(parts) >= 2 and parts[1] == f"refs/heads/{branch}":
            remote_sha = parts[0].strip()
            break
    if not remote_sha:
        logger.error("Branch '%s' tidak ditemukan pada remote origin.", branch)
        return False

    # 2. Ambil SHA lokal HEAD
    rc, local_sha, err = run_git(repo_dir, ["rev-parse", "HEAD"])
    if rc != 0 or not local_sha:
        logger.error("Gagal membaca SHA lokal HEAD: %s", err or f"exit {rc}")
        return False

    if remote_sha == local_sha:
        logger.info("Sudah terbaru (%s). Tidak ada perubahan baru.", local_sha[:7])
        return True

    # 3. Mode dry-run: hanya laporkan perbedaan tanpa fetch/merge
    if dry_run:
        logger.info(
            "[DRY-RUN] Perubahan baru terdeteksi di origin/%s: %s -> %s. Akan di-pull saat mode normal.",
            branch,
            local_sha[:7],
            remote_sha[:7],
        )
        return True

    # 4. Pastikan working tree bersih sebelum pull
    ok_status, dirty_lines, status_err = get_dirty_paths(repo_dir)
    if not ok_status:
        logger.error("Gagal memeriksa status working tree: %s", status_err)
        return False
    if dirty_lines:
        logger.warning(
            "Working tree tidak bersih (%d perubahan lokal). Pull dilewati agar tidak menimpa perubahan lokal.",
            len(dirty_lines),
        )
        return False

    # 5. Fetch & fast-forward merge saja (JANGAN pernah reset --hard / checkout --force / clean -f)
    rc, _out, err = run_git(
        repo_dir,
        ["fetch", "origin", branch],
        remote_url=remote_url,
        token=token,
        timeout=60,
    )
    if rc != 0:
        if is_auth_error(err):
            logger.error("Token tidak ditemukan / autentikasi gagal saat git fetch origin/%s.", branch)
        else:
            logger.error("Gagal git fetch origin/%s: %s", branch, err or f"exit {rc}")
        return False

    rc, _out, err = run_git(repo_dir, ["merge", "--ff-only", f"origin/{branch}"], timeout=30)
    if rc != 0:
        logger.error(
            "Gagal git merge --ff-only origin/%s (bukan fast-forward atau konflik). Pull dilewati tanpa paksa: %s",
            branch,
            err or f"exit {rc}",
        )
        return False

    rc, new_sha, _err = run_git(repo_dir, ["rev-parse", "HEAD"])
    if rc != 0 or not new_sha:
        new_sha = remote_sha

    rc, diff_out, _err = run_git(repo_dir, ["diff", "--name-only", local_sha, new_sha])
    changed_files = [line.strip() for line in diff_out.splitlines() if line.strip()] if rc == 0 else []

    logger.info("Pull berhasil: %s -> %s", local_sha[:7], new_sha[:7])
    if changed_files:
        logger.info("File berubah (%d): %s", len(changed_files), ", ".join(changed_files))
    else:
        logger.info("Tidak ada daftar file berubah pada diff.")

    # 6. Evaluasi dampak pasca-pull (tanpa auto-restart agar koneksi SSE pemain tidak putus)
    needs_restart = any(
        f.startswith(RESTART_REQUIRED_PREFIXES) for f in changed_files
    )
    if needs_restart:
        logger.warning("RESTART DIPERLUKAN: jalankan scripts/stop.sh lalu scripts/start.sh")
    elif changed_files and all(f.startswith(APP_CODE_PREFIXES) for f in changed_files):
        logger.info("Perubahan hanya pada kode aplikasi (public/api/sql) — langsung aktif tanpa restart.")
    else:
        logger.info("Selesai pull — tidak perlu restart layanan.")

    return True


def resolve_interval(cli_interval: Optional[int]) -> int:
    if cli_interval is not None:
        val = cli_interval
    else:
        env_raw = os.environ.get("AUTOPULL_INTERVAL_SEC", "").strip()
        if env_raw:
            try:
                val = int(env_raw)
            except ValueError:
                raise ValueError(f"AUTOPULL_INTERVAL_SEC tidak valid: {env_raw!r}")
        else:
            val = DEFAULT_INTERVAL_SEC
    if val < 1:
        raise ValueError("Interval polling minimal 1 detik.")
    return val


def parse_args(argv: Optional[List[str]] = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="PBDRC Auto-pull daemon ringan untuk Termux Android (Python 3 stdlib).",
    )
    parser.add_argument(
        "--interval",
        type=int,
        default=None,
        help="Interval polling dalam detik (default: 60 atau env AUTOPULL_INTERVAL_SEC).",
    )
    parser.add_argument(
        "--once",
        action="store_true",
        help="Jalankan satu siklus pemeriksaan lalu keluar.",
    )
    parser.add_argument(
        "--dry-run",
        action="store_true",
        help="Hanya cek SHA remote vs lokal dan catat log, tanpa fetch/merge.",
    )
    parser.add_argument(
        "--repo",
        type=str,
        default=None,
        help="Path direktori repo git (default: folder root proyek ini).",
    )
    parser.add_argument(
        "--branch",
        type=str,
        default=DEFAULT_BRANCH,
        help="Nama branch target (default: main).",
    )
    parser.add_argument(
        "--env-file",
        type=str,
        default=None,
        help="Path file env berisi GIT_TOKEN (default: ~/.config/pbdrc/.env).",
    )
    parser.add_argument(
        "--expected-repo",
        type=str,
        default=None,
        help="Slug repo yang diharapkan (default: megalodon-source/pbdrc atau env AUTOPULL_EXPECTED_REPO).",
    )
    return parser.parse_args(argv)


def main(argv: Optional[List[str]] = None) -> int:
    args = parse_args(argv)

    repo_dir = Path(args.repo).resolve() if args.repo else Path(__file__).resolve().parent.parent
    logger = setup_logger(repo_dir / "logs" / "autopull.log")

    try:
        interval = resolve_interval(args.interval)
    except ValueError as exc:
        logger.error("%s", exc)
        return 1

    expected_repo = (
        args.expected_repo
        or os.environ.get("AUTOPULL_EXPECTED_REPO", "").strip()
        or DEFAULT_EXPECTED_REPO
    )

    remote_url = validate_repo_and_remote(repo_dir, expected_repo, logger)
    if not remote_url:
        return 1

    signal.signal(signal.SIGINT, _handle_signal)
    if hasattr(signal, "SIGTERM"):
        signal.signal(signal.SIGTERM, _handle_signal)

    mode_desc = []
    if args.once:
        mode_desc.append("once")
    if args.dry_run:
        mode_desc.append("dry-run")
    mode_label = ",".join(mode_desc) if mode_desc else "daemon"

    logger.info(
        "PBDRC Auto-pull dimulai (mode=%s, branch=%s, interval=%ds, repo=%s).",
        mode_label,
        args.branch,
        interval,
        repo_dir,
    )

    if args.once:
        ok = run_one_cycle(repo_dir, remote_url, args.branch, args.dry_run, args.env_file, logger)
        return 0 if ok else 1

    while not _STOP_REQUESTED:
        try:
            run_one_cycle(repo_dir, remote_url, args.branch, args.dry_run, args.env_file, logger)
        except Exception as exc:
            # Pertahanan terakhir: daemon tidak boleh crash pada error tak terduga
            logger.error("Kesalahan tak terduga pada siklus autopull: %s", redact_secrets(str(exc), None))

        slept = 0
        while slept < interval and not _STOP_REQUESTED:
            step = min(1, interval - slept)
            time.sleep(step)
            slept += step

    logger.info("PBDRC Auto-pull dihentikan dengan bersih.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
