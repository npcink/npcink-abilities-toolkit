"""Check the shipped Chinese translations against live WordPress source strings."""
import re
import subprocess
import tempfile
from pathlib import Path

import polib

ROOT = Path(__file__).resolve().parents[1]
DOMAIN = 'npcink-abilities-toolkit'
BASE = ROOT / 'languages' / DOMAIN
# Product names and technical labels intentionally displayed verbatim.
VERBATIM = { 'Npcink Abilities Toolkit', 'Npcink', 'Host', 'WordPress', 'Abilities API',
             'HTTPS', 'REST API', 'WordPress HTTPS', '%1$s · WordPress %2$s', 'WordPress %s' }

# Verified native labels only; custom settings labels must use the plugin domain.
CORE_LABELS = {
    'Site Title', 'Tagline', 'Site Icon', 'Date Format', 'Time Format', 'Week Starts On',
    'Default Post Category', 'Default Post Format', 'For each post in a feed, include',
    'Your homepage displays', 'Allow people to submit comments on new posts',
    'Allow link notifications from other blogs (pingbacks and trackbacks) on new posts',
    'Attempt to notify any blogs linked to from the post', 'Anyone posts a comment',
    'A comment is held for moderation', 'Anyone posts a note',
    'Comment must be manually approved', 'Comment author must fill out name and email',
    'Comment author must have a previously approved comment',
    'Users must be registered and logged in to comment',
    'Automatically close comments on old posts', 'Enable threaded (nested) comments',
    'Break comments into pages', 'Show Avatars', 'Maximum Rating', 'Default Avatar',
    'Crop thumbnail to exact dimensions',
    'Organize my uploads into month- and year-based folders', 'Mystery Person', 'Blank',
    'Gravatar Logo', 'Identicon (Generated)', 'Wavatar (Generated)', 'MonsterID (Generated)',
    'Retro (Generated)', 'RoboHash (Generated)', 'Initials (Generated)', 'Color (Generated)',
    'Your latest posts', 'None',
}


def index(entries):
    return {(e.msgctxt, e.msgid, e.msgid_plural): e for e in entries if not e.obsolete}


def extract(path, *options):
    subprocess.run(['wp', 'i18n', 'make-pot', '.', str(path), '--skip-audit',
                    '--exclude=build,dist,tests,examples,scripts,marketing,vendor,docs',
                    *options], cwd=ROOT, check=True)
    return index(polib.pofile(str(path)))


with tempfile.TemporaryDirectory() as tmp:
    source = extract(Path(tmp) / 'plugin.pot', '--domain=' + DOMAIN)
    all_domains = extract(Path(tmp) / 'all.pot', '--ignore-domain')

if not source:
    raise SystemExit('No Toolkit strings extracted.')

template = index(polib.pofile(f'{BASE}.pot'))
po = index(polib.pofile(f'{BASE}-zh_CN.po'))
mo = index(polib.mofile(f'{BASE}-zh_CN.mo'))
errors = []
for key, entry in all_domains.items():
    locations = set(source[key].occurrences) if key in source else set()
    for file, line in set(entry.occurrences) - locations:
        # The settings catalog reuses native WordPress labels from the core domain.
        if file != 'includes/Support/Site_Settings.php' or entry.msgid not in CORE_LABELS:
            errors.append(f'{file}:{line}: missing Toolkit text domain: {entry.msgid}')

for key, entry in source.items():
    if key not in template:
        errors.append(f'Missing POT entry: {entry.msgid}')
    if key not in po or not po[key].translated():
        errors.append(f'Missing or fuzzy zh_CN translation: {entry.msgid}')
        continue
    text = po[key].msgstr_plural.get(0, '') if entry.msgid_plural else po[key].msgstr
    if not re.search('[一-鿿]', text) and not (text == entry.msgid and text in VERBATIM):
        errors.append(f'Expected Chinese text: {entry.msgid}')
    if key not in mo or (mo[key].msgstr, mo[key].msgstr_plural) != (po[key].msgstr, po[key].msgstr_plural):
        errors.append(f'Missing or stale zh_CN MO entry: {entry.msgid}')

if errors:
    raise SystemExit('\n'.join(errors))
print(f'zh_CN: {len(source)} source strings verified against POT, PO and MO.')
