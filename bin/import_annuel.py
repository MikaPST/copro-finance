#!/usr/bin/env python3
"""Préparer, contrôler et appliquer un lot annuel Copro Finance."""

import argparse
import csv
import hashlib
import html
import json
from pathlib import Path
import re
import shutil
import subprocess
import sys
from tempfile import NamedTemporaryFile

from pypdf import PdfReader
from pypdf.errors import PdfReadError


ROOT = Path(__file__).resolve().parents[1]
EXPENSE_COLUMNS = {"category", "supplier", "reference", "type", "date", "amount", "accountCode", "references"}
EXPENSE_OPTIONAL = {"nature", "garageShare", "work", "transferGroup"}
BUDGET_COLUMNS = {"category", "date", "amount", "references"}
PDF_LIMIT = 20 * 1024 * 1024
JSON_LIMIT = 8 * 1024 * 1024
SCOPE_LABELS = {
    "expenses": "Écritures du lot",
    "votedBudget": "Budget voté du lot",
    "currentCharges": "Charges courantes",
    "works": "Travaux",
    "provisions": "Provisions",
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def private_folder(path):
    folder = Path(path).resolve(strict=True)
    require(folder.is_dir() and not folder.is_relative_to(ROOT / "public"),
            "Choisir un dossier existant hors de public.")
    return folder


def input_file(folder, name, suffix, limit):
    require(isinstance(name, str) and name and not re.search(r"[/\\:\x00-\x1f]", name),
            "Indiquer un nom de fichier présent à la racine du dossier.")
    entry = folder / name
    require(not entry.is_symlink() and entry.is_file() and entry.resolve().parent == folder,
            f"Fichier absent ou lien interdit · {name}")
    require(entry.suffix.lower() == suffix and 0 < entry.stat().st_size <= limit,
            f"Format ou taille du fichier invalide · {name}")
    return entry


def read_object(folder, name):
    file = input_file(folder, name, ".json", JSON_LIMIT)
    data = json.loads(file.read_text(encoding="utf-8-sig"))
    require(isinstance(data, dict), f"Objet JSON attendu · {name}")
    return data


def pdf_metadata(folder, item):
    code = item.get("code", "")
    require(isinstance(code, str) and re.fullmatch(r"D[0-9]{2,6}", code),
            "Code de pièce attendu, par exemple D01.")
    require(item.get("audience") == "collectif", f"{code} · pièce personnelle ou audience non déclarée")
    file = input_file(folder, item.get("file"), ".pdf", PDF_LIMIT)
    with file.open("rb") as stream:
        sha = hashlib.file_digest(stream, "sha256").hexdigest()
        stream.seek(0)
        reader = PdfReader(stream, strict=False)
        require(not reader.is_encrypted, f"{code} · PDF verrouillé")
        count = len(reader.pages)
    require(0 < count <= 100000, f"{code} · PDF sans page exploitable")
    return sha, count


def document_index(folder, items):
    require(isinstance(items, list) and 1 <= len(items) <= 100, "Indiquer de 1 à 100 justificatifs collectifs.")
    index = {}
    seen = set()
    for item in items:
        require(isinstance(item, dict), "Fiche de document invalide.")
        sha, pages = pdf_metadata(folder, item)
        code = item["code"]
        require(code not in index and sha not in seen, f"{code} · code ou fichier PDF en double")
        index[code] = {**item, "sha256": sha, "pages": pages}
        seen.add(sha)
    return index


def cents(value):
    value = value.strip().replace("\u202f", " ").replace("\u00a0", " ").replace(",", ".")
    parts = re.fullmatch(r"([+-]?)([0-9]{1,10}|[0-9]{1,3}(?: [0-9]{3}){1,3})(?:\.([0-9]{1,2}))?", value)
    require(parts is not None, "Montant en euros signé attendu, avec deux décimales au maximum.")
    sign, units, fraction = parts.groups()
    units = units.replace(" ", "")
    require(len(units) <= 10, "Montant trop grand.")
    total = int(units) * 100 + int((fraction or "").ljust(2, "0"))
    return -total if sign == "-" else total


def references(value, docs):
    result = []
    seen = set()
    for part in value.split("|"):
        match = re.fullmatch(r"(D[0-9]{2,6}):([1-9][0-9]{0,5})", part.strip())
        require(match is not None, "Référence attendue au format D01:2 ou D01:2|D02:1.")
        code, number = match.groups()
        page = int(number)
        require(code in docs and page <= docs[code]["pages"], f"{code}, page {page} · page indisponible")
        require((code, page) not in seen, "Référence PDF en double.")
        seen.add((code, page))
        result.append({"document": code, "page": page})
    require(len(result) <= 25, "Au plus 25 références PDF par ligne.")
    return result


def parse_csv(folder, filename, docs, *, budget):
    needed = BUDGET_COLUMNS if budget else EXPENSE_COLUMNS
    allowed = needed if budget else needed | EXPENSE_OPTIONAL
    result = []
    file = input_file(folder, filename, ".csv", JSON_LIMIT)
    with file.open(encoding="utf-8-sig", newline="") as stream:
        source = csv.DictReader(stream, delimiter=";")
        headers = source.fieldnames or []
        require(len(set(headers)) == len(headers) and needed <= set(headers) <= allowed,
                f"{filename} · colonnes requises : {', '.join(sorted(needed))}")
        for raw in source:
            try:
                require(None not in raw and None not in raw.values(), "Nombre de colonnes incohérent.")
                row = {key: value.strip() for key, value in raw.items() if value.strip()}
                require(needed <= row.keys(), "Champ requis vide.")
                row["amountCents"] = cents(row.pop("amount"))
                row["references"] = references(row["references"], docs)
                if budget:
                    row["version"] = "Voté"
                elif "garageShare" in row:
                    flag = row["garageShare"].lower()
                    require(flag in {"oui", "non", "true", "false", "0", "1"}, "Valeur garageShare invalide.")
                    row["garageShare"] = flag in {"oui", "true", "1"}
                result.append(row)
                require(len(result) <= 2000, "Maximum 2 000 lignes par fichier.")
            except ValueError as exc:
                raise ValueError(f"{filename} · ligne {source.line_num} · {exc}") from exc
    return result


def write_file(path, content):
    require(not path.is_symlink(), f"Destination liée interdite · {path.name}")
    with NamedTemporaryFile(dir=path.parent, encoding="utf-8", mode="w", delete=False) as handle:
        temporary = Path(handle.name)
        handle.write(content)
    try:
        temporary.replace(path)
    finally:
        temporary.unlink(missing_ok=True)


def build_lot(folder):
    manifest = read_object(folder, "exercice.json")
    require(manifest.get("schemaVersion") == 1, "Version du modèle attendue · 1")
    docs = document_index(folder, manifest.get("documents"))
    expenses = parse_csv(folder, "depenses.csv", docs, budget=False)
    budget = parse_csv(folder, "budget-vote.csv", docs, budget=True)
    return {"schemaVersion": 1, "exercise": manifest.get("exercise"), "coverage": manifest.get("coverage"),
            "controlTotalsCents": manifest.get("controlTotalsCents"), "documents": list(docs.values()),
            "expenses": expenses, "votedBudget": budget}


def php_command(options, lot_path):
    portable = ROOT / ".tools" / "php" / "php.exe"
    php = options.php or (str(portable) if portable.is_file() else shutil.which("php"))
    require(php, "PHP introuvable. Indiquer --php vers un PHP CLI 8.5 avec PDO SQLite et fileinfo.")
    args = [php]
    if Path(php).resolve() == portable:
        args += ["-n", "-d", "extension_dir=" + str(portable.parent / "ext")]
        for name in ("pdo_sqlite", "fileinfo", "mbstring"):
            args += ["-d", "extension=" + name]
    storage = private_folder(options.storage)
    args += [str(ROOT / "bin" / "annual-import.php"), str(lot_path), str(storage), str(options.actor)]
    if options.action == "apply":
        args.append(options.token)
    process = subprocess.run(args, capture_output=True, encoding="utf-8", timeout=180, check=False)
    if process.returncode:
        raise ValueError(process.stderr.strip() or "Erreur d’import local.")
    return json.loads(process.stdout)


def euros(amount):
    if amount is None:
        return "—"
    units, coin = divmod(abs(amount), 100)
    prefix = "−" if amount < 0 else ""
    return f"{prefix}{units:,}".replace(",", " ") + f",{coin:02d} €"


def preview_html(folder, lot, result):
    text = lambda value: html.escape(str(value))
    docs = {doc["code"]: doc for doc in lot["documents"]}
    items = []
    for kind in ("expenses", "votedBudget"):
        for row in lot[kind]:
            links = []
            for ref in row["references"]:
                code, page = ref["document"], ref["page"]
                uri = (folder / docs[code]["file"]).as_uri() + f"#page={page}"
                links.append(f'<a href="{text(uri)}">{text(code)} · p. {page}</a>')
            treatment = ", ".join(filter(None, (row.get("type"), row.get("nature"), row.get("transferGroup"))))
            item = (SCOPE_LABELS[kind], row["date"], row["category"], row.get("accountCode", "—"),
                    row.get("supplier", "—"), row.get("reference", "—"), euros(row["amountCents"]), treatment or "—")
            items.append("<tr>" + "".join(f"<td>{text(value)}</td>" for value in item)
                         + f'<td>{" · ".join(links)}</td></tr>')
    totals = "".join(f"<li>{text(SCOPE_LABELS[k])} <strong>{text(euros(value))}</strong></li>"
                     for k, value in result["totalsCents"].items())
    code = text(result["approval"])
    planned = "Créer le brouillon" if result["createsExercise"] else "Compléter le brouillon"
    coverage = "Lot partiel déclaré" if result["partial"] else "Lot complet déclaré"
    summary = result["projected"]
    return f"""<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width">
<title>Aperçu de l’import annuel</title><style>
:root{{color-scheme:light dark;font:16px/1.5 system-ui}}
body{{max-width:76rem;margin:auto;padding:1.5rem}}
h1{{color:light-dark(#103f36,#b9f1d8)}}.scroll{{overflow:auto}}table{{border-collapse:collapse;width:100%}}
th,td{{border-bottom:1px solid #718a81;padding:.45em;text-align:left}}
td:nth-child(7){{white-space:nowrap}}code{{overflow-wrap:anywhere}}</style>
<h1>Aperçu de l’import · {text(result["exercise"])}</h1>
<p>{planned} · {coverage} · {result["counts"]["documents"]} nouveaux PDF.</p>
<ul>{totals}</ul>
<p>Après import, budget de référence {text(summary["referenceVersion"] or "absent")} {text(euros(summary["budgetCents"]))}.
 Réalisé {text(euros(summary["actualCents"]))}. Écart {text(euros(summary["varianceCents"]))}.</p>
<p>Vérifiez les lignes et leurs justificatifs. Puis utilisez le code suivant avec la commande <code>apply</code>.</p>
<p><code>{code}</code></p>
<div class="scroll"><table><thead><tr><th>Lot</th><th>Date</th><th>Poste</th><th>Compte</th><th>Fournisseur</th>
<th>Référence</th><th>Montant</th><th>Traitement</th><th>Justificatifs</th></tr></thead><tbody>{"".join(items)}</tbody></table></div></html>"""


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("action", choices=("preview", "apply"))
    parser.add_argument("folder", help="Dossier privé contenant exercice.json, les deux CSV et les PDF.")
    parser.add_argument("--storage", required=True, help="Dossier privé d’une base Copro Finance déjà initialisée.")
    parser.add_argument("--actor", required=True, type=int, help="Identifiant WordPress de l’auteur dans le journal.")
    parser.add_argument("--php", help="Chemin de PHP CLI.")
    parser.add_argument("--token", help="Code de confirmation donné par preview.")
    options = parser.parse_args()
    try:
        require(options.actor > 0, "Identifiant d’auteur positif attendu.")
        folder = private_folder(options.folder)
        lot_path = folder / "lot.json"
        if options.action == "preview":
            require(options.token is None, "Réserver --token à la commande apply.")
            lot = build_lot(folder)
            write_file(lot_path, json.dumps(lot, indent=2, ensure_ascii=False) + "\n")
        else:
            require(options.token and re.fullmatch(r"[a-f0-9]{64}", options.token),
                    "Reporter le code de l’aperçu avec --token.")
            lot = read_object(folder, "lot.json")
            require(build_lot(folder) == lot, "Les CSV, le manifeste ou les PDF ont changé. Refaire l’aperçu.")
        result = php_command(options, lot_path)
        if options.action == "preview" and not result.get("already"):
            report = folder / "apercu.html"
            write_file(report, preview_html(folder, lot, result))
            print(f"Aperçu validé · {report}")
        print(json.dumps(result, indent=2, ensure_ascii=False))
    except (OSError, ValueError, PdfReadError, subprocess.TimeoutExpired) as exc:
        print(f"Import interrompu · {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
