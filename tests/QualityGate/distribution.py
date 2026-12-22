#!/usr/bin/env python3
"""Check links and public release identity from the actual exported archive (offline)."""
import io, os, pathlib, re, subprocess, sys, tarfile
root = pathlib.Path(__file__).resolve().parents[2]
archive = subprocess.check_output(["git","-C",str(root),"archive","--format=tar", os.environ.get("QUALITY_REF","HEAD")])
errors=[]
with tarfile.open(fileobj=io.BytesIO(archive)) as tar:
    paths={m.name.rstrip("/") for m in tar.getmembers()}
    for required in ("README.md","CHANGELOG.md","LICENSE","composer.json","src/Resources/manifest.php"):
        if required not in paths:
            errors.append(f"Required artifact missing: {required}")
    for path in sorted(paths):
        if path == "AGENTS.md" or path.startswith((".github/","tests/","docs/review-evidence/")):
            errors.append(f"Internal material published: {path}")
        if not path.endswith(".md"):
            continue
        member=tar.extractfile(path)
        if member is None:
            continue
        body=member.read().decode()
        # Markdown links to paths must resolve inside the distribution; explicit HTTPS links belong to external docs.
        for link in re.findall(r"(?<!!)\[[^\]\n]+\]\(([^\s)]+)\)",body):
            link=link.split("#",1)[0].split("?",1)[0]
            if not link or re.match(r"^[A-Za-z][A-Za-z0-9+.-]*:",link):
                continue
            import posixpath
            target=posixpath.normpath(posixpath.join(posixpath.dirname(path),link))
            if target not in paths:
                errors.append(f"{path}: broken archive link {link} -> {target}")
print("\n".join(f"FAIL: {error}" for error in errors))
print(f"Distribution contract: {len(paths)} members, {len(errors)} failures")
sys.exit(bool(errors))
