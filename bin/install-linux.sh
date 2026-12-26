#!/usr/bin/env bash
# Première installation depuis la racine web d'un domaine dédié.
set -euo pipefail
umask 077
fail() { printf '%s\n' "$1" >&2; exit 1; }

for tool in php curl sha256sum unzip mktemp ln readlink unlink; do
    command -v "$tool" >/dev/null || fail "Commande requise absente : $tool"
done
web=$(pwd -P)
home=$(cd -- "${HOME:?Répertoire personnel introuvable}" && pwd -P)
[[ $web != / && $home/ != "$web/"* && -w $web && -w $home ]] ||
    fail "Il faut un dossier web accessible en écriture et un répertoire personnel hors du site."

# Un lien cassé occupe aussi son nom. Créer le point d’entrée en dernier.
links=()
for name in .htaccess robots.txt assets index.php; do
    if [[ ! -e $name && ! -L $name ]]; then
        links+=("$name")
        continue
    fi
    case $name in
        .htaccess) printf '%s\n' ".htaccess conservé. Vérifiez les règles du portail, notamment le cache, dans le fichier public/.htaccess du dossier privé." ;;
        robots.txt) printf '%s\n' "robots.txt conservé." ;;
        *) fail "Installation arrêtée. Le chemin « $name » existe déjà. Aucun fichier remplacé." ;;
    esac
done
php -r '
    if (PHP_VERSION_ID < 80500 || PHP_INT_SIZE !== 8) {
        fwrite(STDERR, "PHP 8.5 en 64 bits est requis.\n");
        exit(1);
    }
    if (!in_array("argon2id", password_algos(), true)) {
        fwrite(STDERR, "Activez la prise en charge d’Argon2id dans PHP.\n");
        exit(1);
    }
    foreach (["pdo_sqlite", "mbstring", "sodium", "zip", "fileinfo", "iconv", "SimpleXML"] as $ext) {
        if (!extension_loaded($ext)) {
            fwrite(STDERR, "Extension PHP manquante : $ext\n");
            exit(1);
        }
    }
'

base=https://github.com/MikaPST/copro-finance/releases
fetch() { curl -qfsSL --proto '=https' --proto-redir '=https' "$@"; }
url=$(fetch -o /dev/null -w '%{url_effective}' "$base/latest")
tag=${url##*/}
[[ $tag =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "Version stable introuvable."
zip="Copro-Finance-${tag#v}.zip"
private=$(mktemp -d -- "$home/.copro-finance-XXXXXXXX")
cd -- "$private"
printf 'Copro Finance %s · Dossier privé à conserver pour les mises à jour et sauvegardes\n%s\n' "$tag" "$private"

created=()
cleanup() {
    local rc=$? name
    rm -f -- "$zip" "$zip.sha256"
    if (( rc != 0 )); then
        for name in "${created[@]}"; do
            if [[ -L $web/$name && $(readlink -- "$web/$name") == "$private/public/$name" ]]; then
                unlink -- "$web/$name"
            fi
        done
        rmdir -- "$private" 2>/dev/null || true
    fi
}
trap cleanup EXIT
fetch -o "$zip" "$base/download/$tag/$zip"
fetch -o "$zip.sha256" "$base/download/$tag/$zip.sha256"
read -r hash file < "$zip.sha256"
[[ $file == "$zip" && $hash =~ ^[[:xdigit:]]{64}$ ]] || fail "Empreinte de la livraison invalide."
printf '%s  %s\n' "$hash" "$zip" | sha256sum --check --strict -
unzip -q "$zip"
[[ -d public/assets && -f public/index.php && -f public/.htaccess && -f public/robots.txt ]] ||
    fail "Distribution incomplète."
# Garder la configuration et le stockage dans ce nouveau dossier privé.
php -r '
    require "app/Services/Environment.php";
    foreach (["APP", "CONFIG", "STORAGE", "INSTALL_TOKEN_FILE", "DOCKER"] as $key) {
        if (CoproFinance\Environment::get($key)) {
            fwrite(STDERR, "Un environnement Copro Finance est déjà configuré. Vérifiez le compte système.\n");
            exit(1);
        }
    }
'
code=$(php bin/install.php prepare)

# Le serveur peut traverser le dossier sans le lister. Seul public/ est servi.
chmod 700 app bin config
chmod -R u=rwX,go=rX public
chmod 711 "$private"
for name in "${links[@]}"; do
    ln -sT -- "$private/public/$name" "$web/$name" ||
        fail "Impossible de créer le lien « $name ». Vérifiez les droits et les chemins du site."
    created+=("$name")
done
printf '%s\n' "$code"
