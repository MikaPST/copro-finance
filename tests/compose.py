"""Vérification locale de l’image Docker avec Compose, sans démon ni données de résidence."""
import argparse
import hashlib
import json
import os
import shutil
from pathlib import Path
import subprocess
import tempfile
import zipfile


def require(value, message):
    if not value:
        raise RuntimeError(message)


def verify(archive, php, compose, output=None):
    env = {k: v for k, v in os.environ.items() if not k.startswith(("ORIGINE_", "COMPOSE_", "DOCKER_", "COPRO_FINANCE_"))}
    env["COMPOSE_DISABLE_ENV_FILE"] = "1"
    with tempfile.TemporaryDirectory(prefix="copro-compose-") as temp:
        root = Path(temp)
        def run(*cmd):
            return subprocess.run(cmd, check=True, stdout=subprocess.PIPE, cwd=root, env=env, timeout=60).stdout

        expected = Path(str(archive) + ".sha256").read_text().split()[0]
        require(hashlib.sha256(archive.read_bytes()).hexdigest() == expected, "Empreinte incorrecte")
        with zipfile.ZipFile(archive) as z:
            require(not any(n.startswith(("var/", ".tools/", "config/local", ".env")) for n in z.namelist()), "Données privées")
            z.extractall(root)
        for item in ("Dockerfile",".dockerignore","compose.yaml","compose.image.yaml","compose.mariadb.yaml",
                     "docker/prepare.php","docker/health.php","docker/smoke.php","docker/apache.conf","docker/origine.ini"):
            (root/item).parent.mkdir(exist_ok=True,parents=True)
            shutil.copyfile(Path(__file__).resolve().parents[1]/item,root/item)
        if output:
            shutil.copytree(root,output)
        version = archive.name.removeprefix("Copro-Finance-").removesuffix(".zip")
        for engine in ("sqlite", "mariadb"):
            run(php, "docker/prepare.php", *([] if engine == "sqlite" else [engine]))
            secrets = root / "var" / ("docker-" + engine)
            require(all(len(s.read_bytes()) == 64 for s in secrets.iterdir()), "Secret de test invalide")
            args = ["-p", "copro-test", "-f", "compose.yaml"]
            if engine == "mariadb":
                args.extend(["-f", "compose.mariadb.yaml"])
            cfg = json.loads(run(*compose, *args, "config", "--format", "json"))
            require(cfg["services"]["web"]["image"]=="ghcr.io/mikapst/copro-finance:"+version
                    and "build" not in cfg["services"]["web"], "Image GHCR directe de la version")
            image_args = [*args, "-f", "compose.image.yaml", "config", "--format", "json"]
            missing = subprocess.run([*compose, *image_args], cwd=root, env=env, timeout=60, capture_output=True)
            require(missing.returncode != 0 and b"COPRO_FINANCE_IMAGE" in missing.stderr,
                    "Une image explicite est requise")
            env["COPRO_FINANCE_IMAGE"] = "copro-finance:" + version
            loaded = json.loads(run(*compose, *image_args))
            loaded_web = loaded["services"]["web"]
            require(loaded_web["image"] == "copro-finance:" + version
                    and loaded_web["pull_policy"] == "never", "Image locale de la livraison")
            require(loaded_web["environment"] == cfg["services"]["web"]["environment"], "Paramètres de l'image")
            env["COPRO_FINANCE_IMAGE"] = "ghcr.io/mikapst/copro-finance:" + version
            registry = json.loads(run(*compose, *image_args))
            loaded_web["image"] = env.pop("COPRO_FINANCE_IMAGE")
            require(registry == loaded, "Seule la référence de l’image doit changer pour GHCR")
            services = cfg["services"]
            web = services["web"]
            require(web["environment"]["ORIGINE_DB_DRIVER"] == engine, "Sélection du moteur")
            require(web.get("read_only") and web.get("cap_drop") == ["ALL"], "Droits du serveur")
            require(len(web["ports"]) == 1 and web["ports"][0]["host_ip"] == "127.0.0.1", "Exposition du port")
            require(len(web["volumes"]) == 1 and web["volumes"][0]["source"] == engine + "_private", "Volume du portail")
            links = web["secrets"]
            names = {"installation"} if engine == "sqlite" else {"installation", "application"}
            require(len(links) == len(names) and {s["target"] for s in links} == names, "Montages de secrets")
            for link in links:
                secret = cfg["secrets"][link["source"]]["file"]
                require(Path(secret).resolve() == (secrets/link["target"]).resolve(), "Mauvais chemin privé")
            if engine == "mariadb":
                db = services["db"]
                require(not db.get("ports") and cfg["networks"]["database"]["internal"], "Exposition de MariaDB")
                require("db" in web["depends_on"] and "database" in web["networks"], "Réseau de données")
                require({s["target"] for s in db["secrets"]} == {"application", "root"}, "Secrets MariaDB")
            else:
                require("db" not in services, "Service SQL superflu")
            print(engine, "· image directe, archive locale, GHCR, droits, port local, volumes et secrets validés")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("--php", default="php")
    parser.add_argument("--compose", help="Chemin de Docker Compose autonome")
    parser.add_argument("--output",type=Path)
    args = parser.parse_args()
    verify(args.archive, args.php, [args.compose] if args.compose else ["docker", "compose"],args.output)
