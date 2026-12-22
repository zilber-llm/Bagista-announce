#!/usr/bin/env python3
"""Require explicit review of non-automatable gates for an immutable candidate."""
import hashlib,json,os,pathlib,subprocess,sys
root=pathlib.Path(__file__).resolve().parents[2]
def git(*args): return subprocess.check_output(['git','-C',str(root),*args])
sha=git('rev-parse','HEAD').decode().strip()
archive=hashlib.sha256(git('archive','--format=tar','HEAD')).hexdigest()
required={'architecture-and-conventions','translation-semantics','native-theme-and-custom-theme','failure-and-mutation-evidence','full-review-checklist','exact-artifact-install'}
name=os.environ.get('QUALITY_ATTESTATION')
if not name:
 print(f'RELEASE BLOCKED: missing QUALITY_ATTESTATION for {sha}; archive sha256 {archive}',file=sys.stderr)
 print('Required review entries: '+', '.join(sorted(required)),file=sys.stderr)
 sys.exit(1)
try:
 a=json.loads(pathlib.Path(name).read_text())
 assert a['commit']==sha and a['archive_sha256']==archive, 'Review is for a different candidate'
 assert set(a['reviews'])==required, 'Review inventory incomplete or unexpected'
 for k in required:
  row=a['reviews'][k]
  assert row['result']=='passed' and row['reviewer'].strip() and row['evidence'].strip(), f'Missing reviewed evidence: {k}'
except (AssertionError, KeyError, TypeError, OSError, ValueError) as e:
 print('RELEASE BLOCKED: '+str(e),file=sys.stderr);sys.exit(1)
print('Explicit review attestation matches the immutable candidate')
