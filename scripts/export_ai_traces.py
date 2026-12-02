#!/usr/bin/env python3
"""
Exporte les traces d'usage de l'IA (Claude Code) en une archive ZIP pour le PFE Challenge.

Ce que fait le script :
1. lit les sessions Claude Code de CE projet (~/.claude/projects/<dossier-du-projet>/*.jsonl) ;
2. en extrait une SÉLECTION lisible (Markdown) : messages de l'utilisateur, réponses de l'agent,
   une ligne par outil utilisé (sans les longues sorties) ; les rappels système et le
   raisonnement interne ne sont pas repris ;
3. exclut les passages listés dans <traces>/exclusions.txt (marqueur de début / marqueur de fin) ;
4. MASQUE les données personnelles et les secrets (emails, chemins personnels, jetons, clés…)
   et affiche ce qui a été masqué ;
5. ajoute CLAUDE.md (règles données à l'agent), JOURNAL.md et LISEZMOI.md, puis crée le ZIP.

Usage :
    python scripts/export_ai_traces.py [--traces ../medialien-ai-traces] [--out ../medialien-ai-traces.zip]
"""

from __future__ import annotations

import argparse
import json
import re
import sys
import zipfile
from collections import Counter
from pathlib import Path

# --------------------------------------------------------------------------- masquage

MASKS: list[tuple[str, re.Pattern[str], str]] = [
    # Emails, sauf les adresses fictives de démo/test et l'adresse publique du challenge.
    ('email', re.compile(r'[A-Za-z0-9._%+-]+@(?!(?:medialien|maktaba|exemple|test)\.test\b|example\.com\b|anthropic\.com\b|educationmedia\.ma\b)[A-Za-z0-9.-]+\.[A-Za-z]{2,}'), '[email masqué]'),
    ('chemin Windows personnel', re.compile(r'(?i)([A-Z]:\\{1,2}Users\\{1,2})[^\\/\s"\'`»)]+'), r'\1<utilisateur>'),
    ('chemin Unix personnel', re.compile(r'(?i)(/(?:c/)?(?:Users|home)/)[^/\s"\'`»)]+'), r'\1<utilisateur>'),
    # Nom d'utilisateur du système, en mot entier (un prénom qui le contient n'est pas touché).
    ('nom d\'utilisateur du système', re.compile(r'(?i)\b' + re.escape(Path.home().name) + r'\b'), '<utilisateur>'),
    ('dossier de session Claude', re.compile(r'(?i)C--Users-[A-Za-z0-9_]+'), 'C--Users-<utilisateur>'),
    ('jeton GitHub', re.compile(r'\b(?:ghp|gho|ghu|ghs|github_pat)_[A-Za-z0-9_]{20,}\b'), '[jeton masqué]'),
    ('clé API', re.compile(r'\b(?:sk-[A-Za-z0-9_-]{20,}|AKIA[0-9A-Z]{16})\b'), '[clé masquée]'),
    ('APP_SECRET', re.compile(r'(APP_SECRET\s*=\s*)[0-9a-fA-F]{16,}'), r'\1[secret masqué]'),
    ('clé privée', re.compile(r'-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----', re.S), '[clé privée masquée]'),
]


class Masker:
    def __init__(self) -> None:
        self.counts: Counter[str] = Counter()
        self.samples: dict[str, set[str]] = {}

    def __call__(self, text: str) -> str:
        for label, pattern, replacement in MASKS:
            def repl(m: re.Match[str], label: str = label, replacement: str = replacement) -> str:
                self.counts[label] += 1
                original = m.group(0)
                self.samples.setdefault(label, set()).add(original[:4] + '…' if len(original) > 8 else '…')
                return m.expand(replacement)
            text = pattern.sub(repl, text)
        return text


# --------------------------------------------------------------------------- extraction

SYSTEM_TAGS = re.compile(r'<(system-reminder|command-[a-z-]+|local-command-[a-z-]+)>.*?</\1>', re.S)


def text_of(content: object) -> list[tuple[str, str]]:
    """(genre, texte) pour chaque bloc utile d'un message."""
    if isinstance(content, str):
        return [('text', content)]
    blocks: list[tuple[str, str]] = []
    for block in content if isinstance(content, list) else []:
        kind = block.get('type')
        if kind == 'text':
            blocks.append(('text', block.get('text', '')))
        elif kind == 'tool_use':
            data = block.get('input') or {}
            hint = data.get('description') or data.get('action_summary') or data.get('file_path') or data.get('url') or data.get('query') or ''
            blocks.append(('tool', f"{block.get('name', '?')}" + (f" — {hint}" if hint else '')))
        elif kind == 'tool_result':
            blocks.append(('result', ''))
        # 'thinking' : raisonnement interne, non exporté
    return blocks


def load_markers(traces: Path) -> list[tuple[str, str]]:
    """exclusions.txt : une paire par ligne « début ||| fin » (la fin n'est pas exclue)."""
    file = traces / 'exclusions.txt'
    if not file.is_file():
        return []
    pairs = []
    for line in file.read_text(encoding='utf-8').splitlines():
        if '|||' in line and not line.lstrip().startswith('#'):
            start, end = (part.strip() for part in line.split('|||', 1))
            pairs.append((start, end))
    return pairs


def session_to_markdown(path: Path, markers: list[tuple[str, str]], mask: Masker, number: int, seen: set[str]) -> tuple[str, int, int]:
    """$seen : empreintes des messages déjà exportés (une session reprise recopie l'historique de la précédente)."""
    lines: list[str] = []
    excluded = kept = 0
    skipping: str | None = None
    pending_tools: list[str] = []

    def flush_tools() -> None:
        if pending_tools:
            lines.append('> Outils : ' + ' · '.join(f'`{t}`' for t in pending_tools[:12]) + (f' … (+{len(pending_tools) - 12})' if len(pending_tools) > 12 else ''))
            lines.append('')
            pending_tools.clear()

    for raw in path.read_text(encoding='utf-8').splitlines():
        try:
            entry = json.loads(raw)
        except json.JSONDecodeError:
            continue
        role = entry.get('type')
        if role not in ('user', 'assistant') or entry.get('isSidechain'):
            continue
        blocks = text_of((entry.get('message') or {}).get('content'))
        user_text = '\n'.join(t for k, t in blocks if k == 'text') if role == 'user' else ''

        # Fenêtres exclues (ex. : discussion sur le nom du produit).
        if role == 'user' and user_text:
            if skipping is None:
                for start, end in markers:
                    if start in user_text:
                        skipping = end
                        break
            elif skipping in user_text:
                skipping = None
        if skipping is not None:
            excluded += 1
            continue

        fingerprint = entry.get('uuid') or ''
        content_key = role + '\x00' + json.dumps((entry.get('message') or {}).get('content'), sort_keys=True, ensure_ascii=False)
        if fingerprint in seen or content_key in seen:
            continue  # déjà exporté depuis une session précédente
        seen.update({fingerprint, content_key} - {''})

        for kind, value in blocks:
            if kind == 'tool':
                pending_tools.append(mask(value)[:120])
                continue
            if kind != 'text':
                continue
            value = SYSTEM_TAGS.sub('', value).strip()
            if not value:
                continue
            flush_tools()
            kept += 1
            who = '### 👤 Zakaria' if role == 'user' else '### 🤖 Claude'
            lines += [who, '', mask(value), '']
    flush_tools()

    header = [f'# Session {number} — sélection d\'échanges', '',
              f'Source : `{mask(str(path.name))}`. Extraits : messages de l\'utilisateur, réponses de l\'agent, outils utilisés (sans leurs sorties).',
              'Non repris : rappels système, raisonnement interne, sorties d\'outils, passages exclus (voir LISEZMOI.md).', '']
    return '\n'.join(header + lines), kept, excluded


# --------------------------------------------------------------------------- LISEZMOI

TABLE_START = '<!-- contenu-archive:debut -->'
TABLE_END = '<!-- contenu-archive:fin -->'
DESCRIPTIONS = {
    'sessions/': "Sélection des échanges d'une session Claude Code : mes messages, les réponses de l'agent, les outils qu'il a lancés (sans leurs sorties). Rappels système, raisonnement interne et passages exclus non repris.",
    'JOURNAL.md': "Journal du projet, phase par phase : demandes, travail de l'agent, ses erreurs et comment elles ont été repérées, vérifications de l'agent (🤖) et les miennes (👤).",
    'CLAUDE.md': "Règles de travail données à l'agent, complétées au fil du projet.",
    'LISEZMOI.md': 'Ce fichier.',
}


def describe(name: str, extras: Path) -> str:
    for prefix, text in DESCRIPTIONS.items():
        if name == prefix or (prefix.endswith('/') and name.startswith(prefix)):
            return text
    if name.startswith('extras/'):
        source = extras / name.removeprefix('extras/')
        first = next((line.lstrip('# ').strip() for line in source.read_text(encoding='utf-8').splitlines() if line.strip()), '')
        return first or 'Pièce complémentaire.'
    return ''


def fill_contents_table(readme: str, names: list[str], extras: Path) -> str:
    """Remplace la zone entre les marqueurs par la liste des fichiers RÉELLEMENT présents dans l'archive."""
    if TABLE_START not in readme or TABLE_END not in readme:
        return readme
    rows = ['| Fichier | Contenu |', '|---|---|'] + [f'| `{n}` | {describe(n, extras)} |' for n in sorted(names)]
    before, rest = readme.split(TABLE_START, 1)
    _, after = rest.split(TABLE_END, 1)
    return before + TABLE_START + '\n' + '\n'.join(rows) + '\n' + TABLE_END + after


# --------------------------------------------------------------------------- programme

def main() -> int:
    repo = Path(__file__).resolve().parent.parent
    parser = argparse.ArgumentParser(description='Exporte les traces IA du projet en ZIP.')
    parser.add_argument('--traces', type=Path, default=repo.parent / 'medialien-ai-traces')
    parser.add_argument('--out', type=Path, default=repo.parent / 'medialien-ai-traces.zip')
    parser.add_argument('--projects', type=Path, default=Path.home() / '.claude' / 'projects')
    args = parser.parse_args()

    session_dir = args.projects / re.sub(r'[^A-Za-z0-9]', '-', str(repo))
    sessions = sorted(session_dir.glob('*.jsonl'), key=lambda p: p.stat().st_mtime)
    if not sessions:
        print(f'Aucune session trouvée dans {session_dir}', file=sys.stderr)
        return 1

    mask = Masker()
    markers = load_markers(args.traces)
    files: dict[str, str] = {}
    print(f'Sessions : {len(sessions)} · exclusions : {len(markers)} fenêtre(s)')
    seen: set[str] = set()
    for i, session in enumerate(sessions, 1):
        markdown, kept, excluded = session_to_markdown(session, markers, mask, i, seen)
        files[f'sessions/session-{i}.md'] = markdown
        print(f'  session {i} : {kept} message(s) retenu(s), {excluded} entrée(s) exclue(s)')

    for name, source in [('CLAUDE.md', repo / 'CLAUDE.md'), ('JOURNAL.md', args.traces / 'JOURNAL.md')]:
        if source.is_file():
            files[name] = mask(source.read_text(encoding='utf-8'))
        else:
            print(f'  (absent : {source.name})')

    # Pièces complémentaires déposées à la main dans <traces>/extras/ (prompt initial, extraits Claude Chat…).
    extras = args.traces / 'extras'
    for source in sorted(extras.glob('*')) if extras.is_dir() else []:
        if source.is_file() and source.suffix.lower() in ('.md', '.txt'):
            files[f'extras/{source.name}'] = mask(source.read_text(encoding='utf-8'))

    # LISEZMOI : la table « Contenu de l'archive » est GÉNÉRÉE d'après les fichiers réellement présents.
    readme = args.traces / 'LISEZMOI.md'
    if readme.is_file():
        files['LISEZMOI.md'] = mask(fill_contents_table(readme.read_text(encoding='utf-8'), [*files, 'LISEZMOI.md'], extras))
    else:
        print('  (absent : LISEZMOI.md)')

    args.out.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(args.out, 'w', zipfile.ZIP_DEFLATED) as archive:
        for name, content in files.items():
            archive.writestr(name, content)

    print('\nMasquage (ce qui a été remplacé) :')
    if not mask.counts:
        print('  rien')
    for label, count in mask.counts.most_common():
        print(f'  - {label} : {count} occurrence(s), ex. {", ".join(sorted(mask.samples[label])[:3])}')
    print(f'\nArchive créée : {args.out} ({args.out.stat().st_size // 1024} Ko, {len(files)} fichier(s))')
    print('À relire avant envoi : ouvrir l\'archive et vérifier qu\'aucune donnée personnelle ne reste.')
    return 0


if __name__ == '__main__':
    sys.exit(main())
